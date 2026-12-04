<?php

namespace Shp\Seo;

use Shp\Seo\Package\AdminColumns;
use Shp\Seo\Package\Cli;
use Shp\Seo\Package\Deactivation;
use Shp\Seo\Package\Editor;
use Shp\Seo\Package\ExcludeFromSearch;
use Shp\Seo\Package\Head;
use Shp\Seo\Package\Meta;
use Shp\Seo\Package\MigrationPage;
use Shp\Seo\Package\Settings;

/**
 * Loads the translations and starts the packages. Holds the names of the
 * post meta and the option, and the logic which several packages share.
 */
class Plugin
{
	public const TEXT_DOMAIN = 'shp-seo';

	/**
	 * Post meta keys. Protected (underscore), so they aren't shown in the Custom Fields box.
	 */
	public const META_TITLE = '_shp_seo_title';
	public const META_DESCRIPTION = '_shp_seo_description';
	public const META_IMAGE = '_shp_seo_image';
	public const META_EXCLUDE = '_shp_seo_exclude_from_search';

	/**
	 * Option holding the settings (an array, see Settings::defaults())
	 */
	public const OPTION = 'shp_seo';

	private string $file = '';

	/**
	 * Initialises the plugin and its packages.
	 *
	 * @param string $file The main plugin file.
	 * @return void
	 */
	public function run(string $file): void
	{
		$this->file = $file;

		add_action('init', [$this, 'loadTranslations']);

		// Other plugins are only loaded after this one, so the check for
		// another SEO plugin has to wait until all of them are there.
		add_action('plugins_loaded', [$this, 'startPackages']);
	}

	/**
	 * Load plugin textdomain for translations
	 *
	 * @return void
	 */
	public function loadTranslations(): void
	{
		load_plugin_textdomain(self::TEXT_DOMAIN, false, dirname(plugin_basename($this->file)) . '/languages');
	}

	/**
	 * Starts the packages, unless another SEO plugin is active. Two plugins
	 * would print the description and Open Graph tags twice.
	 *
	 * @return void
	 */
	public function startPackages(): void
	{
		// The migration from Yoast SEO also runs while Yoast is still active,
		// and the question whether to delete the data when deactivating
		(new MigrationPage())->run();
		(new Cli())->run();
		(new Deactivation($this->file))->run();

		if (self::otherSeoPlugin()) {
			add_action('admin_notices', [$this, 'showConflictNotice']);
			return;
		}

		(new Meta())->run();
		(new ExcludeFromSearch())->run();
		(new Editor($this->file))->run();
		(new Settings($this->file))->run();
		(new AdminColumns())->run();
		(new Head())->run();
	}

	/**
	 * The name of another active SEO plugin, or an empty string
	 *
	 * @return string
	 */
	public static function otherSeoPlugin(): string
	{
		$plugins = [
			'WPSEO_VERSION' => 'Yoast SEO',
			'RANK_MATH_VERSION' => 'Rank Math',
			'AIOSEO_VERSION' => 'All in One SEO',
			'SEOPRESS_VERSION' => 'SEOPress',
			'THE_SEO_FRAMEWORK_VERSION' => 'The SEO Framework',
		];

		foreach ($plugins as $constant => $name) {
			if (defined($constant)) {
				return $name;
			}
		}

		return '';
	}

	/**
	 * Tells administrators on the plugins screen that this plugin is switched off
	 *
	 * @return void
	 */
	public function showConflictNotice(): void
	{
		$screen = get_current_screen();

		if (! $screen || $screen->id !== 'plugins' || ! current_user_can('activate_plugins')) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(sprintf(
				/* translators: %s: name of the other SEO plugin */
				__('Say Hello SEO does nothing while %s is active.', 'shp-seo'),
				self::otherSeoPlugin()
			))
		);
	}

	/**
	 * The post types which have SEO fields: all public post types except media
	 *
	 * @return string[]
	 */
	public static function postTypes(): array
	{
		$post_types = get_post_types(['public' => true]);
		unset($post_types['attachment']);

		return (array) apply_filters('shp_seo_post_types', array_values($post_types));
	}

	/**
	 * One setting, or the default from Settings::defaults()
	 *
	 * @param string $key
	 * @return mixed
	 */
	public static function setting(string $key)
	{
		$settings = wp_parse_args((array) get_option(self::OPTION, []), Settings::defaults());

		return $settings[$key] ?? null;
	}
}
