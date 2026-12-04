<?php

namespace Shp\Seo\Package;

use Shp\Seo\Plugin;
use WP_Post;

/**
 * "Exclude from search": a setting per page or post, in the SEO panel of the
 * Block Editor and as a row action in the admin lists. An excluded page is
 * - set to noindex for search engines (robots meta tag and X-Robots-Tag header),
 * - left out of the WordPress XML sitemap,
 * - left out of the Relevanssi index (updated as soon as the setting changes).
 *
 * A site search which doesn't use Relevanssi can leave excluded posts out with
 * metaQueryClause(). The action shp_seo_exclusion_changed fires when the
 * setting of a post changes, e.g. to clear a cache of the search.
 *
 * The setting replaces the theme setting _sht_exclude_from_search of Say Hello
 * themes, which is copied once (see migrateLegacyMeta()).
 */
class ExcludeFromSearch
{
	/**
	 * admin-post.php action and nonce action of the row action
	 */
	private const ACTION = 'shp_seo_toggle_exclusion';

	/**
	 * Query arguments for the admin notice after the row action
	 */
	private const NOTICE = 'shp_seo_exclusion';
	private const NOTICE_POST = 'shp_seo_exclusion_post';

	/**
	 * Option which records that the theme setting has been copied
	 */
	private const LEGACY_OPTION = 'shp_seo_legacy_exclusion_migrated';

	public function run(): void
	{
		add_action('init', [$this, 'registerMeta'], 20);
		add_action('init', [$this, 'migrateLegacyMeta'], 30);

		// Search engines
		add_filter('wp_robots', [$this, 'noindex'], 100);
		add_action('template_redirect', [$this, 'sendNoindexHeader']);
		add_filter('wp_sitemaps_posts_query_args', [$this, 'excludeFromSitemap']);

		// Relevanssi
		add_filter('relevanssi_do_not_index', [$this, 'excludeFromRelevanssi'], 10, 2);
		add_action('added_post_meta', [$this, 'settingChanged'], 10, 3);
		add_action('updated_post_meta', [$this, 'settingChanged'], 10, 3);
		add_action('deleted_post_meta', [$this, 'settingChanged'], 10, 3);

		// Admin lists
		add_filter('page_row_actions', [$this, 'addRowAction'], 10, 2);
		add_filter('post_row_actions', [$this, 'addRowAction'], 10, 2);
		add_filter('display_post_states', [$this, 'addPostState'], 10, 2);
		add_action('admin_post_' . self::ACTION, [$this, 'handleRowAction']);
		add_action('admin_notices', [$this, 'showNotice']);
		add_filter('removable_query_args', [$this, 'removableQueryArgs']);
	}

	/**
	 * Is the post excluded from search?
	 *
	 * @param int|WP_Post|null $post
	 * @return bool
	 */
	public static function isExcluded($post = null): bool
	{
		$post = get_post($post);

		return $post instanceof WP_Post
			&& in_array($post->post_type, Plugin::postTypes(), true)
			&& (bool) get_post_meta($post->ID, Plugin::META_EXCLUDE, true);
	}

	/**
	 * A meta_query clause which leaves out excluded posts
	 *
	 * @return array
	 */
	public static function metaQueryClause(): array
	{
		return [
			'relation' => 'OR',
			['key' => Plugin::META_EXCLUDE, 'compare' => 'NOT EXISTS'],
			['key' => Plugin::META_EXCLUDE, 'value' => '1', 'compare' => '!='],
		];
	}

	/**
	 * The meta is available in the REST API, so that the Block Editor can save it
	 *
	 * @return void
	 */
	public function registerMeta(): void
	{
		foreach (Plugin::postTypes() as $post_type) {
			register_post_meta($post_type, Plugin::META_EXCLUDE, [
				'type' => 'boolean',
				'single' => true,
				'default' => false,
				'show_in_rest' => true,
				'auth_callback' => fn ($allowed, $meta_key, $post_id) => current_user_can('edit_post', $post_id),
			]);
		}
	}

	/**
	 * Copies the setting of Say Hello themes (_sht_exclude_from_search) once.
	 * The theme's values are kept.
	 *
	 * @return void
	 */
	public function migrateLegacyMeta(): void
	{
		global $wpdb;

		if (get_option(self::LEGACY_OPTION)) {
			return;
		}

		$legacy_key = (string) apply_filters('shp_seo_legacy_exclude_meta_key', '_sht_exclude_from_search');

		$post_ids = $wpdb->get_col($wpdb->prepare(
			"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = '1'",
			$legacy_key
		));

		foreach ($post_ids as $post_id) {
			update_post_meta((int) $post_id, Plugin::META_EXCLUDE, true);
		}

		update_option(self::LEGACY_OPTION, gmdate('c'), false);
	}

	/**
	 * @param array $robots
	 * @return array
	 */
	public function noindex(array $robots): array
	{
		if (is_singular() && self::isExcluded(get_queried_object())) {
			$robots['noindex'] = true;
			$robots['follow'] = true;
			unset($robots['index'], $robots['max-image-preview']);
		}

		return $robots;
	}

	/**
	 * The same as an HTTP header, which search engines also respect
	 *
	 * @return void
	 */
	public function sendNoindexHeader(): void
	{
		if (! headers_sent() && is_singular() && self::isExcluded(get_queried_object())) {
			header('X-Robots-Tag: noindex, follow');
		}
	}

	/**
	 * Keeps excluded posts out of the WordPress XML sitemap
	 *
	 * @param array $args
	 * @return array
	 */
	public function excludeFromSitemap(array $args): array
	{
		$args['meta_query'][] = self::metaQueryClause();

		return $args;
	}

	/**
	 * Relevanssi checks this whenever it indexes a post: on saving, when the
	 * index is rebuilt, and in settingChanged() below.
	 *
	 * @param bool|string $do_not_index A reason not to index the post, or false.
	 * @param int $post_id
	 * @return bool|string
	 */
	public function excludeFromRelevanssi($do_not_index, $post_id)
	{
		if ($do_not_index || ! self::isExcluded((int) $post_id)) {
			return $do_not_index;
		}

		return 'Excluded from search';
	}

	/**
	 * Updates the Relevanssi index of the post as soon as the setting changes.
	 * Saving in the Block Editor writes the meta after the post (after
	 * Relevanssi has indexed it), and the row action doesn't save the post at all.
	 *
	 * @param int|array $meta_id
	 * @param int $post_id
	 * @param string $meta_key
	 * @return void
	 */
	public function settingChanged($meta_id, $post_id, $meta_key): void
	{
		if ($meta_key !== Plugin::META_EXCLUDE) {
			return;
		}

		if (function_exists('relevanssi_insert_edit')) {
			relevanssi_insert_edit((int) $post_id);
		}

		do_action('shp_seo_exclusion_changed', (int) $post_id, self::isExcluded((int) $post_id));
	}

	/**
	 * "Exclude from search" or "Include in search" below the title in the admin lists
	 *
	 * @param array $actions
	 * @param WP_Post $post
	 * @return array
	 */
	public function addRowAction($actions, $post)
	{
		if (! $post instanceof WP_Post || $post->post_status === 'trash' || ! in_array($post->post_type, Plugin::postTypes(), true) || ! current_user_can('edit_post', $post->ID)) {
			return $actions;
		}

		$url = wp_nonce_url(
			add_query_arg(['action' => self::ACTION, 'post' => $post->ID], admin_url('admin-post.php')),
			self::ACTION . '_' . $post->ID
		);

		$label = self::isExcluded($post)
			? _x('Include in search', 'Row action in the admin list', 'shp-seo')
			: _x('Exclude from search', 'Row action in the admin list', 'shp-seo');

		$actions[self::ACTION] = sprintf('<a href="%s">%s</a>', esc_url($url), esc_html($label));

		return $actions;
	}

	/**
	 * Shows "Excluded from search" after the title in the admin lists
	 *
	 * @param array $states
	 * @param WP_Post $post
	 * @return array
	 */
	public function addPostState($states, $post)
	{
		if (self::isExcluded($post)) {
			$states[Plugin::META_EXCLUDE] = _x('Excluded from search', 'Post state in the admin list', 'shp-seo');
		}

		return $states;
	}

	/**
	 * Toggles the setting from the row action and returns to the list
	 *
	 * @return void
	 */
	public function handleRowAction(): void
	{
		$post_id = absint($_GET['post'] ?? 0);

		check_admin_referer(self::ACTION . '_' . $post_id);

		$post = get_post($post_id);

		if (! $post || ! in_array($post->post_type, Plugin::postTypes(), true) || ! current_user_can('edit_post', $post_id)) {
			wp_die(esc_html_x('You are not allowed to change this.', 'Error message of the row action', 'shp-seo'), 403);
		}

		$exclude = ! self::isExcluded($post);

		if ($exclude) {
			update_post_meta($post_id, Plugin::META_EXCLUDE, true);
		} else {
			delete_post_meta($post_id, Plugin::META_EXCLUDE);
		}

		$back = wp_get_referer() ?: admin_url('edit.php?post_type=' . $post->post_type);

		wp_safe_redirect(add_query_arg(
			[self::NOTICE => $exclude ? 'excluded' : 'included', self::NOTICE_POST => $post_id],
			remove_query_arg([self::NOTICE, self::NOTICE_POST], $back)
		));
		exit;
	}

	/**
	 * Confirms the row action
	 *
	 * @return void
	 */
	public function showNotice(): void
	{
		$notice = sanitize_key($_GET[self::NOTICE] ?? ''); // phpcs:ignore WordPress.Security.NonceVerification
		$post_id = absint($_GET[self::NOTICE_POST] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification

		if (! in_array($notice, ['excluded', 'included'], true) || ! $post_id || ! current_user_can('edit_post', $post_id)) {
			return;
		}

		if ($notice === 'excluded') {
			/* translators: %s: title of the page */
			$message = _x('«%s» is now excluded from search, set to noindex for search engines and left out of the sitemap.', 'Admin notice after the row action', 'shp-seo');
		} else {
			/* translators: %s: title of the page */
			$message = _x('«%s» is now included in search again.', 'Admin notice after the row action', 'shp-seo');
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(sprintf($message, wp_strip_all_tags(get_the_title($post_id))))
		);
	}

	/**
	 * Removes the notice arguments from the URL after the page has loaded
	 *
	 * @param array $args
	 * @return array
	 */
	public function removableQueryArgs($args)
	{
		$args[] = self::NOTICE;
		$args[] = self::NOTICE_POST;

		return $args;
	}
}
