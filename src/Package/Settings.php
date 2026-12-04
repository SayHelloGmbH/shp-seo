<?php

namespace Shp\Seo\Package;

use Shp\Seo\Plugin;

/**
 * The settings page (Settings > SEO): the description of the website, the
 * default social image, the logo for the structured data and whether the
 * tagline is added to the title of the front page.
 */
class Settings
{
	private const PAGE = 'shp-seo';

	private string $url;
	private string $path;

	public function __construct(string $file)
	{
		$this->url = plugin_dir_url($file);
		$this->path = plugin_dir_path($file);
	}

	public function run(): void
	{
		add_action('admin_init', [$this, 'registerSettings']);
		add_action('admin_menu', [$this, 'addPage']);
		add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
	}

	/**
	 * @return array
	 */
	public static function defaults(): array
	{
		return [
			'description' => '',
			'image' => 0,
			'logo' => 0,
			'tagline_in_title' => false,
		];
	}

	/**
	 * @return void
	 */
	public function registerSettings(): void
	{
		register_setting(self::PAGE, Plugin::OPTION, [
			'type' => 'object',
			'sanitize_callback' => [$this, 'sanitize'],
			'default' => self::defaults(),
		]);

		add_settings_section('general', '', '__return_false', self::PAGE);

		add_settings_field('description', __('Description of the website', 'shp-seo'), [$this, 'renderDescription'], self::PAGE, 'general', ['label_for' => 'shp-seo-description']);
		add_settings_field('image', __('Default social image', 'shp-seo'), [$this, 'renderImage'], self::PAGE, 'general', [
			'key' => 'image',
			'help' => __('Shown when a link to the website is shared, if the page has no social image and no featured image. Best at least 1200 × 630 pixels.', 'shp-seo'),
		]);
		add_settings_field('logo', __('Logo', 'shp-seo'), [$this, 'renderImage'], self::PAGE, 'general', [
			'key' => 'logo',
			'help' => __('The logo of the organisation in the structured data for search engines. A square image, at least 112 × 112 pixels. If empty, the site icon is used.', 'shp-seo'),
		]);
		add_settings_field('tagline_in_title', __('Title of the front page', 'shp-seo'), [$this, 'renderTagline'], self::PAGE, 'general');
	}

	/**
	 * @param mixed $input
	 * @return array
	 */
	public function sanitize($input): array
	{
		$input = (array) $input;

		return [
			'description' => Meta::sanitizeDescription($input['description'] ?? ''),
			'image' => absint($input['image'] ?? 0),
			'logo' => absint($input['logo'] ?? 0),
			'tagline_in_title' => ! empty($input['tagline_in_title']),
		];
	}

	/**
	 * @return void
	 */
	public function addPage(): void
	{
		add_options_page(
			__('SEO', 'shp-seo'),
			__('SEO', 'shp-seo'),
			'manage_options',
			self::PAGE,
			[$this, 'renderPage']
		);
	}

	/**
	 * The media library and the image picker, only on the settings page
	 *
	 * @param string $hook_suffix
	 * @return void
	 */
	public function enqueueAssets(string $hook_suffix): void
	{
		if ($hook_suffix !== 'settings_page_' . self::PAGE) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_script(
			'shp-seo-settings',
			"{$this->url}assets/scripts/settings.js",
			['jquery', 'media-editor', 'wp-i18n'],
			(string) filemtime("{$this->path}assets/scripts/settings.js"),
			['in_footer' => true]
		);

		wp_set_script_translations('shp-seo-settings', 'shp-seo', "{$this->path}languages");
	}

	/**
	 * @return void
	 */
	public function renderPage(): void
	{
		?>
		<div class="wrap">
			<h1><?php echo esc_html(get_admin_page_title()); ?></h1>
			<p><?php esc_html_e('The SEO title, description and social image of each page are set in the “SEO” panel of the page’s settings in the editor.', 'shp-seo'); ?></p>
			<form action="options.php" method="post">
				<?php
				settings_fields(self::PAGE);
				do_settings_sections(self::PAGE);
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * @return void
	 */
	public function renderDescription(): void
	{
		printf(
			'<textarea id="shp-seo-description" name="%1$s[description]" rows="3" class="large-text">%2$s</textarea><p class="description">%3$s</p>',
			esc_attr(Plugin::OPTION),
			esc_textarea((string) Plugin::setting('description')),
			esc_html__('The meta description of the front page, unless the front page has its own. Best between 120 and 160 characters.', 'shp-seo')
		);
	}

	/**
	 * An image chosen from the media library: a hidden field with the
	 * attachment ID, a preview and buttons (see assets/scripts/settings.js)
	 *
	 * @param array $args key: the setting, help: the description
	 * @return void
	 */
	public function renderImage(array $args): void
	{
		$key = $args['key'];
		$image_id = (int) Plugin::setting($key);
		$preview = $image_id ? wp_get_attachment_image($image_id, 'medium', false, ['style' => 'max-width:300px;height:auto;display:block;margin-bottom:.5em']) : '';

		?>
		<div class="shp-seo-image" data-shp-seo-image>
			<input type="hidden" name="<?php echo esc_attr(Plugin::OPTION . "[{$key}]"); ?>" value="<?php echo esc_attr((string) $image_id); ?>" data-shp-seo-image-input>
			<div data-shp-seo-image-preview><?php echo $preview; // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
			<button type="button" class="button" data-shp-seo-image-select><?php esc_html_e('Choose image', 'shp-seo'); ?></button>
			<button type="button" class="button-link button-link-delete" data-shp-seo-image-remove <?php echo $image_id ? '' : 'hidden'; ?>><?php esc_html_e('Remove image', 'shp-seo'); ?></button>
			<p class="description"><?php echo esc_html($args['help']); ?></p>
		</div>
		<?php
	}

	/**
	 * @return void
	 */
	public function renderTagline(): void
	{
		printf(
			'<label><input type="checkbox" name="%1$s[tagline_in_title]" value="1" %2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr(Plugin::OPTION),
			checked((bool) Plugin::setting('tagline_in_title'), true, false),
			esc_html__('Add the tagline to the title of the front page', 'shp-seo'),
			esc_html__('WordPress adds the tagline (Settings > General) to the title of the front page. This plugin leaves it out unless this is checked. An SEO title of the front page replaces the whole title.', 'shp-seo')
		);
	}
}
