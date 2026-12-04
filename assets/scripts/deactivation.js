/**
 * Plugins screen: the plugin's "Deactivate" link opens a dialog which asks
 * whether the SEO data should be kept or deleted (see Package\Deactivation).
 * Without this script, the link deactivates the plugin and keeps the data.
 */
(function () {
	const dialog = document.getElementById('shp-seo-deactivate-dialog');
	const link = document.querySelector('[data-shp-seo-deactivate]');

	if (!dialog || !link || typeof dialog.showModal !== 'function') {
		return;
	}

	link.addEventListener('click', (event) => {
		event.preventDefault();
		dialog.showModal();
	});

	dialog.querySelector('[data-shp-seo-keep]').addEventListener('click', () => {
		window.location.href = link.href;
	});

	dialog.querySelector('[data-shp-seo-delete]').addEventListener('click', () => {
		window.location.href = link.dataset.shpSeoDeleteUrl;
	});

	// Back to the link, so keyboard users don't lose their place
	dialog.addEventListener('close', () => link.focus());
})();
