# Say Hello SEO

A lean SEO plugin for WordPress by Say Hello GmbH. It adds what WordPress core is missing for search engines and social media, and nothing else. There are no scores, no notices and no extra database tables.

## What it does

- **SEO panel in the editor:** each page, post and public custom post type gets an “SEO” panel in the document sidebar, with three fields:
	- SEO title: used in `og:title`. The `<title>` in the browser tab stays the title of the page.
	- Meta description: has a character counter, and 120 to 160 characters is best.
	- Social image.
- **Meta description:** the page's own description. If it has none, the manual excerpt is used. The front page falls back to the description in the settings. Category and tag archives use the term description, and author archives use the biography.
- **Open Graph and X (Twitter):** `og:title`, `og:description`, `og:url`, `og:type`, `og:site_name`, `og:locale` and `og:image` with its size and alt text. Posts also get `article:published_time` and `article:modified_time`. The X card is `summary_large_image` when there is an image.
- **Social image:** the page's own image is used first. If it has none, the featured image is used, then the default image from the settings.
- **Author and publisher:** `<meta name="author">` and `<meta name="publisher">` are on every page. Posts also get `article:author` and `article:publisher`. By default, the website itself is both publisher and author. Both can be changed in the settings.
- **Exclude from search:** a checkbox in the SEO panel, and the row action “Exclude from search” / “Include in search” in the admin lists, which also show “Excluded from search” after the title. An excluded page:
	- gets `noindex, follow`, as a robots meta tag and as an `X-Robots-Tag` header
	- is left out of the XML sitemap
	- is left out of the Relevanssi index, straight away when the setting changes
	- can be left out of a site search with `ExcludeFromSearch::metaQueryClause()` (see below)
- **SEO column in the admin lists:** the lists of all post types with SEO fields get an "SEO" column before the date, with the SEO title in bold and the meta description below it. It can be switched off in the settings.
- **Title of the front page:** WordPress adds the tagline to the front page title. The plugin leaves the tagline out unless it is switched on in the settings.
- **Structured data:** a JSON-LD graph on the front page and on single pages and posts:
	- `WebSite`
	- the publisher, as `Organization` or `Person`, with the logo from the settings or the site icon
	- on single pages and posts, the `WebPage` (or `Article` for posts) with its author, publisher, dates, description and image

These are left to WordPress core: the canonical URL, the robots meta tag (`wp_robots`) and the XML sitemaps (`wp-sitemap.xml`).

If another well-known SEO plugin is active (Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, Slim SEO, Squirrly SEO, SmartCrawl or WP Meta SEO), the features of this plugin are suppressed, and an error notice is shown on all admin screens to users who can manage plugins. If Yoast SEO is one of them, the notice links to the migration. The settings page, the migration, the WP-CLI command and the deactivation dialog keep working, so the settings can be prepared before switching. The list can be changed with the `shp_seo_other_seo_plugins` filter.

## Settings

The settings are under Settings > SEO, in the option `shp_seo`:

- Description of the website: the meta description of the front page.
- Default social image.
- Logo, for the structured data.
- Whether the tagline is added to the title of the front page.
- Whether the SEO column is shown in the admin lists (on by default).
- Publisher: this website (the default), another organisation or a person, with its name and website. Optionally a Facebook page for `article:publisher`.
- Author: the publisher (the default), the WordPress user who wrote the page or post, or a fixed name.

## Migrating from Yoast SEO

The migration is under Tools > SEO migration, or you can run it with WP-CLI:

```
wp shp-seo migrate-yoast --dry-run   # only show what would be copied
wp shp-seo migrate-yoast             # copy
wp shp-seo migrate-yoast --overwrite # also replace values which are already set
```

`--format=table|csv|json|yaml` sets the format of the list.

- **Copied from each post:** the SEO title, the meta description and the social image. If there is no Open Graph image, the X image is used. A post set to noindex in Yoast gets "Exclude from search", which also leaves it out of the site search and the sitemap.
- **Copied from Yoast's settings:**
	- the description of the front page, which becomes the description of the website
	- the default social image
	- the logo, if the website is an organisation
	- the name of the organisation, as publisher, if it differs from the name of the website
	- the Facebook page
- **Yoast variables:** values such as `%%title%%`, `%%sep%%`, `%%sitename%%`, `%%excerpt%%`, `%%primary_category%%` and `%%cf_…%%` are replaced with their values. Variables with no value outside Yoast, such as `%%page%%`, are removed, along with any separators left over.
- **Skipped:**
	- titles which are only the default, such as page title, separator and site name
	- social images which are the same as the featured image
	- values already set in this plugin, unless `--overwrite` is used
- **Not copied, and listed in the report instead:** noindex for a whole post type in Yoast's settings, canonical URLs, Yoast's data for categories and tags, and the title of a front page that is a list of posts.
- **Yoast's own data:** it is never changed or deleted. The migration can be repeated, and it also works while Yoast SEO is active, so run it first and deactivate Yoast afterwards.

## Data

These post meta fields are protected, so they don't show in the Custom Fields box. They are available in the REST API for users who can edit the post.

- `_shp_seo_title`: string
- `_shp_seo_description`: string
- `_shp_seo_image`: attachment ID
- `_shp_seo_exclude_from_search`: boolean

The first time it runs, the plugin copies the setting `_sht_exclude_from_search` of Say Hello themes to `_shp_seo_exclude_from_search`. The theme's values are kept. The option `shp_seo_legacy_exclusion_migrated` records when this happened.

## Filters

- `shp_seo_post_types` (`string[]`): the post types with SEO fields. Default: all public post types except attachments.
- `shp_seo_title` (`string $title, ?WP_Post $post`): the title used in `og:title`. For example, use it to remove placeholder characters.
- `shp_seo_description` (`string $description, ?WP_Post $post`): the meta description.
- `shp_seo_image_id` (`int $image_id, ?WP_Post $post`): the attachment ID of the social image.
- `shp_seo_image_size` (`string`): the image size used for `og:image`. Default: `large`.
- `shp_seo_open_graph` (`array $tags, array $data`): the Open Graph tags as `property => content`. A tag with empty content is left out.
- `shp_seo_publisher` (`array $publisher`): the publisher, with `type` (`Organization` or `Person`), `id`, `name` and `url`.
- `shp_seo_author` (`?array $author, WP_Post $post`): the author of a page or post, with `id`, `name` and `url`. Return null for no author.
- `shp_seo_other_seo_plugins` (`array $plugins`): the SEO plugins which suppress the features of this plugin, as `name => [constant, [plugin files]]`.
- `shp_seo_legacy_exclude_meta_key` (`string`): the meta key of the old setting which is copied once. Default: `_sht_exclude_from_search`.
- `shp_seo_schema` (`array $schema`): the JSON-LD. Return an empty array to leave it out.

## Actions

- `shp_seo_exclusion_changed` (`int $post_id, bool $excluded`): fires when “Exclude from search” of a post changes. Use it, for example, to clear a cache of the site search.

## For themes

- `Shp\Seo\Package\ExcludeFromSearch::isExcluded($post)`: is the post excluded from search?
- `Shp\Seo\Package\ExcludeFromSearch::metaQueryClause()`: a `meta_query` clause which leaves excluded posts out of a `WP_Query`. Check with `class_exists()` first, in case the plugin isn't active.

## Updates and releases

- **Updates:** the plugin updates itself from this repository, through WordPress's own plugin updates (`src/Updater.php`). The repository comes from the `Update URI` header. The highest version tag (`1.2.3`) is offered as the update, and GitHub's source archive of the tag is the update package.
- **Token:** the repository is public, so no token is needed. If the GitHub API's limit for unauthenticated requests becomes a problem on shared hosting, define `SHP_SEO_GITHUB_TOKEN` in `wp-config.php`.
- **Release ZIP:** for each version tag, the action in `.github/workflows/release.yml` builds `shp-seo.zip` and attaches it to a GitHub release. It contains the plugin in a folder named `shp-seo`, so it can be uploaded under Plugins > Add New > Upload. The action fails if the `Version:` header doesn't match the tag.
- **Releasing a version:**
	1. Start a git flow release.
	2. Bump `Version:` in `shp-seo.php`.
	3. Finish the release.
	4. Push `main` and `develop`.
	5. Push the tag on its own (`git push origin 1.2.3`). If it goes up in the same push as the branches, the action doesn't run.

## Development

- There is no build step. The editor panel (`assets/scripts/editor.js`) uses the `wp.*` globals.
- Code style: PSR-2 with tabs (`phpcs --standard=phpcs.xml .`).
- Translations:
	- `wp i18n make-pot . languages/shp-seo.pot --domain=shp-seo --exclude=languages`
	- translate `languages/shp-seo-de_DE.po`
	- `wp i18n make-mo languages && wp i18n make-php languages && wp i18n make-json languages`

## Deactivating and uninstalling

- **Deactivating on the plugins screen:** a dialog asks whether to keep or delete the SEO data (the settings and the SEO fields of all posts). Keeping it is the default. Kept data is used again when the plugin is activated again.
- **Deleting:** only the dialog's "Delete" button deletes data on deactivation. The request carries a nonce, and the user needs the `activate_plugins` capability. Bulk deactivation, WP-CLI and deactivating without JavaScript keep the data.
- **Uninstalling:** deleting the plugin in the admin removes its option and the SEO fields of all posts.
- **WP-CLI keeps the data:** `wp plugin deactivate`, `wp plugin uninstall` and `wp plugin delete` never remove it.
