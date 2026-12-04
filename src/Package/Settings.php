<?php

namespace Shp\Seo\Package;

use Shp\Seo\Plugin;

/**
 * The settings page (Settings > SEO): the description of the website, the
 * default social image, the logo for the structured data, whether the
 * tagline is added to the title of the front page, and the publisher and
 * author of the pages.
 */
class Settings
{
	private const PAGE = 'shp-seo';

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
		add_action('admin_init', [$this, 'registerSettings']);
		add_action('admin_menu', [$this, 'addPage']);
		add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
		add_filter("plugin_action_links_{$this->basename}", [$this, 'addActionLink']);
	}

	/**
	 * A "Settings" link on the plugins screen, before the other links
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
			esc_url(admin_url('options-general.php?page=' . self::PAGE)),
			esc_html_x('Settings', 'Link on the plugins screen', 'shp-seo')
		);

		return ['shp_seo_settings' => $link] + (array) $actions;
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
			'admin_columns' => true,
			'publisher' => 'website',
			'publisher_name' => '',
			'publisher_url' => '',
			'publisher_facebook' => '',
			'author' => 'publisher',
			'author_name' => '',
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
		add_settings_field('admin_columns', __('Admin lists', 'shp-seo'), [$this, 'renderAdminColumns'], self::PAGE, 'general');

		add_settings_section('publisher', __('Publisher and author', 'shp-seo'), [$this, 'renderPublisherIntro'], self::PAGE);

		add_settings_field('publisher', __('Publisher', 'shp-seo'), [$this, 'renderChoice'], self::PAGE, 'publisher', [
			'key' => 'publisher',
			'choices' => [
				'website' => sprintf(
					/* translators: 1: name of the website, 2: its URL */
					__('This website (%1$s, %2$s)', 'shp-seo'),
					html_entity_decode(get_bloginfo('name'), ENT_QUOTES),
					home_url('/')
				),
				'organization' => __('Another organisation', 'shp-seo'),
				'person' => __('A person', 'shp-seo'),
			],
		]);
		add_settings_field('publisher_name', __('Name of the publisher', 'shp-seo'), [$this, 'renderText'], self::PAGE, 'publisher', [
			'key' => 'publisher_name',
			'label_for' => 'shp-seo-publisher_name',
			'class' => 'shp-seo-if-publisher',
			'placeholder' => html_entity_decode(get_bloginfo('name'), ENT_QUOTES),
		]);
		add_settings_field('publisher_url', __('Website of the publisher', 'shp-seo'), [$this, 'renderText'], self::PAGE, 'publisher', [
			'key' => 'publisher_url',
			'type' => 'url',
			'label_for' => 'shp-seo-publisher_url',
			'class' => 'shp-seo-if-publisher',
			'placeholder' => home_url('/'),
		]);
		add_settings_field('publisher_facebook', __('Facebook page', 'shp-seo'), [$this, 'renderText'], self::PAGE, 'publisher', [
			'key' => 'publisher_facebook',
			'type' => 'url',
			'label_for' => 'shp-seo-publisher_facebook',
			'placeholder' => 'https://www.facebook.com/…',
			'help' => __('Optional. Facebook shows the publisher of posts (article:publisher) with a link to this page. If empty, the website of the publisher is used.', 'shp-seo'),
		]);
		add_settings_field('author', __('Author', 'shp-seo'), [$this, 'renderChoice'], self::PAGE, 'publisher', [
			'key' => 'author',
			'choices' => [
				'publisher' => __('The publisher', 'shp-seo'),
				'post_author' => __('The WordPress user who wrote the page or post', 'shp-seo'),
				'custom' => __('A fixed name', 'shp-seo'),
			],
			'help' => __('For the WordPress user, the “Display name publicly as” of their profile is used, with their website or their author archive. Check that it isn’t their login name.', 'shp-seo'),
		]);
		add_settings_field('author_name', __('Name of the author', 'shp-seo'), [$this, 'renderText'], self::PAGE, 'publisher', [
			'key' => 'author_name',
			'label_for' => 'shp-seo-author_name',
			'class' => 'shp-seo-if-author',
		]);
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
			'admin_columns' => ! empty($input['admin_columns']),
			'publisher' => in_array($input['publisher'] ?? '', ['website', 'organization', 'person'], true) ? $input['publisher'] : 'website',
			'publisher_name' => sanitize_text_field($input['publisher_name'] ?? ''),
			'publisher_url' => esc_url_raw(trim($input['publisher_url'] ?? '')),
			'publisher_facebook' => esc_url_raw(trim($input['publisher_facebook'] ?? '')),
			'author' => in_array($input['author'] ?? '', ['publisher', 'post_author', 'custom'], true) ? $input['author'] : 'publisher',
			'author_name' => sanitize_text_field($input['author_name'] ?? ''),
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
			esc_html__('WordPress adds the tagline (Settings > General) to the title of the front page. This plugin leaves it out unless this is checked.', 'shp-seo')
		);
	}

	/**
	 * @return void
	 */
	public function renderAdminColumns(): void
	{
		printf(
			'<label><input type="checkbox" name="%1$s[admin_columns]" value="1" %2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr(Plugin::OPTION),
			checked((bool) Plugin::setting('admin_columns'), true, false),
			esc_html__('Show SEO columns in WordPress Admin', 'shp-seo'),
			esc_html__('Adds a column with the SEO title and description to the lists of pages, posts and other post types with SEO fields.', 'shp-seo')
		);
	}

	/**
	 * @return void
	 */
	public function renderPublisherIntro(): void
	{
		printf(
			'<p>%s</p>',
			esc_html__('Shown to search engines and social networks in the author and publisher tags and in the structured data of each page. By default, the website itself is the publisher and the author.', 'shp-seo')
		);
	}

	/**
	 * Radio buttons
	 *
	 * @param array $args key: the setting, choices: value => label, help: the description
	 * @return void
	 */
	public function renderChoice(array $args): void
	{
		$key = $args['key'];
		$current = (string) Plugin::setting($key);

		echo '<fieldset>';

		foreach ($args['choices'] as $value => $label) {
			printf(
				'<label><input type="radio" name="%1$s[%2$s]" value="%3$s" %4$s> %5$s</label><br>',
				esc_attr(Plugin::OPTION),
				esc_attr($key),
				esc_attr($value),
				checked($current, $value, false),
				esc_html($label)
			);
		}

		echo '</fieldset>';

		if (! empty($args['help'])) {
			printf('<p class="description">%s</p>', esc_html($args['help']));
		}
	}

	/**
	 * A text or URL field
	 *
	 * @param array $args key, type, placeholder, help
	 * @return void
	 */
	public function renderText(array $args): void
	{
		$key = $args['key'];

		printf(
			'<input type="%1$s" id="shp-seo-%2$s" name="%3$s[%2$s]" value="%4$s" placeholder="%5$s" class="regular-text">',
			esc_attr($args['type'] ?? 'text'),
			esc_attr($key),
			esc_attr(Plugin::OPTION),
			esc_attr((string) Plugin::setting($key)),
			esc_attr($args['placeholder'] ?? '')
		);

		if (! empty($args['help'])) {
			printf('<p class="description">%s</p>', esc_html($args['help']));
		}
	}
}
