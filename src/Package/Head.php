<?php

namespace Shp\Seo\Package;

use Shp\Seo\Plugin;
use WP_Post;
use WP_Term;
use WP_User;

/**
 * The output in the <head> of the front end: the document title, the meta
 * description, Open Graph and X (Twitter) tags, and the structured data
 * (JSON-LD) of the website and organisation on the front page.
 *
 * WordPress core already outputs the canonical URL, the robots meta tag and
 * the XML sitemaps, so this plugin doesn't.
 */
class Head
{
	/**
	 * The values for the current request, see data()
	 */
	private ?array $data = null;

	public function run(): void
	{
		add_filter('pre_get_document_title', [$this, 'documentTitle'], 20);
		add_filter('document_title_parts', [$this, 'removeTagline'], 20);
		add_action('wp_head', [$this, 'printTags'], 2);
	}

	/**
	 * The SEO title of a page replaces the whole document title
	 *
	 * @param string $title
	 * @return string
	 */
	public function documentTitle($title)
	{
		$post = $this->queriedPost();

		if ($post) {
			$seo_title = trim((string) get_post_meta($post->ID, Plugin::META_TITLE, true));

			if ($seo_title !== '') {
				return esc_html(apply_filters('shp_seo_title', $seo_title, $post));
			}
		}

		return $title;
	}

	/**
	 * WordPress adds the tagline to the title of the front page. Left out
	 * unless it is switched on in the settings.
	 *
	 * @param array $parts
	 * @return array
	 */
	public function removeTagline($parts)
	{
		if (is_front_page() && ! Plugin::setting('tagline_in_title')) {
			unset($parts['tagline']);
		}

		return $parts;
	}

	/**
	 * @return void
	 */
	public function printTags(): void
	{
		if (is_admin() || is_feed() || is_robots() || is_trackback()) {
			return;
		}

		$data = $this->data();
		$tags = [];

		if ($data['description'] !== '') {
			$tags[] = ['name', 'description', $data['description']];
		}

		$open_graph = [
			'og:locale' => get_locale(),
			'og:type' => $data['type'],
			'og:site_name' => $this->plainText(get_bloginfo('name')),
			'og:title' => $data['title'],
			'og:description' => $data['description'],
			'og:url' => $data['url'],
		];

		if ($data['image']) {
			$open_graph['og:image'] = $data['image']['url'];
			$open_graph['og:image:width'] = (string) $data['image']['width'];
			$open_graph['og:image:height'] = (string) $data['image']['height'];
			$open_graph['og:image:alt'] = $data['image']['alt'];
		}

		if ($data['type'] === 'article' && $data['post']) {
			$open_graph['article:published_time'] = (string) get_post_time('c', true, $data['post']);
			$open_graph['article:modified_time'] = (string) get_post_modified_time('c', true, $data['post']);
		}

		$open_graph = (array) apply_filters('shp_seo_open_graph', $open_graph, $data);

		foreach ($open_graph as $property => $content) {
			if ((string) $content !== '') {
				$tags[] = ['property', $property, $content];
			}
		}

		$tags[] = ['name', 'twitter:card', $data['image'] ? 'summary_large_image' : 'summary'];

		echo "\n<!-- Say Hello SEO -->\n";

		foreach ($tags as [$attribute, $name, $content]) {
			printf("<meta %s=\"%s\" content=\"%s\">\n", $attribute, esc_attr($name), esc_attr((string) $content));
		}

		$this->printSchema();

		echo "<!-- / Say Hello SEO -->\n\n";
	}

	/**
	 * The structured data of the website and the organisation, on the front page
	 *
	 * @return void
	 */
	private function printSchema(): void
	{
		if (! is_front_page()) {
			return;
		}

		$home = home_url('/');
		$name = $this->plainText(get_bloginfo('name'));

		$organization = [
			'@type' => 'Organization',
			'@id' => "{$home}#organization",
			'name' => $name,
			'url' => $home,
		];

		$logo = $this->logo();

		if ($logo) {
			$organization['logo'] = [
				'@type' => 'ImageObject',
				'url' => $logo['url'],
				'width' => $logo['width'],
				'height' => $logo['height'],
			];
		}

		$website = [
			'@type' => 'WebSite',
			'@id' => "{$home}#website",
			'url' => $home,
			'name' => $name,
			'inLanguage' => str_replace('_', '-', get_locale()),
			'publisher' => ['@id' => "{$home}#organization"],
		];

		if ($this->data()['description'] !== '') {
			$website['description'] = $this->data()['description'];
		}

		$schema = (array) apply_filters('shp_seo_schema', [
			'@context' => 'https://schema.org',
			'@graph' => [$website, $organization],
		]);

		if (empty($schema)) {
			return;
		}

		printf(
			"<script type=\"application/ld+json\">%s</script>\n",
			wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
		);
	}

	/**
	 * The title, description, URL, type and image of the current request,
	 * worked out once
	 *
	 * @return array
	 */
	private function data(): array
	{
		if ($this->data !== null) {
			return $this->data;
		}

		$post = $this->queriedPost();
		$object = get_queried_object();

		$data = [
			'post' => $post,
			'title' => '',
			'description' => '',
			'url' => '',
			'type' => 'website',
			'image' => null,
		];

		if ($post) {
			$seo_title = trim((string) get_post_meta($post->ID, Plugin::META_TITLE, true));
			$data['title'] = $seo_title !== '' ? $seo_title : (is_front_page() ? get_bloginfo('name') : $post->post_title);
			$data['description'] = (string) get_post_meta($post->ID, Plugin::META_DESCRIPTION, true);

			if ($data['description'] === '' && has_excerpt($post)) {
				$data['description'] = $post->post_excerpt;
			}

			$data['url'] = is_front_page() ? home_url('/') : (wp_get_canonical_url($post) ?: get_permalink($post));
			$data['type'] = is_singular('post') ? 'article' : 'website';
		} elseif (is_front_page()) {
			$data['title'] = get_bloginfo('name');
			$data['url'] = home_url('/');
		} elseif ($object instanceof WP_Term) {
			$data['title'] = $object->name;
			$data['description'] = $object->description;
			$link = get_term_link($object);
			$data['url'] = is_wp_error($link) ? '' : $link;
		} elseif ($object instanceof WP_User) {
			$data['title'] = $object->display_name;
			$data['description'] = (string) get_the_author_meta('description', $object->ID);
			$data['url'] = get_author_posts_url($object->ID);
		} elseif (is_post_type_archive()) {
			$data['title'] = post_type_archive_title('', false);
			$data['url'] = (string) get_post_type_archive_link((string) get_query_var('post_type'));
		} else {
			$data['title'] = wp_get_document_title();
		}

		if ($data['description'] === '' && is_front_page()) {
			$data['description'] = (string) Plugin::setting('description');
		}

		$data['image'] = $this->image($post);

		$data['title'] = $this->plainText((string) apply_filters('shp_seo_title', $data['title'], $post));
		$data['description'] = $this->plainText((string) apply_filters('shp_seo_description', $data['description'], $post));

		$this->data = $data;

		return $this->data;
	}

	/**
	 * The page, post or other single entry of the request, also when it is
	 * the front page or the page of the posts
	 *
	 * @return WP_Post|null
	 */
	private function queriedPost(): ?WP_Post
	{
		if (! is_singular() && ! (is_home() && ! is_front_page())) {
			return null;
		}

		$object = get_queried_object();

		if (! $object instanceof WP_Post || ! in_array($object->post_type, Plugin::postTypes(), true)) {
			return null;
		}

		return $object;
	}

	/**
	 * The social image: the page's own, its featured image or the default
	 *
	 * @param WP_Post|null $post
	 * @return array|null url, width, height, alt
	 */
	private function image(?WP_Post $post): ?array
	{
		$image_id = 0;

		if ($post) {
			$image_id = (int) get_post_meta($post->ID, Plugin::META_IMAGE, true) ?: (int) get_post_thumbnail_id($post);
		}

		$image_id = (int) apply_filters('shp_seo_image_id', $image_id ?: (int) Plugin::setting('image'), $post);

		return $this->imageData($image_id, (string) apply_filters('shp_seo_image_size', 'large'));
	}

	/**
	 * The logo for the structured data: from the settings, or the site icon
	 *
	 * @return array|null
	 */
	private function logo(): ?array
	{
		$logo_id = (int) Plugin::setting('logo') ?: (int) get_option('site_icon');

		return $this->imageData($logo_id, 'full');
	}

	/**
	 * @param int $image_id
	 * @param string $size
	 * @return array|null
	 */
	private function imageData(int $image_id, string $size): ?array
	{
		if (! $image_id) {
			return null;
		}

		$src = wp_get_attachment_image_src($image_id, $size);

		if (! $src) {
			return null;
		}

		return [
			'url' => $src[0],
			'width' => (int) $src[1],
			'height' => (int) $src[2],
			'alt' => $this->plainText((string) get_post_meta($image_id, '_wp_attachment_image_alt', true)),
		];
	}

	/**
	 * Text without tags, entities or line breaks
	 *
	 * @param string $text
	 * @return string
	 */
	private function plainText(string $text): string
	{
		$text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

		return trim(preg_replace('/\s+/u', ' ', $text));
	}
}
