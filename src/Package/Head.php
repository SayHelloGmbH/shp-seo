<?php

namespace Shp\Seo\Package;

use Shp\Seo\Plugin;
use WP_Post;
use WP_Term;
use WP_User;

/**
 * The output in the <head> of the front end: the meta description, author
 * and publisher, Open Graph and X (Twitter) tags, and the structured data
 * (JSON-LD) of the publisher, the website and the current page.
 *
 * The SEO title is only used in og:title. The <title> element, which the
 * browser shows in the tab, stays as WordPress makes it (without the tagline
 * on the front page, unless switched on in the settings).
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
		add_filter('document_title_parts', [$this, 'removeTagline'], 20);
		add_action('wp_head', [$this, 'printTags'], 2);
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

		$publisher = $this->publisher();
		$author = $data['post'] ? $this->author($data['post']) : null;

		if ($author) {
			$tags[] = ['name', 'author', $author['name']];
		}

		$tags[] = ['name', 'publisher', $publisher['name']];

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
			$open_graph['article:author'] = $author['url'] ?? '';
			$open_graph['article:publisher'] = (string) Plugin::setting('publisher_facebook') ?: $publisher['url'];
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
	 * The structured data: the publisher and the website, and on single
	 * pages and posts the page itself, with its author and publisher. Only on
	 * the front page and on single pages and posts.
	 *
	 * @return void
	 */
	private function printSchema(): void
	{
		$data = $this->data();

		if (! is_front_page() && ! $data['post']) {
			return;
		}

		$home = home_url('/');
		$language = str_replace('_', '-', get_locale());
		$publisher = $this->publisher();

		$publisher_node = [
			'@type' => $publisher['type'],
			'@id' => $publisher['id'],
			'name' => $publisher['name'],
			'url' => $publisher['url'],
		];

		$logo = $this->logo();

		if ($logo) {
			$publisher_node[$publisher['type'] === 'Person' ? 'image' : 'logo'] = [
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
			'name' => $this->plainText(get_bloginfo('name')),
			'inLanguage' => $language,
			'publisher' => ['@id' => $publisher['id']],
		];

		if (is_front_page() && $data['description'] !== '') {
			$website['description'] = $data['description'];
		}

		$graph = [$website, $publisher_node];

		if ($data['post']) {
			$post = $data['post'];
			$is_article = $data['type'] === 'article';

			$page = [
				'@type' => $is_article ? 'Article' : 'WebPage',
				'@id' => $data['url'] . '#' . ($is_article ? 'article' : 'webpage'),
				'url' => $data['url'],
				($is_article ? 'headline' : 'name') => $data['title'],
				'inLanguage' => $language,
				'isPartOf' => ['@id' => "{$home}#website"],
				'datePublished' => (string) get_post_time('c', true, $post),
				'dateModified' => (string) get_post_modified_time('c', true, $post),
				'publisher' => ['@id' => $publisher['id']],
			];

			if ($data['description'] !== '') {
				$page['description'] = $data['description'];
			}

			if ($data['image']) {
				$page['image'] = $data['image']['url'];
			}

			$author = $this->author($post);

			if ($author && $author['id'] === $publisher['id']) {
				$page['author'] = ['@id' => $publisher['id']];
			} elseif ($author) {
				$page['author'] = array_filter([
					'@type' => 'Person',
					'name' => $author['name'],
					'url' => $author['url'],
				]);
			}

			$graph[] = $page;
		}

		$schema = (array) apply_filters('shp_seo_schema', [
			'@context' => 'https://schema.org',
			'@graph' => $graph,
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
	 * The publisher of the website, from the settings. By default the
	 * website itself: its name and URL.
	 *
	 * @return array{type: string, id: string, name: string, url: string}
	 */
	private function publisher(): array
	{
		$home = home_url('/');
		$type = (string) Plugin::setting('publisher');
		$publisher = [
			'type' => 'Organization',
			'id' => "{$home}#publisher",
			'name' => $this->plainText(get_bloginfo('name')),
			'url' => $home,
		];

		if ($type !== 'website') {
			$publisher['type'] = $type === 'person' ? 'Person' : 'Organization';
			$publisher['name'] = $this->plainText((string) Plugin::setting('publisher_name')) ?: $publisher['name'];
			$publisher['url'] = (string) Plugin::setting('publisher_url') ?: $publisher['url'];
		}

		return (array) apply_filters('shp_seo_publisher', $publisher);
	}

	/**
	 * The author of a page or post, from the settings: the publisher (the
	 * default), the WordPress user who wrote it, or a fixed name
	 *
	 * @param WP_Post $post
	 * @return array{id: string, name: string, url: string}|null
	 */
	private function author(WP_Post $post): ?array
	{
		$setting = (string) Plugin::setting('author');
		$author = null;

		if ($setting === 'post_author') {
			$user = get_userdata((int) $post->post_author);

			if ($user) {
				$author = [
					'id' => '',
					'name' => $this->plainText($user->display_name),
					'url' => $user->user_url ?: get_author_posts_url($user->ID),
				];
			}
		} elseif ($setting === 'custom') {
			$name = $this->plainText((string) Plugin::setting('author_name'));
			$author = $name !== '' ? ['id' => '', 'name' => $name, 'url' => ''] : null;
		} else {
			$publisher = $this->publisher();
			$author = ['id' => $publisher['id'], 'name' => $publisher['name'], 'url' => $publisher['url']];
		}

		$author = apply_filters('shp_seo_author', $author, $post);

		return is_array($author) && ($author['name'] ?? '') !== '' ? $author : null;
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
