<?php

namespace Shp\Seo\Package;

use Shp\Seo\Migration\Yoast;
use WP_CLI;

/**
 * WP-CLI commands of the plugin
 */
class Cli
{
	public function run(): void
	{
		if (! defined('WP_CLI') || ! WP_CLI) {
			return;
		}

		WP_CLI::add_command('shp-seo migrate-yoast', [$this, 'migrateYoast']);
	}

	/**
	 * Copies the SEO data of Yoast SEO into this plugin.
	 *
	 * Copies the SEO title, meta description, social image and noindex
	 * setting of each post, and the description of the website, the default social image and the
	 * logo from Yoast's settings. Yoast's variables (%%title%%, %%sep%% and so
	 * on) are replaced with their values. Yoast's data isn't changed.
	 *
	 * ## OPTIONS
	 *
	 * [--dry-run]
	 * : Only show what would be copied.
	 *
	 * [--overwrite]
	 * : Replace values which are already set in this plugin.
	 *
	 * [--format=<format>]
	 * : Format of the list.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp shp-seo migrate-yoast --dry-run
	 *     wp shp-seo migrate-yoast
	 *
	 * @param array $args
	 * @param array $assoc_args
	 * @return void
	 */
	public function migrateYoast(array $args, array $assoc_args): void
	{
		$dry_run = (bool) WP_CLI\Utils\get_flag_value($assoc_args, 'dry-run', false);
		$overwrite = (bool) WP_CLI\Utils\get_flag_value($assoc_args, 'overwrite', false);
		$format = (string) WP_CLI\Utils\get_flag_value($assoc_args, 'format', 'table');

		if (! Yoast::hasData()) {
			WP_CLI::warning('There is no data from Yoast SEO in the database.');
			return;
		}

		$report = (new Yoast($dry_run, $overwrite))->migrate();

		if (empty($report['rows'])) {
			WP_CLI::success('Nothing found to copy.');
			return;
		}

		$statuses = Yoast::statusLabels($dry_run);
		$fields = Yoast::fieldLabels();

		$rows = array_map(fn (array $row): array => [
			'id' => $row['id'],
			'object' => $row['object'],
			'field' => $fields[$row['field']] ?? $row['field'],
			'value' => $row['value'],
			'status' => $statuses[$row['status']] ?? $row['status'],
		], $report['rows']);

		WP_CLI\Utils\format_items($format, $rows, ['id', 'object', 'field', 'value', 'status']);

		foreach ($report['notes'] as $note) {
			WP_CLI::warning($note);
		}

		$copied = $report['summary'][Yoast::STATUS_MIGRATED] ?? 0;
		$skipped = count($report['rows']) - $copied;

		if ($dry_run) {
			WP_CLI::success(sprintf('Dry run: %d values would be copied, %d skipped.', $copied, $skipped));
		} else {
			WP_CLI::success(sprintf('%d values copied, %d skipped.', $copied, $skipped));
		}
	}
}
