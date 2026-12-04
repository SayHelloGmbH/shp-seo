<?php

namespace Shp\Seo;

/**
 * The data the plugin stores, and how to remove it. "Exclude from search" is
 * part of it, but not counted in countPosts(), which counts the SEO texts. Used when the plugin is
 * deactivated with "Delete the SEO data" (Package\Deactivation) and when it
 * is deleted (uninstall.php).
 */
class Data
{
	/**
	 * The number of posts with at least one SEO field
	 *
	 * @return int
	 */
	public static function countPosts(): int
	{
		global $wpdb;

		return (int) $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s, %s) AND meta_value NOT IN ('', '0')",
			Plugin::META_TITLE,
			Plugin::META_DESCRIPTION,
			Plugin::META_IMAGE
		));
	}

	/**
	 * Removes the settings, the SEO fields of all posts and the cached
	 * update information
	 *
	 * @return void
	 */
	public static function delete(): void
	{
		delete_option(Plugin::OPTION);

		delete_post_meta_by_key(Plugin::META_TITLE);
		delete_post_meta_by_key(Plugin::META_DESCRIPTION);
		delete_post_meta_by_key(Plugin::META_IMAGE);
		delete_post_meta_by_key(Plugin::META_EXCLUDE);
		delete_option('shp_seo_legacy_exclusion_migrated');

		delete_site_transient('shp_seo_update_info');
	}
}
