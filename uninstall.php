<?php

/**
 * Removes the settings and the SEO fields of all pages and posts when the
 * plugin is deleted in the admin. Uninstalling with WP-CLI
 * (wp plugin uninstall) keeps the data. wp plugin delete doesn't run this
 * file at all.
 */

if (! defined('WP_UNINSTALL_PLUGIN')) {
	exit;
}

if (defined('WP_CLI') && WP_CLI) {
	return;
}

require_once __DIR__ . '/src/Plugin.php';
require_once __DIR__ . '/src/Data.php';

Shp\Seo\Data::delete();
