# WordPress 7.2 — Adoption Opportunities

The other references answer "what breaks". This one answers **"what can this site stop doing itself, or do better, on 7.2?"** It maps things a site already has — plugins, custom code, theme CSS, server config, build tooling — to the 7.2 API or tool that can replace or improve them.

Every recommendation here is optional. Make one only when it deletes code, drops a plugin, removes a maintenance burden, or closes a real gap, and only once the site is committed to 7.2 (or the code is guarded for 7.1). API details are in [new-apis.md](new-apis.md).

## How to run the pass

1. **Inventory what the site does today.** The scan's `ADOPT` section (on by default in `scripts/audit-wp-72.sh`) covers custom code and CSS. For plugins, list them: `wp plugin list --fields=name,status,version` on the site, or the `wp-content/plugins/` directory names in the repo, or `PLUGINS.md` if the repo keeps one (see `wp-plugin-version-check`).
2. **Match each item against the tables below.** Read the "Worth it when" column before recommending anything; most rows have a case where the existing solution is better.
3. **Report opportunities separately from must-fix items**, using the template at the end. Never mix an optional adoption into a compatibility fix's PR.

## Plugins core can now replace or shrink

| If the site has…                                                           | 7.2 option                                                                                               | Worth it when / caveats                                                                                                                                                                                                                         |
| -------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A "random post" / "surprise me" plugin or custom random-redirect code      | Core `/random/`, `/random/{taxonomy}/{term}/`, `/random/{author-base}/{author}/`, `/random/{post-type}/` | The plugin only redirects to a random post. Keep it if it renders random posts in a widget/block, weights results, or excludes posts by rules core's `pre_get_posts`-based selection can't express. Opt post types in or out with `randomable`. |
| A block-styling plugin used mainly for text shadows or gradient text       | `typography.textShadow` and `background.backgroundClip: text` block supports with `theme.json` presets   | The plugin is used for those two effects. Existing content keeps the plugin's classes, so plan a content migration or keep the plugin's CSS.                                                                                                    |
| A plugin that adds custom columns, filters, or quick actions to post lists | Entity fields and actions registries (`wp_register_entity_fields()`, `wp_register_entity_actions()`)     | The screens are DataViews (Site Editor pages, templates, and other DataViews lists). Classic `edit.php` list tables do not read the registry — keep `manage_{post_type}_posts_columns` code for those.                                          |
| Custom-icon or admin white-label plugins that only swap menu/toolbar icons | Registered icons (`wp_register_icon()`) passed to `add_menu_page()`, `menu_icon`, and toolbar `icon`     | The goal is your own SVG icons that follow the admin color scheme. Full white-label suites do much more; don't replace them for this alone.                                                                                                     |
| An MCP/agent bridge plugin or custom REST endpoints built for AI tools     | Abilities API with `required_capabilities`, plus `show_in_abilities` on post types and settings          | The site wants agents to read content, users, or settings through one permission-checked surface. The core abilities are read-only; writes still need your own abilities.                                                                       |

## Custom code that core now handles

| If the code…                                                                                | 7.2 option                                                                                          | Worth it when / caveats                                                                                                                                  |
| ------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Adds fields to the block editor sidebar with `PluginDocumentSettingPanel` + `useEntityProp` | A server-registered entity field with an `Edit` component in a script module                        | The field should appear in the inspector and in DataViews lists with one definition. Keep the panel for UI that isn't a field (buttons, help, previews). |
| Builds DataViews field or action definitions in JS                                          | `wp_register_entity_fields()` / `wp_register_entity_actions()` (the JS registration is a no-op now) | Always — the JS path no longer works.                                                                                                                    |
| Sets `element.innerHTML` from an Interactivity store or `data-wp-watch`                     | `data-wp-html` with `asDangerousHTML()` / `wp_interactivity_as_dangerous_html()`                    | The HTML is trusted and sanitized. It also server-renders, so the first paint has the content.                                                           |
| Writes a `permission_callback` on an ability that only checks capabilities                  | `required_capabilities`                                                                             | The check is a plain capability list.                                                                                                                    |
| Caches or approximates `wp_count_posts()` / `wp_count_attachments()` on large sites         | `pre_wp_count_posts` / `pre_wp_count_attachments` filters                                           | The site already maintains a precomputed count; the filters let core use it everywhere.                                                                  |
| Echoes XML namespaces in `rss2_ns` / `atom_ns`                                              | `wp_feed_namespaces` filter                                                                         | Always cleaner; the echo approach still works.                                                                                                           |
| Wraps REST responses to stop `_fields`/`_embed`/link processing                             | `data_processing` option on `register_rest_route()`                                                 | The endpoint returns objects or scalars, or the processing is pure overhead.                                                                             |
| Stores multisite site settings with `update_blog_option()` and validates them by hand       | `register_site_meta()`                                                                              | The values should be registered, typed, and REST-visible.                                                                                                |
| Redirects `/.well-known/change-password` in server config or a plugin                       | `wp_change_password_url` filter                                                                     | The account screen is a WordPress URL. Remove the server rule afterwards.                                                                                |
| Shows a loading bar for Interactivity router navigations with its own state                 | `state.navigating` / `state.initiator` from `@wordpress/interactivity-router`                       | The site uses the core router.                                                                                                                           |
| Generates "related posts" or semantic search with an external embeddings call               | `wp_ai_client_embedding()` through the bundled PHP AI Client                                        | An AI provider is already configured for the site. Without one this does nothing; it's not a replacement for a hosted search service.                    |
| Uses `_truncate_post_slug()`                                                                | `wp_truncate_slug()`                                                                                | Always (the old one is deprecated).                                                                                                                      |

## Theme CSS that `theme.json` can now own

| If the theme has…                                                               | 7.2 option                                                                                                     | Worth it when / caveats                                                                                                             |
| ------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| `text-shadow` rules on headings or paragraphs                                   | `settings.typography.textShadowPresets` + `styles.blocks.core/heading.typography.textShadow`                   | Editors should be able to pick or remove the effect per block.                                                                      |
| Gradient text via `background-clip: text`                                       | `background.backgroundClip: "text"` with a gradient                                                            | The effect is applied to blocks, not decorative pseudo-elements.                                                                    |
| Media-query CSS for sticky or fixed headers                                     | Responsive `position` block support                                                                            | The header is a block (Group/Template Part).                                                                                        |
| CSS targeting core block classes for backgrounds, borders, shadows, link colors | The supports core blocks gained in 7.2, set in `styles.blocks`                                                 | It removes selectors that break when block markup changes. Check the block actually gained the support.                             |
| Custom blocks with hand-rolled hover/focus/responsive style controls            | `group="style-state"` controls, `getStyleForState()` / `setStyleForState()`, `wp_get_viewport_media_queries()` | The block is being touched anyway; the result matches core blocks' state UI.                                                        |
| Custom admin CSS recoloring menu icons                                          | SVG icons inherit `currentColor`; pass icon colors to `wp_admin_css_color()` for custom schemes                | Required anyway for mapped icons (see [breaking-changes.md §5](breaking-changes.md#5-admin-menu-and-toolbar-icons-are-inline-svg)). |

## Server and hosting

| If the site has…                                                             | 7.2 option                                                                 | Worth it when / caveats                                                                                                             |
| ---------------------------------------------------------------------------- | -------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| Rules, caching, or WAF exceptions for `load-scripts.php` / `load-styles.php` | Delete them                                                                | Always once on 7.2; those URLs only return 410.                                                                                     |
| `CONCATENATE_SCRIPTS` / `COMPRESS_*` / `ENFORCE_GZIP` in `wp-config.php`     | Delete them; serve the admin over HTTP/2 or HTTP/3 with origin compression | Always once on 7.2. Individual asset requests are cheap on HTTP/2+; on HTTP/1.1 the admin will feel slower.                         |
| Heavy server CPU from image sub-size generation on upload                    | Client-side media processing (Chromium 137+), on by default                | Most editors use Chrome or Edge. It doesn't compress or convert like an optimization plugin; it moves sub-size work to the browser. |
| PHP below 8.4 on the host                                                    | 7.2 supports PHP 8.6; MySQL 8.4 is now the recommended version             | The host offers it and the plugin stack passes a PHP compatibility scan (see `wp-client-repo-setup`).                               |
| A git worktree or submodule deploy that expects core auto-updates            | Decide explicitly with `automatic_updates_is_vcs_checkout`                 | Auto-updates now stop for these sites; choose deploy-driven updates or re-enable them.                                              |

## Build and development tooling

| If the repo has…                                                                 | 7.2 option                                                                                                                   | Worth it when / caveats                                                                                                             |
| -------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| Bundled copies of `@wordpress/components`, `ui`, `dataviews`, `admin-ui`, `grid` | Load `wp-components` (etc.) from core via `@wordpress/dependency-extraction-webpack-plugin`, or update to the fixed versions | Externals are smaller and can't collide with core's styles. Bundle only packages core doesn't ship as scripts.                      |
| `@wordpress/scripts` < 37 or Node < 22.22                                        | `@wordpress/scripts` 37 with Node 24 LTS in CI                                                                               | The plugin builds against the 7.2 packages. Check custom `devServer.proxy` `bypass` options and SockJS use (webpack-dev-server 6).  |
| Custom CSS-modules build config                                                  | `@wordpress/build` ≥ 0.27.0                                                                                                  | Class names become content-hashed, so two plugin versions on a site can't collide.                                                  |
| A Docker-based local stack only used to test WordPress versions                  | `wp-playground` / `playground-dev-env` or `cove` skills for disposable 7.2 RC sites                                          | Testing a plugin or theme against several WordPress versions; keep Docker when the site needs real services (Redis, Elasticsearch). |
| `WP_ENVIRONMENT_TYPE` = `local` with no `WP_DEBUG` set                           | Rely on the new local default and route notices to `debug.log` with `WP_DEBUG_LOG`                                           | Developers want notices surfaced; define `WP_DEBUG_DISPLAY` `false` if on-page notices break visual tests.                          |

## Not yet — don't recommend

- **Secrets API**: pulled from 7.2. Keep existing credential storage.
- **React 19**, **Description List block**, stable **Table of Contents block**, **Sudo mode**, **SameSite cookies**: not in 7.2.
- **Mētis**: a separate flagship theme, not bundled. Ipsum is the 7.2 default theme; recommend it only as a starting point for new sites, not a switch for existing ones.

## Report template

```markdown
## WordPress 7.2 — Opportunities (optional)

| Area    | Today                             | 7.2 option         | Benefit               | Effort | Risk / prerequisite                 |
| ------- | --------------------------------- | ------------------ | --------------------- | ------ | ----------------------------------- |
| Plugins | "Random Post Redirect" plugin     | Core /random/ URLs | One fewer plugin      | S      | Check per-category links still work |
| Theme   | 14 text-shadow rules in style.css | textShadow presets | Editors can change it | M      | Existing content keeps old classes  |

Not recommended now: … (and why)
```

Effort: S (under an hour), M (a day), L (more). List the prerequisite whenever an item only makes sense after the site is on 7.2.
