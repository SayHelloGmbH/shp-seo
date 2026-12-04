/**
 * Image fields on the settings page (Settings > SEO): choose an image from
 * the media library, or remove it. The attachment ID is kept in a hidden field.
 */
(function ($, wp) {
	const { __ } = wp.i18n;

	$('[data-shp-seo-image]').each(function () {
		const $field = $(this);
		const $input = $field.find('[data-shp-seo-image-input]');
		const $preview = $field.find('[data-shp-seo-image-preview]');
		const $remove = $field.find('[data-shp-seo-image-remove]');
		let frame = null;

		$field.find('[data-shp-seo-image-select]').on('click', function () {
			if (!frame) {
				frame = wp.media({
					title: __('Choose image', 'shp-seo'),
					button: { text: __('Use this image', 'shp-seo') },
					library: { type: 'image' },
					multiple: false,
				});

				frame.on('select', function () {
					const image = frame.state().get('selection').first().toJSON();
					const url = image.sizes?.medium?.url || image.url;

					$input.val(image.id);
					$preview.empty().append(
						$('<img>', { src: url, alt: '' }).css({ maxWidth: '300px', height: 'auto', display: 'block', marginBottom: '.5em' })
					);
					$remove.prop('hidden', false);
				});
			}

			frame.open();
		});

		$remove.on('click', function () {
			$input.val('0');
			$preview.empty();
			$remove.prop('hidden', true);
		});
	});
})(jQuery, window.wp);
