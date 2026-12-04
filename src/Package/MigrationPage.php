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

			<h2><?php esc_html_e('Migration from Yoast SEO', 'shp-seo'); ?></h2>

			<p><?php esc_html_e('Copies the SEO title, meta description, social image and noindex setting of each page and post from Yoast SEO, and the description of the website, the default social image and the logo from its settings. Yoast’s variables, such as %%title%% or %%sitename%%, are replaced with their values.', 'shp-seo'); ?></p>
			<p><?php esc_html_e('Yoast’s data isn’t changed or deleted, so the migration can be repeated. Yoast SEO can still be active while it runs. Deactivate it afterwards.', 'shp-seo'); ?></p>

			<?php if (! defined('WPSEO_VERSION')) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e('Yoast SEO is not active. Its data is read directly from the database, so the migration also works without it.', 'shp-seo'); ?></p></div>
			<?php endif; ?>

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
	 * The result: a summary, notes, a table of the pages and posts (one
	 * column each for title, description, image and noindex) and one of the settings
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

		if (empty($report['rows'])) {
			return;
		}

		$posts = [];
		$settings = [];

		foreach ($report['rows'] as $row) {
			if ($row['id']) {
				$posts[$row['id']]['object'] = $row['object'];
				$posts[$row['id']][$row['field']] = $row;
			} else {
				$settings[] = $row;
			}
		}

		echo '<style>.shp-seo-report .column-object{width:20%}.shp-seo-report .column-image{width:20%}.shp-seo-report .column-exclude{width:12%}.shp-seo-report__status{display:block;margin-top:.25em}.shp-seo-report__status--copied{color:#008a20}.shp-seo-report__status--skipped{color:#d63638}</style>';

		if ($posts) {
			$columns = [
				'object' => _x('Page or post', 'Column of the migration report', 'shp-seo'),
				'title' => $fields['title'],
				'description' => $fields['description'],
				'image' => $fields['image'],
				'exclude' => $fields['exclude'],
			];

			$this->openTable($columns);

			foreach ($posts as $id => $post) {
				printf(
					'<tr><td class="column-object"><strong><a href="%s">%s</a></strong></td>',
					esc_url((string) get_edit_post_link($id)),
					esc_html($post['object'])
				);

				foreach (['title', 'description', 'image', 'exclude'] as $field) {
					printf('<td class="column-%s">', esc_attr($field));
					$this->renderValue($post[$field] ?? null, $statuses);
					echo '</td>';
				}

				echo '</tr>';
			}

			$this->closeTable($columns);
		}

		if ($settings) {
			printf('<h3>%s</h3>', esc_html__('Settings', 'shp-seo'));

			$columns = [
				'object' => _x('Setting', 'Column of the migration report', 'shp-seo'),
				'value' => _x('Value', 'Column of the migration report', 'shp-seo'),
			];

			$this->openTable($columns);

			foreach ($settings as $row) {
				printf(
					'<tr><td class="column-object"><strong><a href="%s">%s</a></strong></td><td class="column-value">',
					esc_url(admin_url('options-general.php?page=shp-seo')),
					esc_html($fields[$row['field']] ?? $row['field'])
				);
				$this->renderValue($row, $statuses);
				echo '</td></tr>';
			}

			$this->closeTable($columns);
		}
	}

	/**
	 * The start of a report table, with its column headings
	 *
	 * @param array $columns
	 * @return void
	 */
	private function openTable(array $columns): void
	{
		printf(
			'<table class="widefat fixed striped shp-seo-report"><thead>%s</thead><tbody>',
			$this->headerRow($columns) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in headerRow()
		);
	}

	/**
	 * @param array $columns
	 * @return void
	 */
	private function closeTable(array $columns): void
	{
		printf(
			'</tbody><tfoot>%s</tfoot></table>',
			$this->headerRow($columns) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in headerRow()
		);
	}

	/**
	 * @param array $columns
	 * @return string
	 */
	private function headerRow(array $columns): string
	{
		$cells = '';

		foreach ($columns as $key => $label) {
			$cells .= sprintf('<th scope="col" class="manage-column column-%s">%s</th>', esc_attr($key), esc_html($label));
		}

		return "<tr>{$cells}</tr>";
	}

	/**
	 * A value and what happens to it, or a dash if Yoast has none
	 *
	 * @param array|null $row
	 * @param array $statuses
	 * @return void
	 */
	private function renderValue(?array $row, array $statuses): void
	{
		if ($row === null) {
			echo '<span aria-hidden="true">—</span>';
			return;
		}

		printf(
			'%s<span class="shp-seo-report__status shp-seo-report__status--%s">%s</span>',
			esc_html($row['value']),
			$row['status'] === Yoast::STATUS_MIGRATED ? 'copied' : 'skipped',
			esc_html($statuses[$row['status']] ?? $row['status'])
		);
	}
}
