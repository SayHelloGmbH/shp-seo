# Say Hello SEO

A lean SEO plugin for WordPress by Say Hello GmbH. It adds what WordPress core is missing for search engines and social media, and nothing else. There are no scores, no notices and no extra database tables.

## What it does

- **SEO panel in the editor:** each page, post and public custom post type gets an “SEO” panel in the document sidebar, with three fields:
	- SEO title: replaces the whole `<title>`.
	- Meta description: has a character counter, and 120 to 160 characters is best.
	- Social image.
- **Meta description:** the page's own description. If it has none, the manual excerpt is used. The front page falls back to the description in the settings. Category and tag archives use the term description, and author archives use the biography.
- **Open Graph and X (Twitter):** `og:title`, `og:description`, `og:url`, `og:type`, `og:site_name`, `og:locale` and `og:image` with its size and alt text. Posts also get `article:published_time` and `article:modified_time`. The X card is `summary_large_image` when there is an image.
- **Social image:** the page's own image is used first. If it has none, the featured image is used, then the default image from the settings.
- **Title of the front page:** WordPress adds the tagline to the front page title. The plugin leaves the tagline out unless it is switched on in the settings.
- **Structured data:** on the front page, a JSON-LD graph with `WebSite` and `Organization`. The organisation's logo comes from the settings, or from the site icon if none is set.

These are left to WordPress core: the canonical URL, the robots meta tag (`wp_robots`) and the XML sitemaps (`wp-sitemap.xml`).

If Yoast SEO, Rank Math, All in One SEO, SEOPress or The SEO Framework is active, this plugin does nothing and shows a notice on the plugins screen.

## Settings

The settings are under Settings > SEO, in the option `shp_seo`:

- Description of the website: the meta description of the front page.
- Default social image.
- Logo, for the structured data.
- Whether the tagline is added to the title of the front page.

## Data

These post meta fields are protected, so they don't show in the Custom Fields box. They are available in the REST API for users who can edit the post.

- `_shp_seo_title`: string
- `_shp_seo_description`: string
- `_shp_seo_image`: attachment ID

## Filters

- `shp_seo_post_types` (`string[]`): the post types with SEO fields. Default: all public post types except attachments.
- `shp_seo_title` (`string $title, ?WP_Post $post`): the SEO title used in the `<title>` tag and in `og:title`. For example, use it to remove placeholder characters.
- `shp_seo_description` (`string $description, ?WP_Post $post`): the meta description.
- `shp_seo_image_id` (`int $image_id, ?WP_Post $post`): the attachment ID of the social image.
- `shp_seo_image_size` (`string`): the image size used for `og:image`. Default: `large`.
- `shp_seo_open_graph` (`array $tags, array $data`): the Open Graph tags as `property => content`. A tag with empty content is left out.
- `shp_seo_schema` (`array $schema`): the JSON-LD on the front page. Return an empty array to leave it out.

## Development

- There is no build step. The editor panel (`assets/scripts/editor.js`) uses the `wp.*` globals.
- Code style: PSR-2 with tabs (`phpcs --standard=phpcs.xml .`).
- Translations:
	- `wp i18n make-pot . languages/shp-seo.pot --domain=shp-seo --exclude=languages`
	- translate `languages/shp-seo-de_DE.po`
	- `wp i18n make-mo languages && wp i18n make-php languages && wp i18n make-json languages`

## Uninstall

Deleting the plugin removes its option and the SEO fields of all posts.
