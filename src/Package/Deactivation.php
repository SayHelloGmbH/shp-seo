<?php

namespace Shp\Seo\Package;

use Shp\Seo\Data;

/**
 * Asks whether the SEO data should be deleted before the plugin is
 * deactivated on the plugins screen: the "Deactivate" link opens a dialog
 * (assets/scripts/deactivation.js) with "Keep the SEO data", "Delete the SEO
 * data" and "Cancel".
 *
 * The data is only deleted with that choice: the deactivation link then
 * carries a nonce, which deactivate() checks. Bulk deactivation, WP-CLI and
 * deactivating without JavaScript keep the data. Uninstalling with WP-CLI
 * keeps it too (see uninstall.php).
 */
class Deactivation
{
	private const ARG = 'shp_seo_delete_data';
	private const NONCE = 'shp_seo_delete_data';

	private string $url;
	private string $path;
	private string $basename;

	public function __construct(string $file)
	{
		$this->url = plugin_dir_url($file);
		$this->path = plugin_dir_path($file);
		$this->basename = plugin_basename($file);
	}

	public function run(): void
	{
		add_filter("plugin_action_links_{$this->basename}", [$this, 'markDeactivateLink']);
		add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
		add_action('admin_footer-plugins.php', [$this, 'printDialog']);
	}

	/**
	 * Runs on deactivation (registered in the main file). Deletes the data
	 * if the dialog's "Delete" button was used.
	 *
	 * @return void
	 */
	public static function deactivate(): void
	{
		if (defined('WP_CLI') && WP_CLI) {
			return;
		}

		$nonce = isset($_GET[self::ARG]) ? sanitize_text_field(wp_unslash($_GET[self::ARG])) : '';

		if ($nonce === '' || ! current_user_can('activate_plugins') || ! wp_verify_nonce($nonce, self::NONCE)) {
			return;
		}

		Data::delete();
	}

	/**
	 * Marks the plugin's "Deactivate" link for the script, with the URL
	 * which also deletes the data
	 *
	 * @param array $actions
	 * @return array
	 */
	public function markDeactivateLink($actions)
	{
		if (empty($actions['deactivate']) || ! preg_match('/href="([^"]+)"/', $actions['deactivate'], $matches)) {
			return $actions;
		}

		$delete_url = add_query_arg(self::ARG, wp_create_nonce(self::NONCE), html_entity_decode($matches[1]));

		$actions['deactivate'] = str_replace(
			'<a ',
			sprintf('<a data-shp-seo-deactivate data-shp-seo-delete-url="%s" ', esc_url($delete_url)),
			$actions['deactivate']
		);

		return $actions;
	}

	/**
	 * @param string $hook_suffix
	 * @return void
	 */
	public function enqueueAssets(string $hook_suffix): void
	{
		if ($hook_suffix !== 'plugins.php' || ! current_user_can('activate_plugins')) {
			return;
		}

		wp_enqueue_script(
			'shp-seo-deactivation',
			"{$this->url}assets/scripts/deactivation.js",
			[],
			(string) filemtime("{$this->path}assets/scripts/deactivation.js"),
			['in_footer' => true, 'strategy' => 'defer']
		);
	}

	/**
	 * The dialog, hidden until the "Deactivate" link is clicked
	 *
	 * @return void
	 */
	public function printDialog(): void
	{
		if (! current_user_can('activate_plugins')) {
			return;
		}

		$count = Data::countPosts();

		?>
		<dialog id="shp-seo-deactivate-dialog" aria-labelledby="shp-seo-deactivate-title" style="max-width:32rem;padding:1.5rem 2rem;border:0;box-shadow:0 0.5rem 2rem rgba(0,0,0,0.3)">
			<h2 id="shp-seo-deactivate-title" style="margin-top:0"><?php esc_html_e('Deactivate Say Hello SEO', 'shp-seo'); ?></h2>
			<p><?php esc_html_e('Should the SEO data be kept or deleted? Kept data is used again when the plugin is activated again.', 'shp-seo'); ?></p>
			<p>
				<?php
				if ($count === 0) {
					esc_html_e('The SEO data is the settings. No page or post has an SEO title, description or social image yet.', 'shp-seo');
				} else {
					echo esc_html(sprintf(
						/* translators: %d: number of pages and posts */
						_n('The SEO data is the settings and the SEO title, description and social image of %d page or post.', 'The SEO data is the settings and the SEO title, description and social image of %d pages and posts.', $count, 'shp-seo'),
						$count
					));
				}
				?>
			</p>
			<form method="dialog" style="display:flex;flex-wrap:wrap;gap:0.5rem;margin-top:1.5rem">
				<button type="button" class="button button-primary" data-shp-seo-keep autofocus><?php esc_html_e('Keep the SEO data and deactivate', 'shp-seo'); ?></button>
				<button type="button" class="button" data-shp-seo-delete style="color:#b32d2e;border-color:#b32d2e"><?php esc_html_e('Delete the SEO data and deactivate', 'shp-seo'); ?></button>
				<button type="submit" class="button button-link" value="cancel"><?php esc_html_e('Cancel', 'shp-seo'); ?></button>
			</form>
		</dialog>
		<?php
	}
}
