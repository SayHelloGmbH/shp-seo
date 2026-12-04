<?php

namespace Shp\Seo\Package;

use Shp\Seo\Plugin;

/**
 * Registers the SEO title, meta description and social image of each page
 * as post meta, available in the REST API so that the Block Editor can save them.
 */
class Meta
{
	public function run(): void
	{
		add_action('init', [$this, 'registerMeta'], 20);
	}

	/**
	 * @return void
	 */
	public function registerMeta(): void
	{
		$auth = fn ($allowed, $meta_key, $post_id) => current_user_can('edit_post', $post_id);

		foreach (Plugin::postTypes() as $post_type) {
			register_post_meta($post_type, Plugin::META_TITLE, [
				'type' => 'string',
				'single' => true,
				'default' => '',
				'show_in_rest' => true,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback' => $auth,
			]);

			register_post_meta($post_type, Plugin::META_DESCRIPTION, [
				'type' => 'string',
				'single' => true,
				'default' => '',
				'show_in_rest' => true,
				'sanitize_callback' => [self::class, 'sanitizeDescription'],
				'auth_callback' => $auth,
			]);

			register_post_meta($post_type, Plugin::META_IMAGE, [
				'type' => 'integer',
				'single' => true,
				'default' => 0,
				'show_in_rest' => true,
				'sanitize_callback' => 'absint',
				'auth_callback' => $auth,
			]);
		}
	}

	/**
	 * Plain text on one line
	 *
	 * @param mixed $value
	 * @return string
	 */
	public static function sanitizeDescription($value): string
	{
		return trim(preg_replace('/\s+/u', ' ', sanitize_textarea_field((string) $value)));
	}
}
