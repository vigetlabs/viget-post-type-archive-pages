<!-- markdownlint-disable MD033 MD041 -->
<p align="left">
  <img src="https://img.shields.io/badge/WordPress-6.7%2B-21759b?logo=wordpress&logoColor=white" alt="WordPress 6.7+">
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777bb4?logo=php&logoColor=white" alt="PHP 8.2+">
  <img src="https://img.shields.io/github/v/release/vigetlabs/viget-post-type-archive-pages" alt="Latest release">
  <img src="https://img.shields.io/github/actions/workflow/status/vigetlabs/viget-post-type-archive-pages/ci.yaml?branch=main&label=CI" alt="CI status">
  <img src="https://img.shields.io/badge/license-GPL--2.0--or--later-blue" alt="License">
</p>

# Viget Post Type Archive Pages

Lets editors manage a post type's archive as a regular page. Assign a page to a post type in **Settings → Reading**, the same way core assigns a Posts page. The archive then shows at the page's address, with the page's blocks: its hero, intro copy, CTAs and ACF fields. A core Query Loop anywhere in the page lists the archive's posts, with real archive pagination (`/resources/page/2/`).

The request stays the post type's archive. The main query, pagination, feeds, body classes, `is_post_type_archive()` and SEO plugin archive settings all behave as on any archive. The one change is which post counts as "the current post". It's the assigned page, so Post Content, Post Title and `get_field()` read the page.

## Why

- **Editors stay in Pages.** An archive's hero and copy usually live in a Site Editor template, a global developer surface editors are nervous to touch. Here they're ordinary page content, with drafts, previews, revisions and ACF fields.
- **The URL stays a real archive.** Pagination, feeds, conditionals, body classes, SEO handling and taxonomy query vars (`/resources/?topic=x`) keep working with no extra code.
- **One core Query Loop, no custom block.** The listing is core's Query Loop inheriting the page's query, so it paginates and filters like any archive.

## Features

- A page dropdown per post type in **Settings → Reading**, beside core's Posts page. Drafts are listed too, so an archive page can be set up before it's published. The front page, the Posts page, and a page already assigned elsewhere are rejected, with a message that says why.
- A page published at an archive's address is assigned to it automatically, with a notice. A checkbox in **Settings → Reading** turns this off.
- The archive moves to the page's address, nested parents included, and follows the page when its slug or parent changes. The page's own URL 301s to the archive.
- An **Archive Page** block template (header, Post Content, footer) that a theme can override with `templates/archive-page.html`.
- Blocks after the listing read the page again, not the last listed post.
- The assigned page is labeled in the Pages list ("Resources Archive Page"), and the archive gets **Edit Page** in the admin bar.
- In the page editor, an inherited Query Loop previews the archive's post type instead of blog posts.
- The blog opts in through core's Posts page: add an inherited Query Loop to it.
- Checks for updates from GitHub releases in the WordPress dashboard.

## Installation

### Manual

1. Download the [latest release](https://github.com/vigetlabs/viget-post-type-archive-pages/releases/latest) zip.
2. Upload it via **Plugins → Add New → Upload Plugin**, or extract it to `wp-content/plugins/viget-post-type-archive-pages/`.
3. Activate the plugin.

### Composer

```bash
composer require viget/viget-post-type-archive-pages
```

## Usage

1. **Give the post type an archive (developer).** Register it as public with `has_archive`, core's own switch for "this type has a listing page":

   ```php
   register_post_type( 'resource', [
   	'label'        => 'Resources',
   	'public'       => true,
   	'has_archive'  => true,
   	'show_in_rest' => true,
   ] );
   ```

2. **Create and publish a page (editor)**, for example "Resources". Its slug becomes the archive's address.
3. **Assign it (editor)** in **Settings → Reading → Archive Pages**. If the page's address is already the archive's, publishing it does this for you.
4. **Add the listing (editor).** Insert a core Query Loop where the posts should go. Any layout works: a plain insert, "Start blank" or a pattern. Leave **Query type** on **Default**, which is what makes it list the archive's posts. A Query Loop set to **Custom** lists whatever its own settings say, which suits secondary loops like "Featured".

**For the blog:** skip steps 1 and 3. Set core's Posts page as usual, with a static homepage, and add a Query Loop to it. Until the Posts page has one, the blog keeps the theme's template, so sites with an empty Posts page don't change.

Read the page shown on the current request:

```php
$page = vgptap()->get_current_page();
```

Things to know:

- Nothing is inserted automatically. An assigned page without a Query Loop shows only its own content.
- If a page is assigned in the settings while it's open in the editor, reload the editor to see the right posts in its Query Loop. Pages assigned by publishing update on their own.
- Core still shows "Cannot inherit the current template query when placed inside the singular content" on the Query Loop. Core only knows the block is inside a page; on the site, the listing uses the archive's query.
- If permalinks start with something, such as `/blog/%postname%/`, WordPress puts it before the archive's address too: a "Library" page gives `/blog/library/`. Register the post type with `'rewrite' => [ 'with_front' => false ]` to serve the archive at `/library/`. That also takes `/blog/` off the post type's single posts, so the plugin leaves the choice to you, and Settings → Reading points it out.
- Page Break blocks aren't supported on an archive page. Their page numbers would clash with the archive's.
- Pages are assigned automatically only when they're published, or when a published page's slug or parent changes. Pages that were already at an archive's address when the plugin was activated stay as they are until you assign them. If someone removes a post type's page in the settings, nothing is assigned to it automatically again.
- Unpublished pages don't move the archive. Deactivating the plugin puts every archive back at its own path.

## How it works

**The archive is served at the page's address** (`Routing`). A `register_post_type_args` filter sets each post type's `has_archive` to its page's path. Paths are stored in an autoloaded option, so normal requests make no extra queries. The option is cleared whenever a path could change: assignments, the front page or Posts page settings, or an assigned page (or one above it) changing slug, parent or status, or being deleted. The next request rebuilds it and flushes rewrite rules once. Links to the page (menus, the editor's View link, sitemaps) return the archive URL, and the page's own URL 301s there.

**Pages at an archive's address are assigned on publish** (`Auto_Assign`). WordPress shows the archive at that address, so the page couldn't be reached otherwise. `wp_after_insert_post` compares the page's address with each archive's. Removing a page in the settings saves `0` for its post type, which is how the plugin knows not to assign one again; a post type that never had a page has no entry. The notice shows on the next admin screen. The block editor hides admin notices, so there it comes back with the save's REST response (`vgptap_notice`) and `src/js/notice.js` shows it.

**The page becomes the current post** (`Display`). Early on `template_redirect`, the assigned page becomes the global `$post` and the main query's `post`, and `setup_postdata()` runs for it. It's used only when published, or in a preview by someone who can edit it. The **Archive Page** template goes first in the hierarchy only when a page is shown, so archives without one keep their usual template.

**The page is restored after the listing** (`Display`). When a Query Loop finishes, WordPress rewinds the main query, leaving the first listed post in its `post` slot. Core restores the global `$post` after each block, but not that slot. A later block that runs its own query and calls `wp_reset_postdata()` would land on the first listed post. A `render_block_core/post-template` filter puts the page back after the outermost Post Template; a counter on `pre_render_block` keeps nested loops from restoring it mid-loop.

**Accurate editor previews** (`Editor`, `src/js/editor.js`). With inherit on, core hides the post type control and previews the block's stored post type, which defaults to Posts. On an assigned page, the script sets an inheriting Query Loop's `postType` to the archive's. The change is marked non-persistent, so opening a page doesn't mark it edited, and the front end ignores `postType` when inheriting. Query Loops that don't inherit, and ones inside synced patterns or template parts, are left alone.

## Auto-Updates

This plugin checks GitHub releases every 12 hours and surfaces updates in **Plugins**. See [`includes/class-github-plugin-updater.php`](includes/class-github-plugin-updater.php). That's incompatible with the wordpress.org plugin directory, which this plugin isn't listed in.

## Developer API

Public methods and filters are documented in [docs/api.md](docs/api.md).

## Development

```bash
npm install        # JS build tooling
npm run start      # watch mode
npm run build      # production build (build/ is committed)
npm run lint:js    # eslint
npm run lint:css   # stylelint
composer install   # PHPUnit
npm run env:start  # wp-env (Docker), on ports 8908/8909
npm test           # PHPUnit against real WordPress
```
