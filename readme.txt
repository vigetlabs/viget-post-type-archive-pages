=== Viget Post Type Archive Pages ===
Contributors: Viget
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Lets editors manage a post type's archive as a page: its content, fields and address.

== Description ==

Assign a page to a post type in Settings → Reading, the same way core assigns a Posts page. The archive then shows at the page's address, with the page's blocks. A core Query Loop set to inherit its query lists the archive's posts, with archive pagination.

The request stays the post type's archive, so the main query, pagination, feeds, body classes and SEO behave as on any archive. Post Content, Post Title and `get_field()` read the page.

= Features =

* A page dropdown per post type in **Settings → Reading**.
* A page published at an archive's address is assigned automatically, with a notice and a setting to turn it off.
* The archive moves to the page's address and follows slug and parent changes. The page's own URL redirects to the archive.
* An **Archive Page** block template a theme can override with `templates/archive-page.html`.
* Blocks after the listing read the page, not the last listed post.
* Archive pages are labeled in the Pages list, and the archive gets **Edit Page** in the admin bar.
* Inherited Query Loops preview the archive's post type in the page editor.
* The blog opts in by adding a Query Loop to core's Posts page.
* Checks for updates from GitHub releases in the WordPress dashboard.

= Installation =

1. Upload the plugin to `/wp-content/plugins/viget-post-type-archive-pages/`, or install via Composer.
2. Activate the plugin.
3. Assign pages from **Settings → Reading → Archive Pages**.

= Requirements =

* WordPress 6.7+
* PHP 8.2+
* A block theme.

== Changelog ==

= 1.0.0 =
* Initial release.
