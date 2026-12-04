/**
 * The "SEO" panel in the document sidebar of the Block Editor: "Exclude from
 * search", SEO title, meta description and social image of the page. Saved
 * as post meta with the post (see Package\Meta and Package\ExcludeFromSearch).
 * No build step: uses the wp.* globals.
 */
(function (wp, settings) {
	const { createElement: el, Fragment } = wp.element;
	const { registerPlugin } = wp.plugins;
	const { PluginDocumentSettingPanel, store: editorStore } = wp.editor;
	const { CheckboxControl, TextControl, TextareaControl, Button, BaseControl } = wp.components;
	const { MediaUpload, MediaUploadCheck } = wp.blockEditor;
	const { useSelect } = wp.data;
	const { useEntityProp, store: coreStore } = wp.coreData;
	const { __, _n, sprintf } = wp.i18n;

	const META = settings.meta;
	const DESCRIPTION_MAX = 160;

	const Counter = ({ text, max }) =>
		el(
			'span',
			{ style: { color: text.length > max ? '#cc1818' : undefined } },
			sprintf(
				/* translators: 1: number of characters, 2: recommended maximum */
				_n('%1$d of %2$d character', '%1$d of %2$d characters', text.length, 'shp-seo'),
				text.length,
				max
			)
		);

	const ImageControl = ({ imageId, featuredImageId, onChange }) => {
		const image = useSelect((select) => (imageId ? select(coreStore).getMedia(imageId) : null), [imageId]);
		const preview = image ? image.media_details?.sizes?.medium?.source_url || image.source_url : '';

		return el(
			BaseControl,
			{
				__nextHasNoMarginBottom: true,
				label: __('Social image', 'shp-seo'),
				help: featuredImageId
					? __('Shown when the page is shared. If empty, the featured image is used.', 'shp-seo')
					: __('Shown when the page is shared. If empty, the default image from the SEO settings is used.', 'shp-seo'),
			},
			preview && el('img', { src: preview, alt: '', style: { display: 'block', maxWidth: '100%', height: 'auto', marginBottom: '8px' } }),
			el(
				MediaUploadCheck,
				null,
				el(MediaUpload, {
					allowedTypes: ['image'],
					value: imageId || undefined,
					onSelect: (media) => onChange(media.id),
					render: ({ open }) =>
						el(
							'div',
							{ style: { display: 'flex', gap: '8px' } },
							el(Button, { variant: 'secondary', onClick: open, __next40pxDefaultSize: true }, imageId ? __('Replace image', 'shp-seo') : __('Choose image', 'shp-seo')),
							imageId ? el(Button, { variant: 'tertiary', isDestructive: true, onClick: () => onChange(0), __next40pxDefaultSize: true }, __('Remove', 'shp-seo')) : null
						),
				})
			)
		);
	};

	const SeoPanel = () => {
		const { postType, postTitle, featuredImageId } = useSelect((select) => {
			const editor = select(editorStore);
			return {
				postType: editor.getCurrentPostType(),
				postTitle: editor.getEditedPostAttribute('title') || '',
				featuredImageId: editor.getEditedPostAttribute('featured_media') || 0,
			};
		}, []);
		const [meta, setMeta] = useEntityProp('postType', postType, 'meta');

		if (!meta || !(META.title in meta)) {
			return null;
		}

		const set = (key, value) => setMeta({ ...meta, [key]: value });
		const title = meta[META.title] || '';
		const description = meta[META.description] || '';
		const defaultTitle = postTitle.replace(/~/g, '');

		return el(
			PluginDocumentSettingPanel,
			{ name: 'shp-seo', title: __('SEO', 'shp-seo') },
			el(
				Fragment,
				null,
				META.exclude in meta &&
					el(CheckboxControl, {
						__nextHasNoMarginBottom: true,
						label: __('Exclude from search', 'shp-seo'),
						help: __('Not shown in the search of this website, set to noindex for search engines and left out of the sitemap.', 'shp-seo'),
						checked: !!meta[META.exclude],
						onChange: (checked) => set(META.exclude, checked),
					}),
				META.exclude in meta && el('div', { style: { height: '16px' } }),
				el(TextControl, {
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
					label: __('SEO title', 'shp-seo'),
					value: title,
					placeholder: defaultTitle,
					onChange: (value) => set(META.title, value),
					help: __('Used by search engines and social networks (Open Graph). Not shown to visitors: the browser tab keeps the title of the page. If empty, the title of the page is used.', 'shp-seo'),
				}),
				el('div', { style: { height: '16px' } }),
				el(TextareaControl, {
					__nextHasNoMarginBottom: true,
					label: __('Meta description', 'shp-seo'),
					value: description,
					rows: 4,
					onChange: (value) => set(META.description, value),
					help: el(
						Fragment,
						null,
						__('Shown in search results and when the page is shared. Best between 120 and 160 characters.', 'shp-seo'),
						' ',
						el(Counter, { text: description, max: DESCRIPTION_MAX })
					),
				}),
				el('div', { style: { height: '16px' } }),
				el(ImageControl, {
					imageId: meta[META.image] || 0,
					featuredImageId,
					onChange: (id) => set(META.image, id),
				})
			)
		);
	};

	registerPlugin('shp-seo', { render: SeoPanel });
})(window.wp, window.shpSeo);
