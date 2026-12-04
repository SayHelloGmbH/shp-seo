<?php

/**
 * Removes the settings and the SEO fields of all pages and posts
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

require_once __DIR__ . '/src/Plugin.php';
require_once __DIR__ . '/src/Data.php';

Shp\Seo\Data::delete();
