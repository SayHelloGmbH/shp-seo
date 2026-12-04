<?php

namespace Shp\Seo\Migration;

use Shp\Seo\Plugin;
use Shp\Seo\Package\Settings as SettingsData;
use WP_Post;

/**
 * Copies the SEO data of Yoast SEO into this plugin: the SEO title, meta
 * description and social image of each post, its noindex setting (as
 * "Exclude from search"), and the description of the
 * website, the default social image and the logo from Yoast's settings.
 *
 * Yoast's data is only read, never changed or deleted, so the migration can
 * be repeated, and Yoast can still be active while it runs. Yoast's snippet
 * variables (%%title%%, %%sep%%, %%sitename%% and so on) are replaced with
 * their values. Existing values of this plugin are kept unless $overwrite is
 * true.
 *
 * Used by the Tools page (Package\MigrationPage) and the WP-CLI command
 * (Package\Cli).
 */
class Yoast
{
	public const STATUS_MIGRATED = 'migrated';
	public const STATUS_EXISTS = 'exists';
	public const STATUS_DEFAULT = 'default';
	public const STATUS_EMPTY = 'empty';
	public const STATUS_SAME = 'same';

	/**
	 * Yoast's post meta keys
	 */
	private const META_TITLE = '_yoast_wpseo_title';
	private const META_DESCRIPTION = '_yoast_wpseo_metadesc';
	private const META_IMAGE_ID = '_yoast_wpseo_opengraph-image-id';
	private const META_IMAGE = '_yoast_wpseo_opengraph-image';
	private const META_TWITTER_IMAGE_ID = '_yoast_wpseo_twitter-image-id';
	private const META_NOINDEX = '_yoast_wpseo_meta-robots-noindex';
	private const META_CANONICAL = '_yoast_wpseo_canonical';

	/**
	 * Yoast's title separators, by the name it saves in its settings
	 */
	private const SEPARATORS = [
		'sc-dash' => '-',
		'sc-ndash' => '–',
		'sc-mdash' => '—',
		'sc-colon' => ':',
		'sc-middot' => '·',
		'sc-bull' => '•',
		'sc-star' => '*',
		'sc-smstar' => '⋆',
		'sc-pipe' => '|',
		'sc-tilde' => '~',
		'sc-laquo' => '«',
		'sc-raquo' => '»',
		'sc-lt' => '<',
		'sc-gt' => '>',
	];

	private bool $dry_run;
	private bool $overwrite;

	/**
	 * @var array<int, array{id: int, object: string, field: string, value: string, status: string}>
	 */
	private array $rows = [];

	/**
	 * @var string[]
	 */
	private array $notes = [];

	public function __construct(bool $dry_run = true, bool $overwrite = false)
	{
		$this->dry_run = $dry_run;
		$this->overwrite = $overwrite;
	}

	/**
	 * Is there anything from Yoast SEO in the database?
	 *
	 * @return bool
	 */
	public static function hasData(): bool
	{
		global $wpdb;

		if (get_option('wpseo_titles') || get_option('wpseo_social')) {
			return true;
		}

		return (bool) $wpdb->get_var("SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_yoast\\_wpseo\\_%' LIMIT 1");
	}

	/**
	 * Runs the migration, or only works out what it would do ($dry_run)
	 *
	 * @return array{rows: array, notes: string[], summary: array<string, int>}
	 */
	public function migrate(): array
	{
		$this->rows = [];
		$this->notes = [];

		$this->migratePosts();
		$this->migrateSettings();
		$this->noteUnsupported();

		$summary = [];

		foreach ($this->rows as $row) {
			$summary[$row['status']] = ($summary[$row['status']] ?? 0) + 1;
		}

		return [
			'rows' => $this->rows,
			'notes' => $this->notes,
			'summary' => $summary,
		];
	}

	/**
	 * Human-readable labels of the statuses
	 *
	 * @param bool $dry_run
	 * @return array<string, string>
	 */
	public static function statusLabels(bool $dry_run): array
	{
		return [
			self::STATUS_MIGRATED => $dry_run ? __('Will be copied', 'shp-seo') : __('Copied', 'shp-seo'),
			self::STATUS_EXISTS => __('Kept: already has a value', 'shp-seo'),
			self::STATUS_DEFAULT => __('Skipped: same as the default', 'shp-seo'),
			self::STATUS_EMPTY => __('Skipped: empty', 'shp-seo'),
			self::STATUS_SAME => __('Skipped: already copied', 'shp-seo'),
		];
	}

	/**
	 * Human-readable labels of the fields
	 *
	 * @return array<string, string>
	 */
	public static function fieldLabels(): array
	{
		return [
			'title' => __('SEO title', 'shp-seo'),
			'description' => __('Meta description', 'shp-seo'),
			'image' => __('Social image', 'shp-seo'),
			'exclude' => __('Exclude from search', 'shp-seo'),
			'setting_description' => __('Description of the website', 'shp-seo'),
			'setting_image' => __('Default social image', 'shp-seo'),
			'setting_logo' => __('Logo', 'shp-seo'),
			'setting_publisher_name' => __('Name of the publisher', 'shp-seo'),
			'setting_publisher_facebook' => __('Facebook page', 'shp-seo'),
		];
	}

	/**
	 * Title, description, image and noindex of every post which has them in Yoast
	 *
	 * @return void
	 */
	private function migratePosts(): void
	{
		global $wpdb;

		$post_types = Plugin::postTypes();

		if (empty($post_types)) {
			return;
		}

		$keys = [self::META_TITLE, self::META_DESCRIPTION, self::META_IMAGE_ID, self::META_IMAGE, self::META_TWITTER_IMAGE_ID, self::META_NOINDEX];
		$key_placeholders = implode(',', array_fill(0, count($keys), '%s'));
		$type_placeholders = implode(',', array_fill(0, count($post_types), '%s'));

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$results = $wpdb->get_results($wpdb->prepare(
			"SELECT m.post_id, m.meta_key, m.meta_value
			FROM {$wpdb->postmeta} m
			INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE m.meta_key IN ({$key_placeholders})
			AND p.post_type IN ({$type_placeholders})
			AND p.post_status NOT IN ('auto-draft', 'trash', 'inherit')
			AND m.meta_value != ''
			ORDER BY p.post_type, p.menu_order, p.post_title",
			array_merge($keys, $post_types)
		), ARRAY_A);

		$by_post = [];

		foreach ($results as $result) {
			$by_post[(int) $result['post_id']][$result['meta_key']] = $result['meta_value'];
		}

		foreach ($by_post as $post_id => $meta) {
			$post = get_post($post_id);

			if (! $post instanceof WP_Post) {
				continue;
			}

			if (isset($meta[self::META_TITLE])) {
				$this->migrateTitle($post, $meta[self::META_TITLE]);
			}

			if (isset($meta[self::META_DESCRIPTION])) {
				$description = $this->cleanText($this->replaceVariables($meta[self::META_DESCRIPTION], $post));
				$this->setPostMeta($post, 'description', Plugin::META_DESCRIPTION, $description, $description === '' ? self::STATUS_EMPTY : null);
			}

			$image_id = (int) ($meta[self::META_IMAGE_ID] ?? 0);

			if (! $image_id && ! empty($meta[self::META_IMAGE])) {
				$image_id = attachment_url_to_postid($meta[self::META_IMAGE]);
			}

			if (! $image_id) {
				$image_id = (int) ($meta[self::META_TWITTER_IMAGE_ID] ?? 0);
			}

			if ($image_id && wp_attachment_is_image($image_id)) {
				// The featured image is used anyway, so there is no need to set it twice
				$status = $image_id === (int) get_post_thumbnail_id($post) ? self::STATUS_DEFAULT : null;
				$this->setPostMeta($post, 'image', Plugin::META_IMAGE, $image_id, $status);
			}

			// Yoast saves 1 for noindex, 2 for index and 0 for the default of the post type
			if (($meta[self::META_NOINDEX] ?? '') === '1') {
				$this->setPostMeta($post, 'exclude', Plugin::META_EXCLUDE, true, null);
			}
		}
	}

	/**
	 * The SEO title is only used in og:title, next to og:site_name, so the
	 * name of the website at the end of Yoast's titles is removed. A title
	 * which is then only the page title is not copied, so that it follows
	 * changes to the page title.
	 *
	 * @param WP_Post $post
	 * @param string $yoast_title
	 * @return void
	 */
	private function migrateTitle(WP_Post $post, string $yoast_title): void
	{
		$title = $this->removeSiteName($this->cleanText($this->replaceVariables($yoast_title, $post)));
		$status = null;

		if ($title === '') {
			$status = self::STATUS_EMPTY;
		} elseif ($this->isDefaultTitle($title, $post)) {
			$status = self::STATUS_DEFAULT;
		}

		$this->setPostMeta($post, 'title', Plugin::META_TITLE, $title, $status);
	}

	/**
	 * @param WP_Post $post
	 * @param string $field title, description or image
	 * @param string $meta_key
	 * @param string|int $value
	 * @param string|null $status A reason to skip it, or null to copy it
	 * @return void
	 */
	private function setPostMeta(WP_Post $post, string $field, string $meta_key, $value, ?string $status): void
	{
		$existing = get_post_meta($post->ID, $meta_key, true);

		if ($status === null && ! empty($existing)) {
			if ((string) $existing === (string) $value) {
				$status = self::STATUS_SAME;
			} elseif (! $this->overwrite) {
				$status = self::STATUS_EXISTS;
			}
		}

		if ($status === null) {
			$status = self::STATUS_MIGRATED;

			if (! $this->dry_run) {
				update_post_meta($post->ID, $meta_key, $value);
			}
		}

		$this->rows[] = [
			'id' => $post->ID,
			'object' => $post->post_title !== '' ? $post->post_title : sprintf('#%d', $post->ID),
			'field' => $field,
			'value' => $this->postValueLabel($field, $value),
			'status' => $status,
		];
	}

	/**
	 * The value of a post field, for the report
	 *
	 * @param string $field
	 * @param string|int|bool $value
	 * @return string
	 */
	private function postValueLabel(string $field, $value): string
	{
		if ($field === 'image') {
			return $this->imageLabel((int) $value);
		}

		if ($field === 'exclude') {
			return _x('Yes (noindex in Yoast)', 'Value in the migration report', 'shp-seo');
		}

		return (string) $value;
	}

	/**
	 * The description of the website, the default social image and the logo
	 *
	 * @return void
	 */
	private function migrateSettings(): void
	{
		$titles = (array) get_option('wpseo_titles', []);
		$social = (array) get_option('wpseo_social', []);

		if (empty($titles) && empty($social)) {
			return;
		}

		$settings = wp_parse_args((array) get_option(Plugin::OPTION, []), SettingsData::defaults());
		$new = $settings;

		// Description of the front page
		$description = (string) ($titles['metadesc-home-wpseo'] ?? '');

		if ($description === '') {
			$description = (string) ($social['og_frontpage_desc'] ?? '');
		}

		$description = $this->cleanText($this->replaceVariables($description, null));

		if ($description !== '') {
			$new['description'] = $this->setSetting($settings, 'description', $description);
		}

		// Default social image
		$image_id = (int) ($social['og_default_image_id'] ?? 0);

		if (! $image_id && ! empty($social['og_default_image'])) {
			$image_id = attachment_url_to_postid($social['og_default_image']);
		}

		if ($image_id && wp_attachment_is_image($image_id)) {
			$new['image'] = $this->setSetting($settings, 'image', $image_id);
		}

		// Logo of the organisation
		$logo_id = ($titles['company_or_person'] ?? 'company') === 'company' ? (int) ($titles['company_logo_id'] ?? 0) : 0;

		if ($logo_id && wp_attachment_is_image($logo_id)) {
			$new['logo'] = $this->setSetting($settings, 'logo', $logo_id);
		}

		// Publisher: an organisation with another name than the website
		$company_name = trim((string) ($titles['company_name'] ?? ''));
		$is_company = ($titles['company_or_person'] ?? 'company') === 'company';

		if ($is_company && $company_name !== '' && $company_name !== html_entity_decode(get_bloginfo('name'), ENT_QUOTES)) {
			$new['publisher_name'] = $this->setSetting($settings, 'publisher_name', $company_name);

			if ($new['publisher_name'] === $company_name) {
				$new['publisher'] = 'organization';
			}
		}

		if (! $is_company) {
			$this->notes[] = __('In Yoast, the website belongs to a person. The publisher was not copied: set it in the SEO settings.', 'shp-seo');
		}

		$facebook = esc_url_raw((string) ($social['facebook_site'] ?? ''));

		if ($facebook !== '') {
			$new['publisher_facebook'] = $this->setSetting($settings, 'publisher_facebook', $facebook);
		}

		if (! $this->dry_run && $new !== $settings) {
			update_option(Plugin::OPTION, $new);
		}

		if (get_option('show_on_front') === 'posts' && ! empty($titles['title-home-wpseo'])) {
			$this->notes[] = __('The SEO title of the front page (a list of posts) was not copied: this plugin uses the name of the website there.', 'shp-seo');
		}
	}

	/**
	 * @param array $settings The current settings
	 * @param string $key
	 * @param string|int $value
	 * @return string|int The value to save
	 */
	private function setSetting(array $settings, string $key, $value)
	{
		$status = self::STATUS_MIGRATED;

		if (! empty($settings[$key])) {
			if ($settings[$key] === $value) {
				$status = self::STATUS_SAME;
			} elseif (! $this->overwrite) {
				$status = self::STATUS_EXISTS;
			}
		}

		$this->rows[] = [
			'id' => 0,
			'object' => __('Settings', 'shp-seo'),
			'field' => "setting_{$key}",
			'value' => is_int($value) ? $this->imageLabel($value) : $value,
			'status' => $status,
		];

		return $status === self::STATUS_MIGRATED ? $value : $settings[$key];
	}

	/**
	 * Yoast data which this plugin has no place for
	 *
	 * @return void
	 */
	private function noteUnsupported(): void
	{
		global $wpdb;

		$canonical = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value != ''", self::META_CANONICAL));
		$terms = (array) get_option('wpseo_taxonomy_meta', []);

		// noindex for a whole post type, in Yoast's settings
		$titles = (array) get_option('wpseo_titles', []);

		foreach (Plugin::postTypes() as $post_type) {
			if (empty($titles["noindex-{$post_type}"])) {
				continue;
			}

			$object = get_post_type_object($post_type);

			$this->notes[] = sprintf(
				/* translators: %s: name of the post type, e.g. "Pages" */
				__('In Yoast’s settings, all “%s” are set to noindex. This was not copied: set “Exclude from search” on each one if needed.', 'shp-seo'),
				$object ? $object->labels->name : $post_type
			);
		}

		if ($canonical) {
			$this->notes[] = sprintf(
				/* translators: %d: number of posts */
				_n('%d post has its own canonical URL in Yoast. This plugin uses the URL WordPress gives the post.', '%d posts have their own canonical URL in Yoast. This plugin uses the URL WordPress gives each post.', $canonical, 'shp-seo'),
				$canonical
			);
		}

		if (! empty(array_filter($terms))) {
			$this->notes[] = __('Yoast has SEO data for categories or tags. This plugin uses the description of the category or tag, so this data was not copied.', 'shp-seo');
		}
	}

	/**
	 * Replaces Yoast's snippet variables with their values. Variables which
	 * have no value outside of Yoast (page numbers, search terms) are removed.
	 *
	 * @param string $text
	 * @param WP_Post|null $post
	 * @return string
	 */
	private function replaceVariables(string $text, ?WP_Post $post): string
	{
		if (! str_contains($text, '%%')) {
			return $text;
		}

		$values = [
			'sitename' => get_bloginfo('name'),
			'sitedesc' => get_bloginfo('description'),
			'sep' => $this->separator(),
			'currentyear' => wp_date('Y'),
			'currentmonth' => wp_date('F'),
			'currentday' => wp_date('j'),
			'currentdate' => wp_date(get_option('date_format')),
		];

		if ($post) {
			$categories = get_the_category($post->ID);
			$category = $categories[0]->name ?? '';
			$primary = (int) get_post_meta($post->ID, '_yoast_wpseo_primary_category', true);

			if ($primary && ($term = get_term($primary)) && ! is_wp_error($term)) {
				$category = $term->name;
			}

			$values += [
				'title' => $post->post_title,
				'parent_title' => $post->post_parent ? get_the_title($post->post_parent) : '',
				'excerpt' => has_excerpt($post) ? $post->post_excerpt : wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 30, '…'),
				'excerpt_only' => $post->post_excerpt,
				'category' => $category,
				'primary_category' => $category,
				'tag' => implode(', ', wp_list_pluck(get_the_tags($post->ID) ?: [], 'name')),
				'date' => get_the_date('', $post),
				'modified' => get_the_modified_date('', $post),
				'name' => get_the_author_meta('display_name', (int) $post->post_author),
				'id' => (string) $post->ID,
				'pt_single' => (string) (get_post_type_object($post->post_type)->labels->singular_name ?? ''),
				'pt_plural' => (string) (get_post_type_object($post->post_type)->labels->name ?? ''),
			];
		}

		return (string) preg_replace_callback('/%%([a-z0-9_]+)%%/i', function (array $matches) use ($values, $post): string {
			$name = strtolower($matches[1]);

			if (isset($values[$name])) {
				return (string) $values[$name];
			}

			// Custom fields: %%cf_fieldname%%
			if ($post && str_starts_with($name, 'cf_')) {
				return (string) get_post_meta($post->ID, substr($matches[1], 3), true);
			}

			return '';
		}, $text);
	}

	/**
	 * Plain text on one line, without separators left over at the start or
	 * the end, or next to each other, by removed variables
	 *
	 * @param string $text
	 * @return string
	 */
	private function cleanText(string $text): string
	{
		$text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = trim((string) preg_replace('/\s+/u', ' ', $text));

		$separator = preg_quote($this->separator(), '/');

		// Doubled separators: "Title – – Site"
		$text = (string) preg_replace("/({$separator})(\s*{$separator})+/u", '$1', $text);

		// Separators at the start or the end
		return trim((string) preg_replace("/^(\s*{$separator}\s*)+|(\s*{$separator}\s*)+$/u", '', $text));
	}

	/**
	 * Removes the name of the website from the end of a title: "Page – Site"
	 * becomes "Page". A title which is only the name of the website is kept.
	 *
	 * @param string $title
	 * @return string
	 */
	private function removeSiteName(string $title): string
	{
		$site_name = preg_quote(html_entity_decode(get_bloginfo('name'), ENT_QUOTES | ENT_HTML5, 'UTF-8'), '/');
		$stripped = trim((string) preg_replace("/\\s*[-–—:·•*⋆|~«»<>]\\s*{$site_name}$/iu", '', $title));

		return $stripped !== '' ? $stripped : $title;
	}

	/**
	 * Is the title the same as the page title (or the name of the website on
	 * the front page)?
	 * Different separators count as the same.
	 *
	 * @param string $title
	 * @param WP_Post $post
	 * @return bool
	 */
	private function isDefaultTitle(string $title, WP_Post $post): bool
	{
		$normalise = fn (string $text): string => trim((string) preg_replace(
			'/\s*[-–—:·•*⋆|~«»<>]\s*/u',
			' | ',
			mb_strtolower(str_replace('~', '', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')))
		));

		$post_title = $post->post_title;
		$site_name = get_bloginfo('name');
		$is_front_page = get_option('show_on_front') === 'page' && (int) get_option('page_on_front') === $post->ID;

		$default = $is_front_page ? $site_name : $post_title;

		return $normalise($title) === $normalise($default);
	}

	/**
	 * Yoast's title separator
	 *
	 * @return string
	 */
	private function separator(): string
	{
		$titles = (array) get_option('wpseo_titles', []);

		return self::SEPARATORS[$titles['separator'] ?? ''] ?? '-';
	}

	/**
	 * The file name of an image, for the report
	 *
	 * @param int $image_id
	 * @return string
	 */
	private function imageLabel(int $image_id): string
	{
		$file = get_attached_file($image_id);

		return sprintf('#%d %s', $image_id, $file ? wp_basename($file) : '');
	}
}
