<?php

declare(strict_types=1);

namespace Shp\Seo;

defined('ABSPATH') || exit;

/**
 * Offers new versions of this plugin from its GitHub repository through
 * WordPress's own plugin update system.
 *
 * The repository is read from the plugin's "Update URI" header, e.g.
 * https://github.com/SayHelloGmbH/shp-seo. Every version tag in it
 * (such as "1.7.0", as git flow creates them) is a release: the highest one is
 * offered as the update, and its source archive is the update package.
 */
class Updater
{
	private const CACHE_KEY = 'shp_seo_update_info';

	/**
	 * How long a successful check is cached. WordPress itself only checks for
	 * plugin updates twice a day, so a shorter time would not show an update
	 * any sooner.
	 */
	private const CACHE_TIME = 6 * HOUR_IN_SECONDS;

	/**
	 * How long a failed check is cached, so an unreachable or rate-limited
	 * GitHub API does not slow down every admin page that checks for updates.
	 */
	private const ERROR_CACHE_TIME = HOUR_IN_SECONDS;

	private const TOKEN_CONSTANT = 'SHP_SEO_GITHUB_TOKEN';

	private string $file;

	/**
	 * @var array<string, string>|null
	 */
	private ?array $pluginData = null;

	/**
	 * Stores the path to the plugin's main file.
	 *
	 * @param string $file The absolute path to the plugin's main file.
	 */
	public function __construct(string $file)
	{
		$this->file = $file;
	}

	/**
	 * Registers the update hooks, if the "Update URI" header names a GitHub repository.
	 *
	 * @return void
	 */
	public function run(): void
	{
		if ('' === $this->getRepository()) {
			return;
		}

		add_filter('update_plugins_github.com', [$this, 'addUpdate'], 10, 3);
		add_filter('plugins_api', [$this, 'pluginInformation'], 10, 3);
		add_filter('upgrader_source_selection', [$this, 'fixSourceFolder'], 10, 4);
		add_filter('http_request_args', [$this, 'authorizeRequest'], 10, 2);
		add_action('upgrader_process_complete', [$this, 'clearCache'], 10, 0);
		add_filter('plugin_row_meta', [$this, 'usePluginUri'], 10, 3);
	}

	/**
	 * Reports this plugin's latest version to WordPress core's update check.
	 *
	 * Core calls this for every plugin whose "Update URI" is on github.com, so
	 * only this plugin's own file is answered. Core compares the versions
	 * itself: a newer one is listed as an update, otherwise the plugin is
	 * listed under "no_update", which also enables its auto-update toggle.
	 *
	 * @param mixed                $update      The update data so far, or false.
	 * @param array<string, mixed> $plugin_data The plugin's headers.
	 * @param string               $plugin_file The plugin file, relative to the plugins folder.
	 * @return mixed The update data for this plugin, otherwise unchanged.
	 */
	public function addUpdate(mixed $update, array $plugin_data, string $plugin_file): mixed
	{
		if ($this->getBasename() !== $plugin_file) {
			return $update;
		}

		$info = $this->getUpdateInfo();

		if (null === $info) {
			return $update;
		}

		return [
			'id' => $this->getPluginData('UpdateURI'),
			'slug' => $this->getSlug(),
			'plugin' => $plugin_file,
			'version' => $info['version'],
			'url' => $this->getPluginData('PluginURI'),
			'package' => $info['package'],
			'requires_php' => $this->getPluginData('RequiresPHP'),
			'icons' => [
				'1x' => plugins_url('assets/icon-128x128.png', $this->file),
				'2x' => plugins_url('assets/icon-256x256.png', $this->file),
				'svg' => plugins_url('assets/icon.svg', $this->file),
			],
			'banners' => [],
		];
	}

	/**
	 * Provides the details shown in the "View version details" popup on the
	 * Dashboard → Updates screen.
	 *
	 * @param mixed  $result The result so far.
	 * @param string $action The type of information requested.
	 * @param object $args   The request arguments, with the "slug".
	 * @return mixed The plugin information for this plugin, otherwise the result unchanged.
	 */
	public function pluginInformation(mixed $result, string $action, object $args): mixed
	{
		if ('plugin_information' !== $action || !isset($args->slug) || $this->getSlug() !== $args->slug) {
			return $result;
		}

		$info = $this->getUpdateInfo();

		if (null === $info) {
			return $result;
		}

		return (object) [
			'name' => $this->getPluginData('Name'),
			'slug' => $this->getSlug(),
			'version' => $info['version'],
			'author' => $this->getPluginData('Author'),
			'homepage' => $this->getPluginData('PluginURI'),
			'requires_php' => $this->getPluginData('RequiresPHP'),
			'download_link' => $info['package'],
			'sections' => [
				'description' => wp_kses_post($this->getPluginData('Description')),
			],
		];
	}

	/**
	 * Installs the update into this plugin's own folder.
	 *
	 * GitHub names the folder in its source archives after the owner, repository
	 * and commit, e.g. "SayHelloGmbH-shp-seo-1a2b3c4". WordPress
	 * installs a plugin into a folder named after the one in its ZIP file, so
	 * without this the update would be installed as a second, separate plugin
	 * and this one would be deactivated.
	 *
	 * @param mixed                $source        The path to the unpacked update, or a WP_Error.
	 * @param string               $remote_source The folder the update was unpacked into.
	 * @param mixed                $upgrader      The upgrader instance.
	 * @param array<string, mixed> $hook_extra    Extra arguments, with the "plugin" being updated.
	 * @return mixed The path to use, or a WP_Error if it could not be renamed.
	 */
	public function fixSourceFolder(mixed $source, string $remote_source, mixed $upgrader, array $hook_extra = []): mixed
	{
		global $wp_filesystem;

		if (!is_string($source) || ($hook_extra['plugin'] ?? '') !== $this->getBasename()) {
			return $source;
		}

		$expected = trailingslashit($remote_source) . $this->getSlug() . '/';

		if (untrailingslashit($source) === untrailingslashit($expected)) {
			return $source;
		}

		if (!$wp_filesystem instanceof \WP_Filesystem_Base || !$wp_filesystem->move($source, $expected, true)) {
			return new \WP_Error(
				'shp_seo_rename_failed',
				__('The update could not be moved into the plugin folder.', 'shp-seo')
			);
		}

		return $expected;
	}

	/**
	 * Adds the GitHub token to requests for this repository's API URLs, the
	 * update check and the download of the update package alike.
	 *
	 * @param array<string, mixed> $args The request arguments.
	 * @param string               $url  The request URL.
	 * @return array<string, mixed> The request arguments.
	 */
	public function authorizeRequest(array $args, string $url): array
	{
		$token = $this->getToken();

		if ('' === $token || !str_starts_with($url, $this->getApiBase() . '/')) {
			return $args;
		}

		$headers = is_array($args['headers'] ?? null) ? $args['headers'] : [];
		$headers['Authorization'] = 'Bearer ' . $token;
		$args['headers'] = $headers;

		return $args;
	}

	/**
	 * Forgets the cached update information, so the next check is fresh.
	 *
	 * @return void
	 */
	public function clearCache(): void
	{
		delete_site_transient(self::CACHE_KEY);
	}

	/**
	 * Links the plugin's row on the Plugins screen to its "Plugin URI" header
	 * instead of "View details", which would only show the description.
	 *
	 * @param array<int|string, mixed> $meta        The links and details below the description.
	 * @param string                   $plugin_file The plugin file of the row.
	 * @param array<string, mixed>     $plugin_data The plugin's headers and update data.
	 * @return array<int|string, mixed> The links, with "View details" replaced in this plugin's row.
	 */
	public function usePluginUri(array $meta, string $plugin_file, array $plugin_data = []): array
	{
		if ($this->getBasename() !== $plugin_file) {
			return $meta;
		}

		$uri = $this->getPluginData('PluginURI');
		$out = [];

		foreach ($meta as $key => $item) {
			if (!is_string($item) || !str_contains($item, 'open-plugin-details-modal')) {
				$out[$key] = $item;
				continue;
			}

			if ('' === $uri) {
				continue;
			}

			// The same link as WordPress's own, with its translations.
			$out[$key] = sprintf(
				'<a href="%s" aria-label="%s">%s</a>',
				esc_url($uri),
				/* translators: %s: Plugin name. */
				esc_attr(sprintf(__('Visit plugin site for %s'), $this->getPluginData('Name'))),
				esc_html(__('Visit plugin site'))
			);
		}

		return $out;
	}

	/**
	 * Gets the update information, from the cache where possible.
	 *
	 * "Check again" on the Dashboard → Updates screen skips the cache, so a
	 * newly pushed tag is found straight away.
	 *
	 * @return array{version: string, package: string}|null The update information,
	 *                                                      or null if GitHub could not be read.
	 */
	private function getUpdateInfo(): ?array
	{
		// Only read to skip the cache; core checks the capability itself.
		$force = is_admin() && !empty($_GET['force-check']);
		$info = $force ? false : get_site_transient(self::CACHE_KEY);

		if (false === $info) {
			$info = $this->fetchUpdateInfo();

			set_site_transient(
				self::CACHE_KEY,
				$info ?? 'error',
				null !== $info ? self::CACHE_TIME : self::ERROR_CACHE_TIME
			);
		}

		if (!is_array($info) || !is_string($info['version'] ?? null) || !is_string($info['package'] ?? null)) {
			return null;
		}

		return ['version' => $info['version'], 'package' => $info['package']];
	}

	/**
	 * Reads the repository's tags from the GitHub API and picks the highest version.
	 *
	 * Tags that are not plain version numbers (optionally with a leading "v")
	 * are ignored.
	 *
	 * @return array{version: string, package: string}|null The latest version and the URL
	 *                                                      of its source archive, or null.
	 */
	private function fetchUpdateInfo(): ?array
	{
		$response = wp_remote_get(
			$this->getApiBase() . '/tags?per_page=100',
			[
				'timeout' => 10,
				'headers' => [
					'Accept' => 'application/vnd.github+json',
					'X-GitHub-Api-Version' => '2022-11-28',
				],
			]
		);

		if (is_wp_error($response) || 200 !== wp_remote_retrieve_response_code($response)) {
			return null;
		}

		$tags = json_decode(wp_remote_retrieve_body($response), true);

		if (!is_array($tags)) {
			return null;
		}

		$latestTag = '';
		$latestVersion = '';

		foreach ($tags as $tag) {
			$name = is_array($tag) && is_string($tag['name'] ?? null) ? $tag['name'] : '';

			if (!preg_match('/^v?(\d+(?:\.\d+)*)$/', $name, $matches)) {
				continue;
			}

			if ('' === $latestVersion || version_compare($matches[1], $latestVersion, '>')) {
				$latestTag = $name;
				$latestVersion = $matches[1];
			}
		}

		if ('' === $latestVersion) {
			return null;
		}

		return [
			'version' => $latestVersion,
			'package' => $this->getApiBase() . '/zipball/refs/tags/' . rawurlencode($latestTag),
		];
	}

	/**
	 * Gets the GitHub token for this site, if one is configured.
	 *
	 * @return string The token, or an empty string.
	 */
	private function getToken(): string
	{
		$token = defined(self::TOKEN_CONSTANT) ? constant(self::TOKEN_CONSTANT) : '';

		return is_string($token) ? trim($token) : '';
	}

	/**
	 * Gets the base URL of the repository in the GitHub API.
	 *
	 * @return string The URL, e.g. "https://api.github.com/repos/SayHelloGmbH/shp-seo".
	 */
	private function getApiBase(): string
	{
		return 'https://api.github.com/repos/' . $this->getRepository();
	}

	/**
	 * Gets the repository from the plugin's "Update URI" header.
	 *
	 * @return string The repository as "owner/name", or an empty string if
	 *                the header is not a GitHub repository URL.
	 */
	private function getRepository(): string
	{
		$uri = $this->getPluginData('UpdateURI');

		if (!preg_match('#^https://github\.com/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?/?$#', $uri, $matches)) {
			return '';
		}

		return $matches[1] . '/' . $matches[2];
	}

	/**
	 * Gets the plugin's basename, e.g. "shp-seo/shp-seo.php".
	 *
	 * @return string The basename.
	 */
	private function getBasename(): string
	{
		return plugin_basename($this->file);
	}

	/**
	 * Gets the plugin's slug, i.e. the name of its folder.
	 *
	 * @return string The slug.
	 */
	private function getSlug(): string
	{
		return dirname($this->getBasename());
	}

	/**
	 * Reads a field from the plugin's header.
	 *
	 * @param string $field The header field, e.g. "Version".
	 * @return string The field's value, or an empty string.
	 */
	private function getPluginData(string $field): string
	{
		if (null === $this->pluginData) {
			if (!function_exists('get_plugin_data')) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$this->pluginData = array_map('strval', get_plugin_data($this->file, false, false));
		}

		return $this->pluginData[$field] ?? '';
	}
}
