<?php

namespace Shp\Seo\Package;

use Shp\Seo\Plugin;

/**
 * The "SEO" panel in the Block Editor's document sidebar (assets/scripts/editor.js).
 * No build step: the script uses the wp.* globals.
 */
class Editor
{
	private string $url;
	private string $path;

	public function __construct(string $file)
	{
		$this->url = plugin_dir_url($file);
		$this->path = plugin_dir_path($file);
	}

	public function run(): void
	{
		add_action('enqueue_block_editor_assets', [$this, 'enqueueAssets']);
	}

	/**
	 * Only for the post types which have the meta, not in the Site Editor
	 *
	 * @return void
	 */
	public function enqueueAssets(): void
	{
		$screen = get_current_screen();

		if (! $screen || $screen->base !== 'post' || ! in_array($screen->post_type, Plugin::postTypes(), true)) {
			return;
		}

		wp_enqueue_script(
			'shp-seo-editor',
			"{$this->url}assets/scripts/editor.js",
			['wp-block-editor', 'wp-components', 'wp-core-data', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins'],
			(string) filemtime("{$this->path}assets/scripts/editor.js"),
			['in_footer' => true]
		);

		wp_localize_script('shp-seo-editor', 'shpSeo', [
			'meta' => [
				'title' => Plugin::META_TITLE,
				'description' => Plugin::META_DESCRIPTION,
				'image' => Plugin::META_IMAGE,
			],
			'siteName' => html_entity_decode(get_bloginfo('name'), ENT_QUOTES),
			'separator' => html_entity_decode(apply_filters('document_title_separator', '-'), ENT_QUOTES),
		]);

		wp_set_script_translations('shp-seo-editor', 'shp-seo', "{$this->path}languages");
	}
}
