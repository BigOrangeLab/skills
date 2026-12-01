# WordPress 7.2 — Breaking and Behavior Changes

Sections 1–9 are ordered by how likely they are to break a real codebase. Sections 10–11 were added at Beta 4 and section 12 at RC4. Everything here is **in the RC** unless marked _reverted_, and was checked against the source, not only against announcements. Sections 1–9 were first checked against Beta 1 (`7.2-beta1-64606`, Gutenberg 24.2.0), then against Beta 4 (trunk@65230, Gutenberg `c035c1a`), then against **RC4** (`branches/7.2` r65852, Gutenberg pinned at `423bdf3`, the tip of Gutenberg's `wp/7.2` branch: 24.3 plus backports from 24.4–24.6). Items marked _(Beta 2–4)_ landed after Beta 1; items marked _(Beta 5–RC4)_ landed after Beta 4. Items that were announced but did not ship are listed in [sources.md](sources.md#not-in-72).

---

## 1. Script and style concatenation retired

**Severity: high.** [#57548](https://core.trac.wordpress.org/ticket/57548): [r64120](https://core.trac.wordpress.org/changeset/64120) (prefetching), [r64320](https://core.trac.wordpress.org/changeset/64320) (off by default), [r64585](https://core.trac.wordpress.org/changeset/64585) (retired, 19 October 2026).

### What changed

Admin and login-screen scripts and styles are no longer combined through `load-scripts.php` and `load-styles.php`. Every handle prints as its own `<script>` / `<link>` tag. The two loader files now respond **410 Gone** with a one-line plain-text body, without loading WordPress. To soften the extra requests, the login screen, the Dashboard, and post list tables `rel="prefetch"` the assets of the screen most likely to open next (`wp_prefetch_admin_assets()`, filterable with `wp_prefetch_admin_assets`).

What remains of the API:

| Item                                                                                            | Status in 7.2                                                                  |
| ----------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------ |
| `CONCATENATE_SCRIPTS` constant                                                                  | No longer read                                                                 |
| `COMPRESS_SCRIPTS`, `COMPRESS_CSS`, `ENFORCE_GZIP` constants                                    | No longer read (compression was already a no-op since 4.9.9)                   |
| `$compress_scripts`, `$compress_css` globals                                                    | Kept, default `false`                                                          |
| `print_head_scripts`, `print_footer_scripts`, `print_admin_styles`, `print_late_styles` filters | Fire through `apply_filters_deprecated()`; **return ignored**                  |
| `_print_scripts()`, `_print_styles()`, `script_concat_settings()`, `in_default_dir()`           | Deprecated                                                                     |
| `WP_Dependencies::get_etag()` and the concat properties of `WP_Scripts` / `WP_Styles`           | Deprecated; properties still declared so reads/writes work                     |
| `compression_test()`, `wp_ajax_wp_compression_test()`, the `wp-compression-test` AJAX action    | Deprecated no-ops; action no longer registered                                 |
| `wp-admin/includes/noop.php`                                                                    | Deprecated file; no longer defines stub functions                              |
| TinyMCE                                                                                         | Always two files (`wp-tinymce-root` + `wp-tinymce`); no `wp-tinymce.js` bundle |
| `wp_register_tinymce_scripts()` second parameter                                                | Deprecated (`$force_uncompressed` → `$deprecated`)                             |
| `can_compress_scripts` option                                                                   | No longer set; `upgrade_network()` deletes it on multisite                     |

### Why code breaks

- Server, CDN, or WAF rules that rewrite, cache-bust, allowlist, or rate-limit `load-scripts.php` / `load-styles.php` now act on a 410.
- Code that returned `false` from a `print_*` filter to suppress or reroute output no longer suppresses anything; the tags print anyway.
- Code that read the concat buffers (`$wp_scripts->concat`, `->print_code`, `->print_html`) to post-process combined output gets nothing to process.
- Admin pages with many enqueued handles make more requests; under HTTP/1.1 or a slow origin this is a visible slowdown.
- A Content-Security-Policy on the admin that never listed individual core script URLs because they came from the loaders must now allow them (same origin, usually already covered by `'self'`).

### Detection

```bash
grep -rnE "load-(scripts|styles)\\\\?\.php" --include="*.php" --include="*.conf" --include="*htaccess" --include="*.js" --include="*.yml" --include="*.yaml" --include="*.json" .
grep -rnE "CONCATENATE_SCRIPTS|COMPRESS_(SCRIPTS|CSS)|ENFORCE_GZIP" --include="*.php" .
grep -rnE "print_(head_scripts|footer_scripts|admin_styles|late_styles)" --include="*.php" .
grep -rnE "_print_(scripts|styles)\(|script_concat_settings|in_default_dir\(|->concat\b|->print_code|->print_html" --include="*.php" .
```

### Fix

- Drop server and CDN rules for the two loaders; they serve nothing useful any more.
- Replace `print_*` filter tricks with `wp_dequeue_script()` / `wp_dequeue_style()`, or `script_loader_tag` / `style_loader_tag` for per-tag changes — these now apply to every core admin asset, which they never did under concatenation.
- Remove `define( 'CONCATENATE_SCRIPTS', ... )` and the compression constants from `wp-config.php` once the site is on 7.2; they are inert.

---

## 2. `wp_kses()` rebuilt on the HTML API

**Severity: high for anything that sanitizes user HTML.** [#66208](https://core.trac.wordpress.org/ticket/66208), [r64233](https://core.trac.wordpress.org/changeset/64233) and follow-ups. [Progress report](https://make.wordpress.org/core/2026/10/07/progress-report-wp_kses/).

**What changed.**

`wp_kses()` now delegates to `wp_sanitize_html_kses()`, a new implementation on `WP_HTML_Tag_Processor`, **enabled by default** since Beta 1 and **still enabled at RC4** (`default-filters.php` adds `__return_false` to `wp_kses_force_legacy_parser`). The Field Guide and dev notes don't cover it; the progress report above and the source are the references.

Observable differences from the legacy parser:

- Output markup is normalized (attribute quoting, casing, entity encoding follow the HTML spec).
- The contents of `<script>` and `<style>` are stripped even when those tags are in the allowlist.
- Some malformed SVG, MathML, and comments that the legacy parser passed through are rejected.
- Every block delimiter is reserialized and normalized (`<!-- wp:block {} -->` is kept as-is only because of a follow-up fix).
- `pre_kses` and the other legacy pre-filters still run, in-band, through `wp_kses_hook()`. `safecss_filter_attr()` still filters `style`.
- `wp_kses_html_error()` is deprecated.

**Why code breaks.**

- Unit tests that assert exact `wp_kses()` / `wp_kses_post()` output strings fail on normalization alone.
- Allowlists that permit `<script>` or `<style>` for a trusted role (custom embed fields, form builders, ad slots) now lose the contents.
- Stored content round-tripped through `wp_kses()` on save is rewritten on the next save, which creates noisy revisions or diffs.
- _(Beta 5–RC4)_ Regexes that expect a fixed attribute order in kses-filtered markup stop matching, because attributes can be reordered. Core hit this itself: `excerpt_remove_footnotes()` was rewritten on the HTML API after its regex broke ([r65560](https://core.trac.wordpress.org/changeset/65560), [#66668](https://core.trac.wordpress.org/ticket/66668)).

**Detection.**

```bash
grep -rnE "wp_kses(_post|_data)?\(|wp_filter_(post_)?kses" --include="*.php" . | head -50
grep -rnE "['\"](script|style|svg|math)['\"]\s*=>" --include="*.php" .   # allowlists naming these
grep -rnE "assert(Same|Equals)\(.*wp_kses" --include="*.php" tests/
grep -rnE "preg_(match|replace)(_all)?\(.*<[a-z]+ [a-z-]+=\"[^\"]*\" [a-z-]+=" --include="*.php" .   # attribute-order regexes
```

**Fix.**

Bisect with the legacy parser, then fix the input or the allowlist, not the switch:

```php
// Bisecting only — not a fix. Core's own callback is at priority 10.
add_filter( 'wp_kses_force_legacy_parser', '__return_true', 20 );
```

- For trusted script or style content, store it outside the kses path (a dedicated meta field written by a capability-checked handler and printed with `wp_print_inline_script_tag()` / `wp_add_inline_style()`).
- Rewrite brittle output-string tests to parse the result (for example with `WP_HTML_Tag_Processor`) and assert on tags and attributes.

---

## 3. Interactivity API removals and Gutenberg API removals

**Severity: high for blocks using these.** Gutenberg 24.2 / `@wordpress/interactivity` 7.0.0 ([#84098](https://github.com/WordPress/gutenberg/pull/84098)); [#83171](https://github.com/WordPress/gutenberg/pull/83171); [#82319](https://github.com/WordPress/gutenberg/pull/82319).

| Removed                                                                                 | Replacement                                                   |
| --------------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| `data-wp-ignore`                                                                        | Nothing — the element is now hydrated; remove the attribute   |
| Two-hyphen unique IDs: `data-wp-watch--id`, `data-wp-on--click--id`                     | Three hyphens: `data-wp-watch---id`, `data-wp-on--click---id` |
| `!` applied to a directive value that resolves to a function                            | A derived-state getter                                        |
| `InspectorControls` `__experimentalGroup` prop (deprecated since 6.2)                   | `group` (without it, controls land in the default group)      |
| `as` prop on `PluginMoreMenuItem`, `PluginSidebarMoreMenuItem`, `PluginPreviewMenuItem` | None; the prop is ignored with a console deprecation          |

With two-hyphen IDs, `data-wp-watch`, `data-wp-init`, and `data-wp-run` now **skip** the directive, and `data-wp-on--click--id` listens for an event literally named `click--id`. Both fail silently in production; a warning shows only in development mode. Server-side directive processing and `data-wp-on-async*` are unchanged.

_(Beta 2–4)_ Further tightening, much of it shipped as security fixes in 7.1.4:

- **`data-wp-bind--on*` is stripped from the server-rendered markup**, with a `_doing_it_wrong()`, whatever comes after the prefix (unique IDs included) ([r65228](https://core.trac.wordpress.org/changeset/65228), [#66452](https://core.trac.wordpress.org/ticket/66452)). Before this, the attribute was skipped but left in the page. Use `data-wp-on--{event}`.
- **Bindings on `<object>` elements** may change only `aria-*`, non-directive `data-*`, `width`, `height`, and global attributes (`class`, `id`, `style`, `title`, and so on). Binding `data` or `type` is removed on the server and refused by the client runtime ([r64878](https://core.trac.wordpress.org/changeset/64878), also in 7.1.4).
- The client rejects malformed directive names where the text after `data-wp-` starts with a hyphen, which matches core's server-side rules ([gutenberg#81023](https://github.com/WordPress/gutenberg/pull/81023)).
- `@wordpress/interactivity` is now **8.0.0** (7.0.0 at Beta 1). The only breaking change is the Node requirement below.

_(Beta 5–RC4)_ Bug fixes that change behavior, still under 8.0.0 ([Interactivity dev note](https://make.wordpress.org/core/2026/11/17/changes-to-the-interactivity-api-in-wordpress-7-2/)):

- **`watch()` cleanups run without a directive scope** ([gutenberg#86058](https://github.com/WordPress/gutenberg/pull/86058)). A cleanup function returned from a `watch()` callback can no longer call `getContext()` or `getElement()`; wrap it with `withScope()` to keep one. `data-wp-watch` and `data-wp-init` callbacks keep their own element's scope.
- **Only the latest `navigate()` renders** (`@wordpress/interactivity-router` 3.0.0, [gutenberg#86515](https://github.com/WordPress/gutenberg/pull/86515)). A navigation superseded by a later one, or by back/forward, no longer renders, updates `state.url`, or touches history, but its promise still resolves. Code that `await`s `navigate()` and then assumes the page changed can misbehave. The router also gains `state.navigating` and `state.initiator`.
- A nested `data-wp-router-region` without its own `data-wp-interactive` now inherits its ancestor's namespace instead of being removed on navigation ([gutenberg#86061](https://github.com/WordPress/gutenberg/pull/86061)).
- `data-wp-html` rules tightened on both server and client; see [new-apis.md](new-apis.md#interactivity-api-data-wp-html).

```bash
grep -rnE "data-wp-ignore" --include="*.php" --include="*.html" --include="*.js" .
grep -rnE "data-wp-(watch|init|run)--[A-Za-z0-9]" --include="*.php" --include="*.html" --include="*.js" .
grep -rnE "data-wp-on(-window|-document)?--[A-Za-z0-9_.-]*[A-Za-z0-9]--[A-Za-z0-9]" --include="*.php" --include="*.html" --include="*.js" .
grep -rnE "__experimentalGroup" --include="*.js" --include="*.jsx" --include="*.ts" --include="*.tsx" .
grep -rnE "data-wp-bind--on" --include="*.php" --include="*.html" --include="*.js" .
grep -rnE "await\s+(actions\.)?navigate\(" --include="*.js" --include="*.ts" .   # then check what follows
```

---

## 4. "Howdy" moved within the toolbar

**Severity: medium; extremely common snippet.** `wp_admin_bar_my_account_item()` / `wp_admin_bar_my_account_menu()`, `@since 7.2.0`.

The `my-account` node title is now just the display name, in `<span class="display-name user-display-name">` (falling back to `user_login` when empty), plus the avatar. "Howdy, %s" moved into the `user-info` node inside the `user-actions` group, where `.username` is always output (with `hidden` when it matches the display name). Core adds the node at `admin_bar_menu` priority 9991, so edit it at 9992 or later. Snippets that `str_replace( 'Howdy', ... )` on the `my-account` node, or filter `gettext` for "Howdy," expecting it in the top bar, now change the dropdown instead, or nothing.

```bash
grep -rnE "Howdy" --include="*.php" .
```

Update the code to target `user-info`, or drop it if it only existed to remove "Howdy" from the top bar.

---

## 5. Admin menu and toolbar icons are inline SVG

**Severity: medium for admin styling; wider at each milestone.** [#65089](https://core.trac.wordpress.org/ticket/65089), [r64583](https://core.trac.wordpress.org/changeset/64583); _(Beta 2–4)_ [r64798](https://core.trac.wordpress.org/changeset/64798) (manifest mapping), [r64799](https://core.trac.wordpress.org/changeset/64799) (At a Glance), [r65223](https://core.trac.wordpress.org/changeset/65223) (toolbar); _(Beta 5–RC4)_ [r65543](https://core.trac.wordpress.org/changeset/65543) (45 more icons, [gutenberg#86708](https://github.com/WordPress/gutenberg/pull/86708)). [Dev note](https://make.wordpress.org/core/2026/11/05/svg-icons-in-the-admin-bar-and-menu-in-wordpress-7-2/).

**What changed.**

- **Admin menu, any item, plugins included.** `_wp_menu_output()` asks `WP_Icons_Registry::get_admin_icon_name_for_dashicon()` whether a `dashicons-*` value has a `core-admin` replacement. If it does, the icon prints as inline SVG with classes `dashicons-before svg-icon`. At Beta 1 this was a hard-coded list of 12 core menu icons; since Beta 2 the mapping comes from the `dashicons` key of `wp-includes/assets/icon-library-manifest.php`. **At RC4 it covers 144 Dashicons** (99 at Beta 4). That includes many that plugins use for their own menus:
    - Since Beta 2: `cart`, `calendar-alt`, `chart-bar`, `email-alt`, `groups`, `location`, `shield`, `star-filled`, `store`, `tag`, `translation`, `video-alt2`, `format-*`, `arrow-*`.
    - _(Beta 5–RC4)_ **`admin-generic`** (the gear, probably the most common plugin menu icon), `admin-site`, `admin-site-alt*`, `backup`, `bank`, `chart-line`, `cloud`, `cloud-upload`, `database`, `filter`, `layout`, `lock`, `unlock`, `megaphone`, `money-alt`, `trash`, `thumbs-up`/`thumbs-down`, `controls-*`, `image-*`, `editor-code`, `grid-view`, `columns`, `sort`, `no`, `no-alt`, `smiley`, and more.

    Unmapped Dashicons still use the font. The `$menu` global still holds the Dashicons values. A custom post type with no `menu_icon` defaults to `dashicons-admin-post`, which now renders as SVG. To check a specific icon, call `WP_Icons_Registry::get_instance()->get_admin_icon_name_for_dashicon( 'dashicons-cart' )` on a 7.2 site; it returns `null` when the icon stays a font glyph.

- **Toolbar.** Nodes take a public `icon` argument (`@since 7.2.0`; namespaced name). The Dashicon mapping is **menu-only**: third-party toolbar nodes render exactly as before unless they pass `icon` (a mapped name such as `core-admin/cart` works). Since Beta 4 ([r65223](https://core.trac.wordpress.org/changeset/65223)), a node with an `icon` hides the legacy Dashicon it draws for older versions, whether that is an empty `<span class="ab-icon">` in the title or CSS on `.ab-item::before`. The hiding is CSS keyed on the SVG being present, so an unregistered icon prints no SVG (with `_doing_it_wrong()` under `WP_DEBUG`) and leaves the legacy Dashicon visible. Core nodes (`new-content`, `comments`, `updates`, `command-palette`, `menu-toggle`) set their icon through the argument, and their **titles no longer contain the empty `<span class="ab-icon">`**. The `wp-logo` node still puts its SVG in the title, so a plugin that replaces that title replaces the logo too. The front-end search icon, the default My Sites `div.blavatar`, and the Collapse button are also SVG now.
- **Dashboard "At a Glance."** Core rows use SVG icons. Rows that plugins add through `dashboard_glance_items` get a default SVG icon unless they supply their own Dashicon via CSS or their own inline SVG ([r64799](https://core.trac.wordpress.org/changeset/64799)).
- `add_menu_page()` accepts a **namespaced icon name** (`my-plugin/logo`) for a registered icon. An unregistered name logs `_doing_it_wrong()` and renders an empty icon slot. See [new-apis.md](new-apis.md#icons).
- `wp_color_scheme_menu_icon_styles()` colors the SVGs from the admin color scheme. Icons bundled with core are no longer run through the SVG sanitizer on load; icons registered by plugins still are ([r64800](https://core.trac.wordpress.org/changeset/64800)).

**Why code breaks.**

- Custom admin CSS that **recolors, resizes, or hides** icons through `::before` no longer matches anything. That covers core icons (`#adminmenu .menu-icon-post div.wp-menu-image:before`, `#wp-admin-bar-wp-logo > .ab-item .ab-icon:before`) and **a plugin's own menu icon when its Dashicon is mapped** (`#adminmenu .toplevel_page_my-plugin div.wp-menu-image:before`).
- Rules that **replace** an icon with `content:` mostly keep working: core hides the SVG when `div.wp-menu-image::before` or a core node's `.ab-icon::before` sets `content`. What breaks is `content` on `.ab-item::before` (the edit, customize, site-editor, my-sites, site-name, and my-account nodes) and background-image swaps that relied on `color: transparent`, which now need `content: ""` plus a size.
- Code that edits core toolbar node titles by matching `<span class="ab-icon">` (for example to swap the "New" or comments icon) finds nothing to match.
- At a Glance rows whose plugin CSS targeted the old Dashicon `::before` show the default SVG instead.

```bash
grep -rnE "(wp-menu-image|dashicons-before|ab-icon)[^{]*::?before" --include="*.css" --include="*.scss" .
grep -rnE "add_menu_page\(.*['\"]dashicons-" --include="*.php" .   # then check each against the mapping
grep -rnE "ab-icon" --include="*.php" .
grep -rnE "dashboard_glance_items" --include="*.php" .
```

Target the `svg` inside `.wp-menu-image` / `.ab-icon` and use `color` (the icons use `currentColor`). Keep any `::before` rule only for 7.1 and earlier. Custom admin color schemes get a best-effort fallback: menu icons take the icon colors passed to `wp_admin_css_color()`. To replace the toolbar logo, remove the `wp-logo` node and add your own. For a plugin toolbar node, pass the `icon` argument; the legacy Dashicon is hidden automatically on 7.2, so the same node works on older versions without a version check.

---

## 6. `WP_DEBUG` on by default for local environments

**Severity: medium for local dev and CI.** `wp-includes/default-constants.php`, [r64115](https://core.trac.wordpress.org/changeset/64115) (5 October 2026).

When `WP_DEBUG` is not defined, it now defaults to `true` for `WP_ENVIRONMENT_TYPE` `local` as well as `development` (and whenever a development mode is set). `WP_DEBUG_DISPLAY` already defaults to `true`, so notices and deprecations print to the page. Local by WP Engine, `wp-env`, and many Docker setups set the environment type to `local`.

Effects: PHP notices and deprecations print on normal page loads on local sites, which can break visual regression and end-to-end tests that passed before. `wp_debug_mode()` already turns `display_errors` off for REST, Ajax, XML-RPC, and JSON requests, so those responses stay clean. Hand-rolled JSON endpoints (a `template_redirect` or `init` handler that echoes JSON) are not covered and get notices mixed in. The 7.2 deprecations in this file appear immediately.

Fix the notices; if a CI or e2e environment must stay quiet, define `WP_DEBUG` (or `WP_DEBUG_DISPLAY`) explicitly in its config.

---

## 7. Dashboard widget changes — _reverted at RC_

**Severity: low; only for code written against a beta.** The Beta 1 change ([r64593](https://core.trac.wordpress.org/changeset/64593)) was **reverted** before RC3 ([r65732](https://core.trac.wordpress.org/changeset/65732), [#65116](https://core.trac.wordpress.org/ticket/65116)). 7.2 ships the 7.1 dashboard.

- Recent Comments is back inside the Activity widget (`dashboard_activity`); no `dashboard_recent_comments` widget is registered.
- `wp_dashboard_on_this_day()`, `wp_dashboard_on_this_day_get_posts()`, `wp_dashboard_recent_comments_widget()`, and their private helpers are gone. Calling them fatals.
- `wp_dashboard_recent_comments()` is back to its 7.1 signature, `( $total_items = 5 )`.
- CSS selectors are back on `#dashboard_activity` / `#activity-widget`.

If a codebase was updated for the beta (hiding `dashboard_recent_comments`, styling "On This Day", calling the new functions), revert those changes. Code untouched since 7.1 needs nothing.

Still in 7.2: a Screen Options toggle can disable meta box reordering ([#50699](https://core.trac.wordpress.org/ticket/50699)), so drag-and-drop may be off for some users. Custom meta box UIs can check `wp_is_meta_box_reordering_enabled()`.

```bash
grep -rnE "dashboard_recent_comments|wp_dashboard_on_this_day|on-this-day" --include="*.php" --include="*.css" --include="*.scss" --include="*.js" .
```

---

## 8. Random content URLs and the `random` query var

**Severity: medium where the slug is in use.** [r64402](https://core.trac.wordpress.org/changeset/64402).

WordPress adds rewrite rules for `/random/` (translated per site language; filterable base via the `wp_random_base` option) that redirect to a random post, plus `/random/{taxonomy}/{term}/`, `/random/{author-base}/{author}/`, and `/random/{post-type}/`. `random` is a new **public query var**. A published page or post at that URL takes precedence over core's redirect.

Conflicts: custom rewrite rules or routes under `random/` that are not pages; plugins that read a `random` query arg (`$_GET['random']`, `get_query_var( 'random' )`) or add it via `query_vars`, since WordPress now parses it itself.

```bash
grep -rnE "add_rewrite_rule\(\s*['\"]\^?random|['\"]random['\"]" --include="*.php" .
```

Disable with `add_filter( 'wp_enable_random_content_redirect', '__return_false' )` and flush rewrite rules; adjust rules via `random_rewrite_rules`.

_(Beta 2–4)_ `wp_random_content_split_the_query()`, which was in Beta 1, was removed with a hard deprecation. Random redirects use the normal split query again ([r65042](https://core.trac.wordpress.org/changeset/65042)). Remove any code that unhooks or calls it.

_(Beta 5–RC4)_ How the redirect runs changed ([dev note](https://make.wordpress.org/core/2026/11/05/your-content-is-going-to-get-more-random/)):

- `WP::handle_random()` now hooks `wp_random_content_redirect` to **`template_redirect` at priority 100** instead of redirecting earlier ([r65526](https://core.trac.wordpress.org/changeset/65526)). Access-restriction and membership plugins on `template_redirect` see the request first.
- It also adds callbacks on `pre_get_posts`, `posts_orderby`, and `post_limits`, so a site's existing `pre_get_posts` customizations apply to random picks. Posts are chosen by random ID sampling, not `ORDER BY RAND()` ([r65542](https://core.trac.wordpress.org/changeset/65542)).
- The redirect always uses `wp_redirect()`, even to an off-site permalink ([r65440](https://core.trac.wordpress.org/changeset/65440)).
- A search with `random` is redirected to the same search without it; robots.txt, the favicon, sitemaps, feeds, and trackbacks ignore `random` ([r65536](https://core.trac.wordpress.org/changeset/65536)).
- A post type archive or top rewrite rule at the random base wins over core's rules ([r65441](https://core.trac.wordpress.org/changeset/65441)).
- New `register_post_type()` argument **`randomable`**, true by default for types that are `publicly_queryable` with `has_archive` (pages and attachments excluded). New `wp_is_random_content_query()`. The base is set in Permalink Settings.

---

## 9. Other silent changes

| Change                                                                                                                                                                                                                                                                                                                               | Who notices                                                      | Source                                                                                                                                                  |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `NO_BACKSLASH_ESCAPES` is stripped from WordPress's DB session. Re-enable only via `incompatible_sql_modes` in a `db.php` drop-in.                                                                                                                                                                                                   | Hosts or plugins that set the mode deliberately                  | [dev note](https://make.wordpress.org/core/2026/10/09/no_backslash_escapes-sql-mode-is-now-turned-off-by-default-in-wordpress-7-2/)                     |
| Users get an email when an application password is created. Disable with `wp_send_application_password_created_email`; customize with `wp_application_password_created_email`.                                                                                                                                                       | Provisioning scripts and CI that create app passwords            | [#63927](https://core.trac.wordpress.org/ticket/63927)                                                                                                  |
| XML sitemaps no longer have XSL stylesheets; `wp_sitemaps_stylesheet_*` filters fire only as deprecations and their results are ignored; `WP_Sitemaps_Stylesheet` deprecated.                                                                                                                                                        | SEO plugins styling core sitemaps                                | [r64073](https://core.trac.wordpress.org/changeset/64073)                                                                                               |
| `@wordpress/icons` 17+ icons are stroke-based; `fill` no longer recolors them, use CSS `color`. Stroke width scales with size (18.0).                                                                                                                                                                                                | Editor UI that recolors icons with `fill`                        | [#82754](https://github.com/WordPress/gutenberg/pull/82754)                                                                                             |
| `@wordpress/components`: `Animate`, `Divider`, `Elevation`, `ResponsiveWrapper`, `Scrollable`, `Surface`, `Tip`, `ZStack` deprecated since 7.2, removal planned for 7.4. `MediaUpload`'s `unstableFeaturedImageFlow` renamed `featuredImageFlow`. `asButtons` → `presentation` on `ColorPalette`, `GradientPicker`, `DuotonePicker`. | Editor and admin React code                                      | [components dev note](https://make.wordpress.org/core/2026/11/10/editor-components-updates-in-wordpress-7-2/); see `wp-admin-ui`                        |
| Editor: cross-origin isolation no longer buffers the page or adds `crossorigin` attributes. `wp_start_cross_origin_isolation_output_buffer()` is deprecated in favor of `wp_send_document_isolation_policy_header()`; `wp_add_crossorigin_attributes()` is deprecated with **no replacement**.                                       | Code that relied on the injected attributes or the output buffer | [r64489](https://core.trac.wordpress.org/changeset/64489), [media dev note](https://make.wordpress.org/core/2026/11/17/media-changes-in-wordpress-7-2/) |
| Block markup: `has-link-color` (and related) classes on Accordion, Tabs, Tab Panel, Post Template; Gallery CSS scoped to `:where(.is-layout-flex)`; footnote IDs prefixed `fn-`; Site Title `has-fit-text`; "Custom Link" is now a variation of Navigation Link.                                                                     | Theme CSS and code that parses block output                      | Gutenberg 24.1 notes                                                                                                                                    |
| jQuery Migrate 3.4.1 → 3.6.0 (first step toward jQuery 4); more migrate warnings with `SCRIPT_DEBUG`.                                                                                                                                                                                                                                | Legacy admin jQuery                                              | [r63983](https://core.trac.wordpress.org/changeset/63983)                                                                                               |
| `_truncate_post_slug()` deprecated for `wp_truncate_slug()`; term slugs capped at 200 characters.                                                                                                                                                                                                                                    | Code calling the private helper                                  | [r63909](https://core.trac.wordpress.org/changeset/63909)                                                                                               |
| Imgur and someecards oEmbed providers removed.                                                                                                                                                                                                                                                                                       | Content embedding those URLs (now plain links)                   | [r64128](https://core.trac.wordpress.org/changeset/64128), [r63904](https://core.trac.wordpress.org/changeset/63904)                                    |
| Pingbacks/trackbacks from the same site are auto-approved (`auto_approve_ping`).                                                                                                                                                                                                                                                     | Moderation workflows                                             | [r63036](https://core.trac.wordpress.org/changeset/63036)                                                                                               |
| `/.well-known/change-password` redirects to the profile screen (`wp_change_password_url`).                                                                                                                                                                                                                                           | Sites already routing that path                                  | [r64348](https://core.trac.wordpress.org/changeset/64348)                                                                                               |
| Invalid `theme.json` preset items (wrong type) are dropped instead of fataling.                                                                                                                                                                                                                                                      | Themes whose broken presets were masked by caching               | [r64491](https://core.trac.wordpress.org/changeset/64491)                                                                                               |

### Added at Beta 2–4

| Change                                                                                                                                                                                                                                                                                                                                                                                                                                                          | Who notices                                                                                     | Source                                                                                                                                                                          |
| --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| REST revisions and autosaves return only **revisioned** meta keys (`wp_post_revision_meta_keys()`), not every `show_in_rest` key. This fixes Visual Revisions overwriting non-revisioned meta on restore.                                                                                                                                                                                                                                                       | Plugins that write meta onto revisions directly; add the keys with `wp_post_revision_meta_keys` | [r64731](https://core.trac.wordpress.org/changeset/64731)                                                                                                                       |
| REST response data that isn't an array is served as returned: `_fields` leaves scalars and objects alone, links aren't added to non-`ArrayAccess` objects, and `rest_preload_api_request()` no longer casts preloaded data to an array.                                                                                                                                                                                                                         | Endpoints returning objects or scalars; JS that read preloaded data as an array                 | [r64689](https://core.trac.wordpress.org/changeset/64689)                                                                                                                       |
| Sitemaps: a sub-type that isn't registered (or is private) returns **404**, and a sitemap filtered to an empty URL list returns an empty sitemap with **200** instead of an error.                                                                                                                                                                                                                                                                              | SEO plugins filtering `wp_sitemaps_*`; monitoring that expects the old codes                    | [r65043](https://core.trac.wordpress.org/changeset/65043), [r64792](https://core.trac.wordpress.org/changeset/64792)                                                            |
| Notes gain emoji **reactions**, stored as a new `reaction` comment type. Like `note`, it's excluded from `WP_Comment_Query` unless `type` is `all` or names it. Only the reaction's author can delete it.                                                                                                                                                                                                                                                       | Code that counts or exports all comment rows with direct SQL                                    | [r64999](https://core.trac.wordpress.org/changeset/64999), [r65222](https://core.trac.wordpress.org/changeset/65222)                                                            |
| `wp_enqueue_view_transitions_admin_css()` (7.0) is called from `admin-header.php` and is **no longer hooked** to `admin_enqueue_scripts`, so `remove_action()` on that hook stops working. The new `wp_print_view_transitions_render_blocking_link()` runs on `admin_head`.                                                                                                                                                                                     | Plugins that turned off admin view transitions                                                  | [r64691](https://core.trac.wordpress.org/changeset/64691)                                                                                                                       |
| Bundled root certificates updated (`composer/ca-bundle` 1.6.0; eMudhra roots removed after revocation).                                                                                                                                                                                                                                                                                                                                                         | Outbound HTTPS to hosts chained to eMudhra roots                                                | [r64671](https://core.trac.wordpress.org/changeset/64671), [7.1.4](https://wordpress.org/news/2026/10/wordpress-7-1-4/)                                                         |
| `@wordpress/components` 43: **Emotion removed** from styling and `StyleProvider`'s cross-document cache. Code that uses `@emotion/react`/`@emotion/styled` inside editor iframes must supply its own `CacheProvider`; Emotion is no longer supplied transitively, the `__experimentalView` `css` prop is a no-op, and `cx()` no longer merges Emotion styles. CSS-module class names now change whenever their CSS changes, so don't target hashed class names. | Editor plugins using Emotion or styling component internals                                     | [components changelog](https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/components/CHANGELOG.md); see `wp-admin-ui`                                                  |
| _(Beta 5–RC4)_ Plugins that **bundle** their own `@wordpress/components`, `ui`, `dataviews`, `admin-ui`, or `grid` can have their styles collide with core's copy. Update to components ≥ 44.0.0, ui ≥ 0.26.0, dataviews ≥ 22.0.0, admin-ui ≥ 3.1.0, grid ≥ 0.11.0, and rebuild with `@wordpress/build` ≥ 0.27.0. Plugins loading `wp-components` from core need nothing.                                                                                       | Plugins bundling `@wordpress/*` UI packages                                                     | [class-name dev note](https://make.wordpress.org/core/2026/11/16/update-bundled-wordpress-packages-and-wordpress-build-to-fix-css-module-class-name-collisions/)                |
| `@wordpress/block-editor` 19: `FontFamilyControl`, `FontAppearanceControl`, and the date-format, image-size, aspect-ratio, and text-shadow selectors moved to `@wordpress/ui`; their old `.components-*` inner classes are gone and popups are portaled. `ImageSizeControl`'s `onChangeImage` gets a popup event, so read the `slug` argument, not `event.target.value`.                                                                                        | Plugins with CSS overrides on those controls or reusing `ImageSizeControl`                      | [block-editor changelog](https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/block-editor/CHANGELOG.md)                                                                 |
| DataViews: action labels should omit trailing ellipses (menu items for `RenderModal` actions add one); `DataViews.BulkActionToolbar` renders nothing (bulk actions are built into table/grid).                                                                                                                                                                                                                                                                  | Custom DataViews screens                                                                        | [dataviews changelog](https://github.com/WordPress/gutenberg/blob/wp/7.2/packages/dataviews/CHANGELOG.md)                                                                       |
| Every `@wordpress/*` package released for 7.2 requires **Node ≥ 22.13.0** to build. `@wordpress/scripts` 37 is stricter, `^22.22.2 \|\| ^24.15.0 \|\| >=26`, and bundles webpack-dev-server 6 (SockJS and `devServer.proxy[].bypass` removed).                                                                                                                                                                                                                  | Plugin build pipelines and CI images; see `wp-client-repo-setup`                                | [gutenberg#84313](https://github.com/WordPress/gutenberg/pull/84313), [gutenberg#84674](https://github.com/WordPress/gutenberg/pull/84674)                                      |
| Abilities API output changes: `core/users-query` returns the registration date as `registered.site` / `registered.gmt`; `core/content-query` counts authors only through viewable post types, so pagination totals can differ; empty-object results encode as `{}`, not `[]`.                                                                                                                                                                                   | MCP/agent clients that parse these abilities                                                    | [r65002](https://core.trac.wordpress.org/changeset/65002), [r65045](https://core.trac.wordpress.org/changeset/65045), [r65072](https://core.trac.wordpress.org/changeset/65072) |

### Added at Beta 5–RC4

| Change                                                                                                                                                                                                                                                                                                                                                        | Who notices                                                         | Source                                                                                                                                                                                                  |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **`@wordpress/icons` renames**: `lockOutline` → `lock` (replacing the old `lock` drawing), `lockSmall` removed, the old `file` → `folder` and `file` redrawn as a single document. New `database`. No aliases, so imports fail at build and `wp.icons.lockSmall` is `undefined`.                                                                              | Editor plugins importing these icons                                | [gutenberg#85740](https://github.com/WordPress/gutenberg/pull/85740), [gutenberg#86526](https://github.com/WordPress/gutenberg/pull/86526)                                                              |
| REST comments: `status` is always an **array** in `$request['status']` and the `rest_comment_query` args. Revision meta with no revisioned keys is `[]`, not an object.                                                                                                                                                                                       | Code filtering `rest_comment_query` or reading `status` as a string | [REST dev note](https://make.wordpress.org/core/2026/11/17/rest-api-changes-in-wordpress-7-2/)                                                                                                          |
| Application passwords: `create_new_application_password()` / `update_application_password()` unslash their input, so the `wp_create_application_password` / `wp_update_application_password` hooks and email filters get **unslashed** data; callbacks that `wp_unslash()` again strip real backslashes. The created email is sent in the recipient's locale. | Hooks on application password events                                | [r65361](https://core.trac.wordpress.org/changeset/65361), [r65740](https://core.trac.wordpress.org/changeset/65740)                                                                                    |
| Appearance > **Add Theme** is restored at position 6 of `$submenu['themes.php']`; later core items shift by one.                                                                                                                                                                                                                                              | Code that edits that submenu by numeric index                       | [misc developer note](https://make.wordpress.org/core/2026/11/19/miscellaneous-developer-changes-in-wordpress-7-2/)                                                                                     |
| A `.git` **file** (worktree or submodule) now counts as a VCS checkout, so core, plugin, theme, and translation auto-updates stop. Override with `automatic_updates_is_vcs_checkout`.                                                                                                                                                                         | Sites deployed as git worktrees or submodules                       | [r65259](https://core.trac.wordpress.org/changeset/65259)                                                                                                                                               |
| Editor Options and View menus use the `@wordpress/ui` `Menu`. Plugin items move under a **Panels** submenu; `.components-menu-item__button` selectors and e2e tests break. Old `MenuItem`-only props (`iconPosition`, `suffix`, `isDestructive`) have no effect on `PluginMoreMenuItem`.                                                                      | E2E tests and CSS targeting editor menus                            | [Menu dev note](https://make.wordpress.org/core/2026/11/11/editor-the-options-and-view-menus-now-use-the-new-menu-component/)                                                                           |
| Paragraph blocks use `editableRoot`: key, input, and composition events fire on the canvas, and `editor.BlockListBlock` `wrapperProps` handlers get a pseudo-SyntheticEvent.                                                                                                                                                                                  | Plugins filtering `editor.BlockListBlock`                           | [misc editor note](https://make.wordpress.org/core/2026/11/18/miscellaneous-editor-changes-in-wordpress-7-2/)                                                                                           |
| Unattached Image blocks are attached to the post on a manual save (off when attachment pages are enabled; `autoAttachMediaEnabled` editor setting).                                                                                                                                                                                                           | Media-library organizers, attachment exporters                      | [media dev note](https://make.wordpress.org/core/2026/11/17/media-changes-in-wordpress-7-2/)                                                                                                            |
| jQuery Form 4.3.0 → 4.4.0: JSON responses are parsed only with `JSON.parse()` (single-quoted or unquoted-key JSON fails), and `target` only inserts string responses.                                                                                                                                                                                         | Plugins enqueuing `jquery-form` (`ajaxForm`, `ajaxSubmit`)          | [r65541](https://core.trac.wordpress.org/changeset/65541), [r65694](https://core.trac.wordpress.org/changeset/65694)                                                                                    |
| Abilities API input handling: `WP_Ability::prepare_input()` validates then sanitizes (numbers become floats in PHP calls too); a sanitization failure is `ability_invalid_input` (400); call `prepare_input()` before a direct `check_permissions()`; `sanitize_input_for_ability()` deprecated; registering without a `category` fails.                      | Code registering or invoking abilities                              | [Abilities dev note](https://make.wordpress.org/core/2026/11/19/abilities-api-updates-in-wordpress-7-2/)                                                                                                |
| Entity fields registry closes after `wp_entity_fields_api_init` first fires; a manual `do_action( 'wp_entity_fields_api_init' )` no longer reopens it. The core `parent` field registers only for hierarchical types with `page-attributes`.                                                                                                                  | Plugins registering entity fields late                              | [r65782](https://core.trac.wordpress.org/changeset/65782), [gutenberg#85679](https://github.com/WordPress/gutenberg/pull/85679)                                                                         |
| `wp_is_cross_origin_isolated_request()` is true only when `wp_send_document_isolation_policy_header()` sent the header; a plugin's own `Document-Isolation-Policy` header no longer counts.                                                                                                                                                                   | Page builders that send their own isolation header                  | [r65532](https://core.trac.wordpress.org/changeset/65532)                                                                                                                                               |
| `@wordpress/ui` `Menu` / `Popover` no longer close on presses inside same-origin iframes unless the parent forwards `pointerdown`/`mousedown`/`click` to the `<iframe>`. `ResizableBox` resets a dimension missing from `size` to `auto` after a resize.                                                                                                      | Plugins rendering their own iframes next to `@wordpress/ui` popups  | [gutenberg#85263](https://github.com/WordPress/gutenberg/pull/85263), [gutenberg#83754](https://github.com/WordPress/gutenberg/pull/83754)                                                              |
| Updates badge counts each translation update (`wp_get_update_data()['counts']['translations']`), not a flat 1. Default editor styles moved into `get_default_block_editor_settings()`; `default-editor-styles*.css` files removed.                                                                                                                            | Dashboards reading update counts; code loading those CSS files      | [r65851](https://core.trac.wordpress.org/changeset/65851), [r65749](https://core.trac.wordpress.org/changeset/65749)                                                                                    |
| Bundled libraries: PHPMailer 7.2.0, getID3 1.9.28 (audio `involved_people_list` keeps only the first pair), Requests 2.0.21, sodium_compat 1.24.2. PHP 8.6 is supported; `.ttf` may report `font/ttf`.                                                                                                                                                        | Mail and audio-metadata code; PHP 8.6 testers                       | [r65457](https://core.trac.wordpress.org/changeset/65457), [r65437](https://core.trac.wordpress.org/changeset/65437), [PHP 8.6 note](https://make.wordpress.org/core/2026/11/23/wordpress-and-php-8-6/) |

Not changed in 7.2, despite earlier expectations: minimum PHP stays **7.4**, minimum MySQL **5.5.5** (8.4 is now recommended), and core still bundles **React 18.3.1** (React 19 did not land).

---

## 10. Post editor document sidebar is DataForm; `PluginPostExcerpt` fills don't render

**Severity: high for editor plugins that fill the excerpt panel.** _(Beta 2–4)_ The Gutenberg `wp/7.2` branch, pinned in core by [r64796](https://core.trac.wordpress.org/changeset/64796) and [r65225](https://core.trac.wordpress.org/changeset/65225). Gutenberg PRs: [#85081](https://github.com/WordPress/gutenberg/pull/85081) (stabilized), [#84700](https://github.com/WordPress/gutenberg/pull/84700) (fields from the server), [#84660](https://github.com/WordPress/gutenberg/pull/84660) (actions from the server). Tracking: [gutenberg#82770](https://github.com/WordPress/gutenberg/issues/82770).

**What changed.**

The "Editor Inspector: Use DataForm" experiment is now the default for every post type, in the post editor and the site editor ([dev note](https://make.wordpress.org/core/2026/11/24/the-editor-inspector-is-now-built-with-dataform/)). The document sidebar renders `DataFormPostSummary`, which builds its fields from the server's entity-fields registry (`@wordpress/core-fields`), instead of the old `PostSummary`. The new summary still renders the `PluginPostStatusInfo` slot, and `PluginDocumentSettingPanel` still renders below it; `removeEditorPanel` and the `editor.PostFeaturedImage`, `editor.PostFeaturedImage.imageSize` (restored at RC1), and `editor.MediaUpload` filters still work. **Nothing renders the `PluginPostExcerpt` slot any more**; the dev note confirms it "is not rendered anymore". At RC4 the old `PostSummary` and `PostExcerptPanel` components still exist in the package but are not mounted (Gutenberg's plan to delete them before RC1 didn't happen). CSS aimed at the old panel classes no longer applies, and empty-value placeholders read "(no excerpt)", "(no author)" in lowercase.

Related changes in the same leg:

- Every post action comes from `/wp/v2/entity-actions` (the `@wordpress/core-actions` script modules). "Set as homepage" / "Set as posts page" moved there and can be removed with `wp_unregister_entity_actions()`.
- `registerEntityAction`, `unregisterEntityAction`, `registerEntityField`, and `unregisterEntityField` (Gutenberg plugin only) warn and **do nothing**. Register in PHP on `wp_entity_actions_api_init` / `wp_entity_fields_api_init` with a script module ([new-apis.md](new-apis.md#entity-fields-and-actions-registries)).
- `@wordpress/fields` dropped its post actions and most of its field exports (`titleField`, `slugField`, `statusField`, …), which moved to `@wordpress/core-fields` / `@wordpress/core-actions`. The editor stylesheet no longer includes the `@wordpress/fields` styles. A plugin that renders `MediaEdit` must load `@wordpress/fields/build-style/style.css` itself.

**Why code breaks.** A `<PluginPostExcerpt>` fill (custom excerpt help text, character counters, AI excerpt buttons) silently disappears; there's no warning. Plugins that bundle `@wordpress/fields` and import the removed exports fail at build time once they update the package.

```bash
grep -rnE "PluginPostExcerpt|__experimentalPluginPostExcerpt" --include="*.js" --include="*.jsx" --include="*.ts" --include="*.tsx" .
grep -rnE "(un)?registerEntity(Action|Field)\b" --include="*.js" --include="*.jsx" --include="*.ts" --include="*.tsx" .
grep -rnE "from ['\"]@wordpress/fields['\"]" --include="*.js" --include="*.jsx" --include="*.ts" --include="*.tsx" .
```

**Fix.** Move excerpt add-ons into a `PluginDocumentSettingPanel` or `PluginPostStatusInfo` fill, or into a server-registered field (`wp_register_entity_fields()`) with a script module for its `Edit` component, added to the form through `get_entity_view_config_posttype_{name}`. Confirmed unchanged at RC4.

---

## 11. Security hardening released as 7.1.4 (and "Beta 3")

**Severity: low for well-behaved code.** 7.2 Beta 3 had no announcement of its own; it shipped on 28 October with the [7.1.4 security release](https://wordpress.org/news/2026/10/wordpress-7-1-4/), and 7.2 carries the same fixes. Most of them only add output escaping. The ones that change behavior code may rely on:

- Interactivity API bindings on `<object>` (see §3).
- Notes: updating or deleting a note requires edit access to its post ([r64875](https://core.trac.wordpress.org/changeset/64875)).
- Customizer changesets can no longer be discovered by unauthenticated users.
- User logins and the email column of privacy-request list tables are now escaped on output.

The same fixes were backported to 4.7+ branches, so these are not 7.2-only behavior.

_(Beta 5–RC4)_ **7.1.5** (18 November) shipped alongside 7.2 RC2 with another set ([announcement](https://wordpress.org/news/2026/11/wordpress-7-1-5-release/), r65567–r65581). Behavior that code may rely on:

- `rest_api_loaded()` ignores `?rest_route=` when `WP_ADMIN` is defined, so `/wp-admin/…?rest_route=` no longer serves REST ([r65577](https://core.trac.wordpress.org/changeset/65577)).
- REST posts and templates reject an `author` who is not a member of the site (multisite); REST comments check `moderate_comments` plus membership to change `author` ([r65581](https://core.trac.wordpress.org/changeset/65581), [r65570](https://core.trac.wordpress.org/changeset/65570)).
- `WP_Meta_Query` turns any `relation` other than `OR` into `AND`, including nested clauses; new `WP_Meta_Query::sanitize_relation()` ([r65574](https://core.trac.wordpress.org/changeset/65574)).
- `WP_Query` prepares `p`, `page_id`, `menu_order`, and `m`; an array passed there now queries for 0 instead of dropping the condition ([r65576](https://core.trac.wordpress.org/changeset/65576)).
- XML-RPC handles one pingback per request; `wp.getComments` hides unreadable comments and blanks author email/IP for non-moderators.
- The oEmbed proxy strips `scripts` unless an embed handler produced the response.

```bash
grep -rnE "rest_route=" --include="*.php" --include="*.js" .
grep -rnE "['\"](p|page_id)['\"]\s*=>\s*(array|\[)" --include="*.php" .
```

---

## 12. Media uploads go through the REST API in the browser

**Severity: high for plugins that hook uploads.** _(Beta 5–RC4)_ [Media dev note](https://make.wordpress.org/core/2026/11/17/media-changes-in-wordpress-7-2/); [r65532](https://core.trac.wordpress.org/changeset/65532), [r65356](https://core.trac.wordpress.org/changeset/65356).

**What changed.** In Chromium 137+, the Media Library grid, `media-new.php`, and every `wp.media` frame process images client-side and upload through `/wp/v2/media`, then `/sideload` and `/finalize` for sub-sizes. Only JPEG, PNG, GIF, WebP, AVIF, and HEIC/HEIF take this path; other types, and other browsers, still use `async-upload.php`. Animated GIF/WebP sub-sizes stay animated on the client path.

**Why code breaks.**

- Upload handlers that check `$_POST['action'] === 'upload-attachment'` or `DOING_AJAX` don't see these uploads. `_wpnonce` and `post_id` aren't forwarded (the parent arrives as `post`).
- Sub-sizes pass through `wp_handle_sideload_prefilter`, not `wp_handle_upload_prefilter`.
- On multisite, every sub-size counts against the site's upload quota.
- `plupload_default_params` customizations don't apply on the client path.

```bash
grep -rnE "upload-attachment|async-upload\.php|plupload_default_params|wp_handle_upload_prefilter" --include="*.php" --include="*.js" .
grep -rnE "DOING_AJAX|wp_doing_ajax\(" --include="*.php" .   # then check for upload handling
```

**Fix.** Move upload logic to hooks both paths fire: the `wp_handle_upload` filter (it runs for uploads and sideloads; check its `$context` argument), both `wp_handle_upload_prefilter` and `wp_handle_sideload_prefilter`, `add_attachment`, `wp_generate_attachment_metadata`, or the REST `rest_insert_attachment` / `rest_after_insert_attachment` actions. Test uploads in Chrome; Firefox and Safari still take the old path. Use `isClientSideSupportedFormat()` from `@wordpress/upload-media` to check a type in JS.
