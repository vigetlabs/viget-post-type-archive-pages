# AGENTS.md

Guidance for AI assistants working in this repo. Tool-agnostic, so Claude Code, Cursor, Copilot and friends all read the same thing.

## Releases and version bumps

**Never hand-edit a version string.** Four places have to agree and `bin/sync-version.js` is what keeps them in lockstep:

- `package.json` `version`
- the `Version:` header in `viget-post-type-archive-pages.php`
- `VGPTAP_PLUGIN_VERSION` in the same file
- `Stable tag:` in `readme.txt`

To cut a release:

1. Add a `= X.Y.Z =` section at the top of the Changelog in `readme.txt` describing the release, or rename `= Unreleased =` if changes are already waiting there. Do this **first** - `bin/sync-version.js` refuses to run without it, and nothing is written when it fails.
2. Run `npm run release -- patch` (or `minor` / `major`).

That bumps `package.json`, runs `bin/sync-version.js`, commits, tags `vX.Y.Z`, and pushes. The tag triggers `.github/workflows/release.yaml`, which builds the zip and publishes the GitHub release that the plugin's updater reads.

Do not create the `v*` tag by hand, and do not push a tag from a release PR branch - the tag is cut from `main` after merge, or the release fires early.

Sizing: user-facing bug fix or tooling only is a patch. New behavior an author or site sees is a minor.

## Dependency constraints that look wrong but aren't

Check here before "updating" these.

- **`phpunit/phpunit` is pinned to `^9.6`.** PHPUnit 10 removed `PHPUnit\Util\Test::parseTestMethodAnnotations()`, which WordPress core's `abstract-testcase.php` still calls, so every test errors on 10+. WP core trunk pins `yoast/phpunit-polyfills: ^1.1.0` itself. PHPUnit 12 and 13 also need PHP >=8.3 / >=8.4.1 against this plugin's declared 8.2 floor.
- **`typescript` is pinned to `^6`.** `typescript-eslint` refuses to load under TS 7 ("typescript-eslint does not support TS 7.0"), which takes `npm run lint:js` down. `typescript` is only present to satisfy `@typescript-eslint`.
- **`composer/installers` stays `^1.0 || ^2.0`.** Narrowing it only constrains consumers installing the plugin.

## Before you open a PR

```bash
npm run lint:js
npm run lint:css
npm run build        # build/ is committed - commit the result
composer install
npm run env:start    # requires Docker, ports 8908/8909
npm test             # PHPUnit against real WordPress
phpcs --standard=.phpcs.xml .
```

`build/` is committed so the plugin runs straight from a checkout. If you change anything in `src/`, rebuild and commit the output.

Follow `.github/PULL_REQUEST_TEMPLATE.md`. Fill in every section rather than leaving placeholder text.

## Conventions

- Namespace `Viget\PostTypeArchivePages`, prefixes `VGPTAP_` (constants) and `vgptap_` (hooks and options).
- Text domain `viget-post-type-archive-pages`. Regenerate the POT with `npm run update-pot` when strings change.
- PHP classes live in `includes/`, named `class-*.php`. The bootstrap, `helpers.php`, `uninstall.php` and anything under `views/` carry an `ABSPATH` guard; the class files are only ever reached through the bootstrap, so they don't.
- phpcs runs `WordPress`, `WordPress-Extra` and `WordPress-Docs`. Keep it clean rather than adding ignores.
- Public filters and methods are documented in `docs/api.md`. Adding one means updating that file.

## Gotchas

- `wp-env start` failing with `destination path ... already exists and is not an empty directory` means a stale partial clone in `~/.wp-env/<hash>/`. Delete `WordPress-PHPUnit/` and `tests-WordPress-PHPUnit/` there and start again.
- The GitHub updater is deliberately incompatible with the wordpress.org plugin directory - Plugin Check flags it under `plugin_updater_detected`. That is expected; this plugin is distributed from GitHub releases.

## How the feature fits together

Read the "How it works" section of `README.md` before changing behavior. Four things are easy to break:

- **Archive paths are cached in the `vgptap_paths` option.** Anything new that can change an assigned page's path must call `Routing::clear_paths()`, or the archive stays at the old address until something else clears it.
- **The page is put back after each Query Loop** (`Display::restore_page()`). Core restores the global `$post` after a block, not `$wp_query->post`. Removing this makes blocks after the listing read the first listed post.
- **The editor script must run after core's Query Loop edit component** and read attributes fresh from the store. Core's Query Loop updates its own query on mount from stale attributes, and would undo an earlier change.
- **A saved `0` isn't the same as no entry in `vgptap_pages`.** `0` means someone removed the page, so `Auto_Assign` leaves that post type alone. Settings → Reading submits `0` for every post type without a page, so `Settings::sanitize_settings()` only saves it when a page was removed.
