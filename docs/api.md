# Developer API

Public methods and filters for Viget Post Type Archive Pages. Everything lives under the `Viget\PostTypeArchivePages` namespace, and `vgptap()` returns the shared `Core` instance.

## `Core`

### `get_current_page(): ?WP_Post`

The page shown on the current request, or `null` when the request isn't an archive with an archive page. Set on `template_redirect`, so read it from templates and blocks, not earlier.

```php
$page = vgptap()->get_current_page();
```

### `get_page_id( string $post_type ): int`

The page assigned to a post type, or `0`. For `post`, core's Posts page, and only while the homepage is set to a static page.

### `get_post_type_for_page( int $page_id ): string`

The post type a page is the archive page for, or an empty string.

### `get_assignments(): array<string, int>`

The saved assignments, `[ post_type => page_id ]`, minus any that match the front page or Posts page.

### `get_saved_assignments(): array<string, int>`

The assignments exactly as saved, including ones that aren't in effect, such as a page that became the front page. A `0` means someone removed the page, so none is assigned automatically.

### `get_reserved_page_ids(): int[]`

The front page and Posts page, which can't be archive pages.

### `get_post_types(): string[]`

Post types that can have an archive page: public, not built in, with `has_archive`. Viget Parts Kit's `vgtpk_part` is left out. Passes through `vgptap_post_types`.

### Properties

`vgptap()->routing`, `->display`, `->settings`, `->admin`, `->editor` and `->auto_assign` hold the other classes' instances.

### Constants

| Constant | Value |
| --- | --- |
| `Core::OPTION_NAME` | `vgptap_pages` |
| `Core::TEMPLATE` | `archive-page` |
| `Routing::PATHS_OPTION` | `vgptap_paths` |
| `Auto_Assign::OPTION_NAME` | `vgptap_auto_assign` |

## `Routing`

### `get_paths(): array<string, string>`

Archive paths by post type, from the `vgptap_paths` option, rebuilt from the assigned pages when missing.

### `get_archive_link( int $page_id ): string`

The archive URL for an archive page, or an empty string.

### `clear_paths(): void`

Deletes the stored paths, so the next request rebuilds them and flushes rewrite rules. Call it after changing something the plugin doesn't watch that moves a page, such as a direct database update.

## `Auto_Assign`

### `is_enabled(): bool`

Whether pages published at an archive's address are assigned automatically. On by default.

## Filters

### `vgptap_post_types`

Filters the post types that get a dropdown in **Settings → Reading**.

```php
add_filter(
	'vgptap_post_types',
	function ( array $post_types ): array {
		return array_diff( $post_types, [ 'event' ] );
	}
);
```

### `vgptap_posts_per_page`

Filters how many posts an archive with an archive page lists. Return `null` (the default) to use the Reading setting.

```php
add_filter(
	'vgptap_posts_per_page',
	function ( ?int $per_page, string $post_type ): ?int {
		return 'resource' === $post_type ? 12 : $per_page;
	},
	10,
	2
);
```

## Template

The **Archive Page** template is registered as `viget-post-type-archive-pages//archive-page`. A theme replaces it with `templates/archive-page.html`. It's used only on archives with an archive page; keep a Post Content block in it, since that's what shows the page.
