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
		// the settings can be prepared before switching, and the question
		// whether to delete the data when deactivating
		(new MigrationPage($this->file))->run();
		(new Cli())->run();
		(new Deactivation($this->file))->run();
		(new Settings($this->file))->run();

		if (self::otherSeoPlugin()) {
			add_action('admin_notices', [$this, 'showConflictNotice']);
			return;
		}

		(new Meta())->run();
		(new ExcludeFromSearch())->run();
		(new Editor($this->file))->run();
		(new AdminColumns())->run();
		(new Head())->run();
	}

	/**
	 * Well-known SEO plugins: name => [constant it defines, plugin files]
	 *
	 * @return array<string, array{0: string, 1: string[]}>
	 */
	private static function knownSeoPlugins(): array
	{
		return (array) apply_filters('shp_seo_other_seo_plugins', [
			'Yoast SEO' => ['WPSEO_VERSION', ['wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php']],
			'Rank Math' => ['RANK_MATH_VERSION', ['seo-by-rank-math/rank-math.php']],
			'All in One SEO' => ['AIOSEO_VERSION', ['all-in-one-seo-pack/all_in_one_seo_pack.php', 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php']],
			'SEOPress' => ['SEOPRESS_VERSION', ['wp-seopress/seopress.php']],
			'The SEO Framework' => ['THE_SEO_FRAMEWORK_VERSION', ['autodescription/autodescription.php']],
			'Slim SEO' => ['SLIM_SEO_VER', ['slim-seo/slim-seo.php']],
			'Squirrly SEO' => ['SQ_VERSION', ['squirrly-seo/squirrly.php']],
			'SmartCrawl' => ['SMARTCRAWL_VERSION', ['smartcrawl-seo/wpmu-dev-seo.php']],
			'WP Meta SEO' => ['WPMSEO_VERSION', ['wp-meta-seo/wp-meta-seo.php']],
		]);
	}

	/**
	 * The names of the other active SEO plugins: recognised by the constant
	 * they define or by their plugin file in the list of active plugins
	 *
	 * @return string[]
	 */
	public static function otherSeoPlugins(): array
	{
		$active = (array) get_option('active_plugins', []);

		if (is_multisite()) {
			$active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
		}

		$found = [];

		foreach (self::knownSeoPlugins() as $name => [$constant, $files]) {
			if (defined($constant) || array_intersect($files, $active)) {
				$found[] = $name;
			}
		}

		return $found;
	}

	/**
	 * The name of another active SEO plugin, or an empty string
	 *
	 * @return string
	 */
	public static function otherSeoPlugin(): string
	{
		return self::otherSeoPlugins()[0] ?? '';
	}

	/**
	 * An error notice on all admin screens for users who can manage plugins:
	 * two SEO plugins would print the description and Open Graph tags twice,
	 * so the features of this plugin are suppressed
	 *
	 * @return void
	 */
	public function showConflictNotice(): void
	{
		if (! current_user_can('activate_plugins')) {
			return;
		}

		$others = self::otherSeoPlugins();
		$names = wp_sprintf_l('%l', $others);

		$message = sprintf(
			/* translators: %s: name(s) of the other SEO plugin(s) */
			_n(
				'Say Hello SEO and %s are both active. Only one SEO plugin should be active, so the features of Say Hello SEO are suppressed. Deactivate one of them.',
				'Say Hello SEO, %s are all active. Only one SEO plugin should be active, so the features of Say Hello SEO are suppressed. Deactivate all but one of them.',
				count($others),
				'shp-seo'
			),
			$names
		);

		$link = '';

		if (in_array('Yoast SEO', $others, true) && current_user_can('manage_options')) {
			$link = sprintf(
				' <a href="%s">%s</a>',
				esc_url(admin_url('tools.php?page=shp-seo-migration')),
				esc_html__('Copy the SEO data from Yoast SEO first', 'shp-seo')
			);
		} elseif (current_user_can('activate_plugins')) {
			$link = sprintf(' <a href="%s">%s</a>', esc_url(admin_url('plugins.php')), esc_html__('Go to the plugins', 'shp-seo'));
		}

		printf('<div class="notice notice-error"><p>%s%s</p></div>', esc_html($message), $link); // phpcs:ignore WordPress.Security.EscapeOutput -- $link is escaped above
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
