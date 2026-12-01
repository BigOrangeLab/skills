---
name: wp-7-2-upgrade
description: "Use when preparing a WordPress plugin, theme, or site codebase for WordPress 7.2 (due 8 December 2026) — retired script/style concatenation and the 410 load-scripts.php, wp_kses() rebuilt on the HTML API, SVG admin menu and toolbar icons (144 mapped Dashicons, including admin-generic), the DataForm post sidebar that drops PluginPostExcerpt, client-side REST media uploads, removed Interactivity API directives, @wordpress/icons renames, WP_DEBUG on by default for local environments — and for finding existing plugins, custom code, theme CSS, server config, and build tooling that 7.2 features can replace or improve (core /random/ URLs, entity fields and actions registries, data-wp-html, Abilities required_capabilities, text-shadow and background-clip block supports, registered admin icons). Note: the Secrets API was pulled from 7.2."
compatibility: "WordPress 7.2 pre-release, verified against 7.2 RC4 (1 December 2026; Gutenberg wp/7.2@423bdf3, which is 24.3 plus backports from 24.4–24.6). Final release is scheduled for 8 December 2026; recheck at release. Targets plugins, themes, block themes, mu-plugins, and full site repos. Builds on wp-7-1-upgrade for sites still on 7.0 or earlier."
license: MIT
metadata:
    author: georgestephanis
    version: "1.2"
    written: "2026-10-22"
    updated: "2026-12-01"
    written_against:
        wordpress: "7.2-RC4"
        gutenberg: "wp/7.2@423bdf3"
---

# WordPress 7.2 Upgrade Preparation

## When to use

Use this skill when a codebase needs to be checked against, or readied for, WordPress 7.2 before or shortly after it ships. Typical triggers:

- A client site or product will move to 7.2 and needs a compatibility pass ahead of the release.
- A plugin or theme touches script/style loading, `wp_kses()`, the admin menu or toolbar, the post editor sidebar, media uploads, the Interactivity API, or editor icons.
- Server, CDN, or WAF config mentions `load-scripts.php` or `load-styles.php`.
- A 7.2 beta or RC broke something, or deprecation notices appeared after upgrading.
- You want to adopt a 7.2 API deliberately (entity fields/actions, `data-wp-html`, Abilities permissions).

Do NOT use this skill as a general security or standards review — use `wp-client-repo-review`. For the 7.0 → 7.1 leg (always-iframed editor, jQuery UI 1.14.2, list-table row headers), use `wp-7-1-upgrade` first.

**7.2 is not released yet, but it is in RC.** Every item in the references carries a status: **in the RC** (committed and in the 7.2 RC4 build; items marked _(Beta 2–4)_ or _(Beta 5–RC4)_ landed after Beta 1), **reverted** (was in a beta, removed before RC4), or **Not in 7.2**. Only RC items are actionable. Code written against an earlier beta may need to be undone for the reverted items.

## Inputs required

- The repository root and its shape: plugin, theme, block theme, mu-plugin, site, or mixed.
- The WordPress version being upgraded **from**. From 7.1 this skill covers the whole leg; from 7.0 or earlier, run `wp-7-1-upgrade` first.
- Server, proxy, CDN, or WAF configuration that ships with the repo (`.htaccess`, nginx/Apache snippets, Cloudflare rules), if any.
- Whether the code ships editor or front-end JavaScript, Interactivity API directives, custom admin menu or toolbar styling, custom `wp_kses()` allowlists, or hooks into media uploads.
- The site's installed plugins (from `wp plugin list`, the repo's `wp-content/plugins/`, or a `PLUGINS.md`), for the opportunities pass.
- Whether a staging environment running the latest 7.2 RC is available (`wp core update --version=7.2-RC4`, or the WordPress Beta Tester plugin).

## Procedure

Steps 1–4 are compatibility (things that break); step 5 is opportunities (things the site could replace or improve). Do both on every pass.

1. **Run the deterministic scan first.**

    ```bash
    ./scripts/audit-wp-72.sh /path/to/repo
    ```

    It greps for every mechanically detectable 7.2 risk and prints findings by severity, each pointing to the reference section with the fix. It also scans server config files, not only code. Treat it as the worklist, not the whole story.

2. **Triage the blocking changes** (in the RC, no shim):
    - **Script/style concatenation is gone.** `load-scripts.php` and `load-styles.php` now answer **410 Gone**. `CONCATENATE_SCRIPTS` is ignored; the `print_head_scripts`, `print_footer_scripts`, `print_admin_styles`, and `print_late_styles` filters still fire but their return values are ignored. Server rules, CDN purges, or security plugins that special-case those URLs need updating.
    - **Interactivity API removals.** `data-wp-ignore` is gone. Two-hyphen unique IDs (`data-wp-on--click--id`) are no longer recognized; use three (`data-wp-on--click---id`). `!` on a function value no longer works. `data-wp-bind--on*` is stripped from server output, and bindings on `<object>` are limited to safe attributes.
    - **`PluginPostExcerpt` fills no longer render.** The post and site editor inspectors are DataForms built from server-registered entity fields; the JS `registerEntityAction`/`registerEntityField` are no-ops. Move excerpt add-ons to `PluginDocumentSettingPanel`/`PluginPostStatusInfo` or a PHP-registered field.
    - **`@wordpress/icons` renames** _(Beta 5–RC4)_: `lockOutline` → `lock`, `lockSmall` removed, `file` → `folder`. Bundled builds fail to import; `wp.icons.lockSmall` is `undefined` at runtime.
    - **`InspectorControls` `__experimentalGroup`** is removed (controls fall into the default group), and the `as` prop of `PluginMoreMenuItem`, `PluginSidebarMoreMenuItem`, and `PluginPreviewMenuItem` is ignored.
    - **"Howdy" moved.** The toolbar's `my-account` node title no longer contains "Howdy"; it moved into the `user-actions` dropdown. String replacements on the old title silently stop working.

    Detail, detection, and fixes: [references/breaking-changes.md](references/breaking-changes.md).

3. **Triage the silent behavior changes** — they don't error, which is why they reach production:
    - **`wp_kses()` runs on the HTML API by default** (still so at RC4). Output markup is normalized and attribute order can change, `<script>`/`<style>` contents are dropped even when allowlisted, malformed SVG/MathML/comments are rejected, and block delimiters are reserialized. `pre_kses` still runs. A `wp_kses_force_legacy_parser` opt-out exists as a stopgap.
    - **Media uploads are client-side** _(Beta 5–RC4 dev note)_ in Chromium 137+: the Media Library, `media-new.php`, and `wp.media` frames upload through `/wp/v2/media` instead of `async-upload.php`. Code that checks `$_POST['action'] === 'upload-attachment'`, `DOING_AJAX`, or hooks only `wp_handle_upload_prefilter` misses those uploads.
    - **Admin menu and toolbar icons are inline SVG**, not the Dashicons font, for core items **and for any plugin menu icon whose Dashicon is in the 144-icon mapping** (`admin-generic`, `cart`, `database`, `chart-bar`, `shield`, `store`, …). Color and hide rules on `::before` stop applying. Core toolbar node titles no longer contain an empty `.ab-icon` span, and At a Glance rows use SVG.
    - **`WP_DEBUG` defaults to `true`** when `WP_ENVIRONMENT_TYPE` is `local` (and `WP_DEBUG` isn't defined) — notices now print on page loads on most local dev setups. Core already hides them for REST, Ajax, XML-RPC, and JSON requests; hand-rolled JSON endpoints are still exposed.
    - **New `/random/` URLs and a public `random` query var.** The redirect runs on `template_redirect` at priority 100, and `pre_get_posts` customizations apply to it.
    - **Also:** REST comment `status` is always an array, application-password hooks receive unslashed data, a `.git` _file_ (worktree/submodule) now disables auto-updates, Appearance > Add Theme is back in the menu (later submenu indexes shift), sitemap XSL removal and 404/200 codes, `NO_BACKSLASH_ESCAPES` stripped, REST revisions limited to revisioned meta, `@wordpress/icons` stroke-based (recolor with `color`, not `fill`), `@wordpress/components` without Emotion, and Node ≥ 22.13 for the 7.2 `@wordpress/*` packages.
    - **Reverted before RC:** the Dashboard "On This Day" section and the separate Recent Comments widget (r65732), and the Secrets API (r65538). Undo any beta-era code written for them.

    Same reference: [references/breaking-changes.md](references/breaking-changes.md).

4. **Verify what a grep can't reach** on a 7.2 RC site: admin screens load their scripts and styles (watch the Network panel for 410s); the login → dashboard → editor path works; custom admin menu and toolbar icons render and recolor with the admin color scheme; post-editor sidebar add-ons still appear; a media upload through the Media Library (in Chrome) triggers the code's upload hooks; sanitized user content (comments, custom fields, form builders) round-trips unchanged through `wp_kses()`; Interactivity blocks hydrate and their events fire; `/random/` and any custom `random` routes behave as intended.

5. **Run the opportunities pass — always, not only when asked.** Upgrading is the cheapest moment to retire code, so look for existing site functionality that 7.2 can replace or improve:
    - **Inventory** the plugin list (`wp plugin list`, `wp-content/plugins/`, or `PLUGINS.md`), custom code, theme CSS, server config, and build tooling. The scan's `ADOPT` section covers the greppable part.
    - **Match** each item against [references/adoption-opportunities.md](references/adoption-opportunities.md), which pairs what a site already has with the 7.2 replacement and says when the existing solution is still better. Typical hits: a random-post plugin → core `/random/` URLs; custom DataViews JS → server-side entity fields/actions; `innerHTML` in Interactivity stores → `data-wp-html`; text-shadow and gradient-text CSS → block supports; capability-only ability checks → `required_capabilities`; bundled `@wordpress/components` → core's `wp-components`; concatenation constants and loader rules → delete.
    - **Recommend, don't apply.** Only suggest a change that deletes code, drops a plugin, or closes a real gap, with benefit, effort, and risk. Don't recommend anything that didn't ship: plaintext API keys stay as they are, because the Secrets API was pulled from 7.2.

    Signatures and examples: [references/new-apis.md](references/new-apis.md). For a site jumping from 7.0 or earlier, also run the adoption step of `wp-7-1-upgrade`.

6. **Record the outcome in two parts.** _Must fix_: compatibility items, each marked verified on a 7.2 build or reasoned statically, plus anything that depended on a reverted or not-shipped item. _Opportunities_: the optional table from the adoption reference's report template. Keep them in separate PRs.

Sources, status of each item, and the release schedule: [references/sources.md](references/sources.md).

## Verification

- `scripts/audit-wp-72.sh` runs clean, or every remaining hit is annotated with why it is safe.
- With the code active on a 7.2 RC: no 410 responses in the browser Network panel on admin screens or the login screen, and no PHP notices or `_deprecated_*` messages in `debug.log` during a normal admin session.
- Admin menu and toolbar items added by the code show their icons, and the icons follow the admin color scheme.
- Uploads made through the Media Library in a Chromium browser go through the code's upload handling (or the code has been moved to hooks the REST path fires).
- Representative content sanitized by the code produces the expected HTML under the new `wp_kses()`, checked without `wp_kses_force_legacy_parser`.
- Interactivity API blocks hydrate, their directives run, and no development-mode warnings appear in the console.
- If the repo pins WordPress or declares "Tested up to", it is only bumped to 7.2 after the checks above pass on a 7.2 build.
- The report has an Opportunities section, even if it says "none worth doing", and every recommendation in it names what it replaces, the benefit, and the risk.

## Failure modes

- **Following the Secrets API dev note.** "The Secrets API in WordPress 7.2" (11 November) was overtaken: the API was reverted on 17 November (r65538). Code that calls `wp_set_secret()` must be guarded with `function_exists()` and work without it.
- **Keeping beta-era dashboard changes.** Code updated for the `dashboard_recent_comments` widget or "On This Day" now targets things that don't exist; Recent Comments is back in `dashboard_activity`.
- **Treating not-shipped items as shipped.** Description List block, stable Table of Contents block, Sudo mode, `default_role` hardening, SameSite cookies, React 19, and the Secrets API are not in 7.2. Mētis is a separate flagship theme, not bundled; Ipsum is the default.
- **Shipping `wp_kses_force_legacy_parser` as the fix.** It hides the difference instead of resolving it, and core calls it a stopgap. Use it only to bisect, then fix the input or the allowlist.
- **Filtering the legacy parser at the default priority.** Core adds `__return_false` at priority 10; a plugin's `__return_true` at 10 only wins if it is added later. Use a later priority when bisecting.
- **Restoring concatenation.** There is no supported way back; `CONCATENATE_SCRIPTS` is no longer read. Fix whatever relied on the combined URLs.
- **Assuming only core menu icons changed.** 144 Dashicons map to SVG wherever they're used as a menu icon, including the very common `dashicons-admin-generic`. Check each with `get_admin_icon_name_for_dashicon()` rather than assuming.
- **Trusting a Beta 4 pass.** The 45 newly mapped icons, the `@wordpress/icons` renames, client-side media uploads, the Secrets API revert, and the dashboard revert all landed after Beta 4. Rerun the scan and the checks.
- **Recommending a replacement without checking what the existing solution does.** A random-post plugin with weighting, or a white-label suite, does more than the 7.2 feature. Read the "Worth it when" column before suggesting removal.
- **Bundling adoption into a compatibility fix.** Optional changes slow review of the must-fix ones and are harder to roll back. Ship them separately.
- **Testing uploads in Firefox or Safari only.** The client-side media path is Chromium 137+; other browsers still use `async-upload.php`, so legacy hooks appear to work.

## Escalation

Ask for user input when:

- Server, CDN, or WAF configuration that references `load-scripts.php`/`load-styles.php` is managed outside the repo (host panel, Cloudflare dashboard).
- Content sanitized by `wp_kses()` changes in a way that is visible to site visitors, and deciding between fixing stored content and loosening an allowlist is an editorial call.
- A third-party plugin breaks on the 7.2 RC and has no fixed release — pinning WordPress, patching the vendor, or replacing the plugin is a business decision.
- The site already uses `/random/` (or a `random` query arg) for its own feature and must decide whether to disable core's via `wp_enable_random_content_redirect`.
- The site is deployed as a git worktree or submodule and relied on automatic updates; re-enabling them via `automatic_updates_is_vcs_checkout` is an ops decision.
- The work was planned around the Secrets API or another item that didn't ship; confirm whether to wait for 7.3 or build without it.
