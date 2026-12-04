<?php

/**
 * Plugin Name:       Say Hello SEO
 * Plugin URI:        https://github.com/SayHelloGmbH/shp-seo
 * Description:       A lean SEO plugin: an SEO title, meta description and social image for each page, Open Graph tags and structured data for the website.
 * Author:            Say Hello GmbH
 * Author URI:        https://sayhello.ch/
 * Text Domain:       shp-seo
 * Domain Path:       /languages
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      8.3
 * Tested up to:      7.1
 * Update URI:        https://github.com/SayHelloGmbH/shp-seo
 */

if (! defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * Autoload PHP classes on demand
 */
spl_autoload_register(function ($class) {

	// project-specific namespace prefix
	$prefix = 'Shp\\Seo\\';

	// base directory for the namespace prefix
	$base_dir = __DIR__ . '/src/';

	// does the class use the namespace prefix?
	$len = strlen($prefix);

	if (strncmp($prefix, $class, $len) !== 0) {
		// no, move to the next registered autoloader
		return;
	}

	// get the relative class name
	$relative_class = substr($class, $len);

	// replace the namespace prefix with the base directory, replace namespace
	// separators with directory separators in the relative class name, append
	// with .php
	$file = $base_dir . str_replace('\\', '/', $relative_class) . '.php';

	// if the file exists, require it
	if (file_exists($file)) {
		require $file;
	}
});

register_deactivation_hook(__FILE__, [Shp\Seo\Package\Deactivation::class, 'deactivate']);

$shp_seo = new Shp\Seo\Plugin();
$shp_seo->run(__FILE__);

// Updates from the GitHub repository in the "Update URI" header. Not needed
// for normal page views, so the plugin header isn't read there.
if (is_admin() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) {
	(new Shp\Seo\Updater(__FILE__))->run();
}
