<?php

/**
 * Removes the settings and the SEO fields of all pages and posts
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

delete_option('shp_seo');

delete_post_meta_by_key('_shp_seo_title');
delete_post_meta_by_key('_shp_seo_description');
delete_post_meta_by_key('_shp_seo_image');
