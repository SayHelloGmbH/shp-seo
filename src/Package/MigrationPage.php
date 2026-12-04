<?php

namespace Shp\Seo\Package;

use Shp\Seo\Migration\Yoast;

/**
 * Tools > SEO migration: copies the SEO data of Yoast SEO into this plugin
 * (see Migration\Yoast). "Preview" shows what would be copied without
 * changing anything.
 */
class MigrationPage
{
	private const PAGE = 'shp-seo-migration';
	private const ACTION = 'shp_seo_migrate';

	/**
	 * The report of the request, shown on the page
	 */
	private ?array $report = null;
	private bool $dry_run = true;

	private string $basename;

	public function __construct(string $file)
	{
		$this->basename = plugin_basename($file);
	}

	public function run(): void
	{
		add_action('admin_menu', [$this, 'addPage']);

		// Priority 20: after the "Settings" link (Package\Settings)
		add_filter("plugin_action_links_{$this->basename}", [$this, 'addActionLink'], 20);
	}

	/**
	 * A "Tools" link to this page on the plugins screen, before the other
	 * links (but after "Settings")
	 *
	 * @param array $actions
	 * @return array
	 */
	public function addActionLink($actions)
	{
		if (! current_user_can('manage_options')) {
			return $actions;
		}

		$link = sprintf(
			'<a href="%s">%s</a>',
			esc_url(admin_url('tools.php?page=' . self::PAGE)),
			esc_html_x('Tools', 'Link on the plugins screen', 'shp-seo')
		);

		$actions = (array) $actions;
		$settings = array_intersect_key($actions, ['shp_seo_settings' => true]);

		return $settings + ['shp_seo_tools' => $link] + $actions;
	}

	/**
	 * @return void
	 */
	public function addPage(): void
	{
		$hook = add_management_page(
			__('SEO migration', 'shp-seo'),
			__('SEO migration', 'shp-seo'),
			'manage_options',
			self::PAGE,
			[$this, 'renderPage']
		);

		if ($hook) {
			add_action("load-{$hook}", [$this, 'handleForm']);
		}
	}

	/**
	 * Runs the migration when the form is sent
	 *
	 * @return void
	 */
	public function handleForm(): void
	{
		if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['shp_seo_migration'])) {
			return;
		}

		check_admin_referer(self::ACTION);

		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Sorry, you are not allowed to do this.', 'shp-seo'), 403);
		}

		$this->dry_run = $_POST['shp_seo_migration'] !== 'migrate';
		$overwrite = ! empty($_POST['overwrite']);

		$this->report = (new Yoast($this->dry_run, $overwrite))->migrate();
	}

	/**
	 * @return void
	 */
	public function renderPage(): void
	{
		?>
		<div class="wrap">
			<h1><?php echo esc_html(get_admin_page_title()); ?></h1>

			<p><?php esc_html_e('Copies the SEO title, meta description and social image of each page and post from Yoast SEO, and the description of the website, the default social image and the logo from its settings. Yoast’s variables, such as %%title%% or %%sitename%%, are replaced with their values.', 'shp-seo'); ?></p>
			<p><?php esc_html_e('Yoast’s data isn’t changed or deleted, so the migration can be repeated. Yoast SEO can still be active while it runs. Deactivate it afterwards.', 'shp-seo'); ?></p>

			<?php if (! Yoast::hasData()) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e('There is no data from Yoast SEO in the database.', 'shp-seo'); ?></p></div>
			<?php else : ?>
				<form method="post">
					<?php wp_nonce_field(self::ACTION); ?>
					<p>
						<label>
							<input type="checkbox" name="overwrite" value="1" <?php checked(! empty($_POST['overwrite'])); ?>>
							<?php esc_html_e('Replace values which are already set in this plugin', 'shp-seo'); ?>
						</label>
					</p>
					<p>
						<button type="submit" class="button" name="shp_seo_migration" value="preview"><?php esc_html_e('Preview', 'shp-seo'); ?></button>
						<button type="submit" class="button button-primary" name="shp_seo_migration" value="migrate"><?php esc_html_e('Migrate', 'shp-seo'); ?></button>
					</p>
				</form>
			<?php endif; ?>

			<?php
			if ($this->report !== null) {
				$this->renderReport($this->report);
			}
			?>
		</div>
		<?php
	}

	/**
	 * The result: a summary, notes and a list of the fields, grouped by post
	 *
	 * @param array $report
	 * @return void
	 */
	private function renderReport(array $report): void
	{
		$statuses = Yoast::statusLabels($this->dry_run);
		$fields = Yoast::fieldLabels();

		echo '<hr>';
		printf('<h2>%s</h2>', esc_html($this->dry_run ? __('Preview', 'shp-seo') : __('Result', 'shp-seo')));

		if (empty($report['rows'])) {
			printf('<p>%s</p>', esc_html__('Nothing found to copy.', 'shp-seo'));
		} else {
			echo '<ul>';
			foreach ($report['summary'] as $status => $count) {
				printf('<li><strong>%s:</strong> %d</li>', esc_html($statuses[$status] ?? $status), (int) $count);
			}
			echo '</ul>';
		}

		if (! empty($report['notes'])) {
			printf('<h3>%s</h3><ul class="ul-disc">', esc_html__('Not copied', 'shp-seo'));
			foreach ($report['notes'] as $note) {
				printf('<li>%s</li>', esc_html($note));
			}
			echo '</ul>';
		}

		$groups = [];

		foreach ($report['rows'] as $row) {
			$groups[$row['id']][] = $row;
		}

		foreach ($groups as $id => $rows) {
			$name = esc_html($rows[0]['object']);
			$link = $id ? get_edit_post_link($id) : admin_url('options-general.php?page=shp-seo');

			printf('<h3><a href="%s">%s</a></h3><ul class="ul-disc">', esc_url((string) $link), $name);

			foreach ($rows as $row) {
				$is_copied = $row['status'] === Yoast::STATUS_MIGRATED;

				printf(
					'<li><strong>%1$s</strong>: %2$s <span class="%3$s">(%4$s)</span></li>',
					esc_html($fields[$row['field']] ?? $row['field']),
					esc_html($row['value']),
					$is_copied ? '' : 'description',
					esc_html($statuses[$row['status']] ?? $row['status'])
				);
			}

			echo '</ul>';
		}
	}
}
