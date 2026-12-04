<?php

namespace Shp\Seo\Package;

use Shp\Seo\Plugin;

/**
 * An "SEO" column in the admin lists of the post types with SEO fields,
 * before the date column: the SEO title in bold and the meta description
 * below it. Switched on and off with the "admin_columns" setting (on by
 * default).
 */
class AdminColumns
{
	private const COLUMN = 'shp_seo';

	public function run(): void
	{
		add_action('admin_init', [$this, 'registerColumns']);
	}

	/**
	 * Post types are only all registered on init, so the columns are added
	 * on admin_init
	 *
	 * @return void
	 */
	public function registerColumns(): void
	{
		if (! Plugin::setting('admin_columns')) {
			return;
		}

		foreach (Plugin::postTypes() as $post_type) {
			add_filter("manage_{$post_type}_posts_columns", [$this, 'addColumn']);
			add_action("manage_{$post_type}_posts_custom_column", [$this, 'renderColumn'], 10, 2);
		}

		add_action('admin_head-edit.php', [$this, 'printStyles']);
	}

	/**
	 * Adds the column before the date column, or at the end if there is none
	 *
	 * @param array $columns
	 * @return array
	 */
	public function addColumn($columns)
	{
		$label = __('SEO', 'shp-seo');

		if (! isset($columns['date'])) {
			$columns[self::COLUMN] = $label;
			return $columns;
		}

		$new = [];

		foreach ($columns as $key => $value) {
			if ($key === 'date') {
				$new[self::COLUMN] = $label;
			}

			$new[$key] = $value;
		}

		return $new;
	}

	/**
	 * @param string $column
	 * @param int $post_id
	 * @return void
	 */
	public function renderColumn($column, $post_id): void
	{
		if ($column !== self::COLUMN) {
			return;
		}

		$title = trim((string) get_post_meta($post_id, Plugin::META_TITLE, true));
		$description = trim((string) get_post_meta($post_id, Plugin::META_DESCRIPTION, true));

		if ($title === '' && $description === '') {
			printf(
				'<span aria-hidden="true">—</span><span class="screen-reader-text">%s</span>',
				esc_html__('No SEO title or description', 'shp-seo')
			);
			return;
		}

		if ($title !== '') {
			printf('<strong class="shp-seo-column__title">%s</strong>', esc_html($title));
		}

		if ($description !== '') {
			printf('<span class="shp-seo-column__description">%s</span>', esc_html($description));
		}
	}

	/**
	 * Width of the column, and the description on its own line
	 *
	 * @return void
	 */
	public function printStyles(): void
	{
		$screen = get_current_screen();

		if (! $screen || ! in_array($screen->post_type, Plugin::postTypes(), true)) {
			return;
		}

		echo '<style>.fixed .column-shp_seo{width:30%}.shp-seo-column__title,.shp-seo-column__description{display:block}.shp-seo-column__title+.shp-seo-column__description{margin-top:.25em}</style>' . "\n";
	}
}
