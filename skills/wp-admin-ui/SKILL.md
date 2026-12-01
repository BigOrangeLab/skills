---
name: wp-admin-ui
description: "Use when building or extending WordPress admin screens: choosing between legacy PHP/CSS patterns and modern React/DataViews, applying admin color scheme variables, mounting React in wp-admin, and using the correct SCSS tokens."
compatibility: "WordPress 7.0 to 7.2 (checked against 7.2 RC4). Behavior that differs by version is labelled. PHP 7.4+ for legacy screens; Node.js and @wordpress/scripts build tooling required for React screens."
license: MIT
metadata:
    author: georgestephanis
    version: "1.4"
    written: "2026-12-01"
    written_against:
        wordpress: "7.2-RC4"
        wordpress-components: "43.0.0"
        wordpress-components-npm: "45.0.0"
---

# WordPress Admin UI

## When to use

Use this skill when:

- Building a new plugin settings page, custom admin screen, or wp-admin feature
- Extending or restyling an existing admin screen
- Migrating a legacy PHP/CSS admin page toward the React-based design system
- Debugging admin UI that breaks under color scheme changes or in RTL locales

Do NOT use for block editor or site editor UI — use `wp-block-development` or `wpds` for those. Do NOT use for front-end theme output.

## Inputs required

- What is being built: new screen, extension of existing screen, or migration
- Target WordPress version (determines which DataViews APIs and component features are available)
- Whether the screen is PHP-rendered only, React-driven, or mixed
- Whether the repo has an existing JS build pipeline (`@wordpress/scripts` or equivalent)

## Procedure

### 1. Choose the rendering approach

| Situation                                          | Use                                                    |
| -------------------------------------------------- | ------------------------------------------------------ |
| Simple settings form, no complex interactivity     | Legacy PHP + `.wrap` / `.form-table` patterns          |
| List, table, or grid of data objects               | React + `@wordpress/dataviews`                         |
| Complex interactive UI, wizard, or custom controls | React + `@wordpress/components`                        |
| Extending an existing legacy screen                | Match its approach; do not mix paradigms in one screen |

### 2a. Legacy PHP screen

Follow the canonical markup conventions so the screen feels native and notices inject correctly:

```html
<div class="wrap">
	<h1 class="wp-heading-inline">Screen Title</h1>
	<a href="#" class="page-title-action">Add New</a>
	<hr class="wp-header-end" />
	<!-- notices are injected here by WordPress -->
	<form method="post" action="options.php">
		<!-- Settings API fields -->
		<table class="form-table" role="presentation">
			...
		</table>
		<p class="submit">
			<button type="submit" class="button button-primary">
				Save Changes
			</button>
		</p>
	</form>
</div>
```

For full class and element reference, see [references/legacy-patterns.md](references/legacy-patterns.md).

### 2b. React screen

1. In the PHP page callback, output only an empty mount point inside `.wrap`:

    ```php
    echo '<div class="wrap"><div id="my-feature-root"></div></div>';
    ```

    Do not render content in PHP that React will replace — it causes hydration flashes and screen-reader regressions.

2. Enqueue the required script handles. Minimum set for most screens:
    - `wp-element` (React + `createRoot`)
    - `wp-components` + its style handle (delivers the WPDS look — see [references/components-version-notes.md](references/components-version-notes.md) for `@wordpress/components` behavior changes from 33.1.0 through 45.0.0, including the 40px control default, `ExternalLink`'s `rel` handling, React 19, and components deprecated for removal in WordPress 7.4)
    - `wp-i18n`
    - `wp-data` (if using the datastore)
    - `wp-dataviews` (if displaying list/table UI)

    > **Editor iframe:** On WP 7.1+ the post editor is always rendered inside an iframe. On 7.0 it is iframed only when every block is API v3; otherwise it is not. Styles enqueued via `admin_enqueue_scripts` do **not** reach an iframed editor. Use `enqueue_block_editor_assets` for CSS that must appear inside the editor. Settings pages and other non-editor screens are unaffected.

3. Mount with `createRoot` from `@wordpress/element`:

    ```js
    import { createRoot } from "@wordpress/element";
    import App from "./app";
    const node = document.getElementById("my-feature-root");
    if (node) {
    	createRoot(node).render(<App />);
    }
    ```

4. For list/table/grid UI, use `@wordpress/dataviews` instead of hand-rolling tables. Note: WP 7.0 changed the grouping API — use `groupBy` (object: `{ field, direction, labelVisibility }`) rather than the deprecated `groupByField` string. See [references/wp6-compat.md](references/wp6-compat.md) for migration notes.

    **WP 7.2 DataViews changes:** write action labels without a trailing ellipsis (menu items for `RenderModal` actions add one). `DataViews.BulkActionToolbar` renders nothing; table and grid layouts include bulk actions. The JS `registerEntityField` / `registerEntityAction` are no-ops; register fields and actions in PHP with `wp_register_entity_fields()` / `wp_register_entity_actions()` (see the `wp-7-2-upgrade` skill).

### 3. Apply color scheme–safe styles

**Always** use CSS custom properties for accent colors — never hardcode hex values:

```css
.my-button:focus {
	border-color: var(--wp-admin-theme-color, #3858e9);
	box-shadow: 0 0 0 var(--wp-admin-border-width-focus, 1.5px)
		var(--wp-admin-theme-color, #3858e9);
	outline: 2px solid transparent;
}
```

For the full set of exposed runtime CSS variables, see [references/css-variables.md](references/css-variables.md).

Your own CSS keeps working with these variables on every version. `Button` from `@wordpress/components` differs: core's copy (43.0.0 through WP 7.2) colors it from `--wp-components-color-accent`, falling back to `--wp-admin-theme-color`. A bundled copy at 45.0.0+ colors it from `--wpds-color-*` tokens. Where those tokens are loaded, set colors with `ThemeProvider`; overriding `--wp-components-color-*` or `--wp-admin-theme-color` on a wrapper no longer recolors the button.

For SCSS authored inside core (spacing, typography, radii, elevation), use the token variables from `src/wp-admin/css/colors/_tokens.scss`. Do not consume them as runtime `var()` — they compile to static values. See [references/design-tokens.md](references/design-tokens.md).

### 4. Icons

Prefer inline SVGs via `@wordpress/icons` in React UI. Do not use `dashicons` in new screens.

```jsx
import { plus } from "@wordpress/icons";
import { Icon } from "@wordpress/components";
<Icon icon={plus} />;
```

Admin menu and toolbar icons:

- **WP 7.2+:** 144 Dashicons (including `dashicons-admin-generic`) passed to `add_menu_page()` or `register_post_type()`'s `menu_icon` render as inline SVG. CSS on `.wp-menu-image::before` no longer matches them, and `.ab-icon::before` CSS aimed at core toolbar icons stops matching too. Third-party toolbar nodes are unchanged unless they pass `icon`. Target the `svg` and set `color` (the icons use `currentColor`). For your own icon, register it with `wp_register_icon_collection()` / `wp_register_icon()` and pass the namespaced name (`my-plugin/logo`). Toolbar nodes take an `icon` argument. Custom color schemes color menu icons through the icon colors passed to `wp_admin_css_color()`.
- **WP 7.1 and earlier:** menu icons are the Dashicons font or a base64 SVG data URI, styled through `::before`. A namespaced name is treated as an image URL, so keep a `dashicons-*` or data-URI fallback if the plugin supports both.

Details and examples: [references/wp6-compat.md](references/wp6-compat.md#admin-menu-and-toolbar-icons-wp-72).

### 5. RTL support

Prefer CSS logical properties so RTL works without a separate override file:

```css
/* prefer this */
margin-inline-start: 16px;
padding-inline-end: 8px;

/* over this */
margin-left: 16px; /* requires /*rtl:margin-right:16px*/ */
```

When `/*rtl:*/` comment overrides are unavoidable, model them on the existing patterns in `src/wp-admin/css/about.css`.

## Verification

- Screen renders without JS errors in the browser console
- Admin notices appear in the correct position (below `<hr class="wp-header-end">`) without layout shifts
- UI looks native under all nine color schemes (modern, fresh, light, blue, coffee, ectoplasm, midnight, ocean, sunrise) — switch at Users → Profile
- No hardcoded accent colors (`#3858e9`, `#2145e6`, etc.) in authored CSS
- Keyboard navigation reaches all interactive elements; focus rings are visible
- Layout is correct in RTL locales (`define('WPLANG', 'he_IL')` or equivalent)

## Failure modes

**Color scheme changes break the accent color**
— A hex color was hardcoded. Replace with `var(--wp-admin-theme-color, #3858e9)`.

**Admin notices appear at the top of the page, not inside `.wrap`**
— The `<hr class="wp-header-end">` marker is missing or misplaced. WordPress injects admin notices immediately after this element.

**React screen flashes unstyled content on load**
— PHP is outputting content inside the mount point that React replaces. Render only the empty `<div id="..."></div>` in PHP.

**SCSS tokens don't resolve at runtime (`var(--gray-700)` is undefined)**
— SCSS tokens are compiled to static values, not exposed as CSS custom properties. Use the 5 documented runtime variables for dynamic theming; use SCSS variables only in build-time stylesheets.

**Dashicons don't render for some users**
— The dashicons font may not be enqueued on all screens. Migrate to `@wordpress/icons` inline SVGs.

**Menu icon color or hide rule stopped working (WP 7.2+)**
— The Dashicon is now an inline SVG, so `::before` rules match nothing. Target `.wp-menu-image svg` and use `color`. Keep the `::before` rule only for 7.1 and earlier.

**Editor-targeting CSS has no effect**
— The editor is iframed (always on 7.1+; on 7.0 only when every block is API v3). Styles enqueued via `admin_enqueue_scripts` stay in the outer admin chrome and never enter the iframe. Move editor-specific CSS to `enqueue_block_editor_assets`.

**Bundled components look wrong next to core's, or styles bleed between them (WP 7.2+)**
— Two copies of the same package share CSS-module class names. Load `wp-components` from core, or update bundled packages to components ≥ 44.0.0, ui ≥ 0.26.0, dataviews ≥ 22.0.0, admin-ui ≥ 3.1.0, grid ≥ 0.11.0, and rebuild with `@wordpress/build` ≥ 0.27.0.

**Layout breaks on mobile or when the admin menu is collapsed**
— CSS is not accounting for the `.folded` / `.auto-fold` body classes or the `#wpadminbar` height (32px desktop / 46px mobile at ≤ 782px). Use the existing core CSS that handles these states rather than overriding.

## Escalation

- If a required component or token is missing from `@wordpress/components`, raise it upstream in the Gutenberg repo rather than creating a local workaround.
- For design decisions (layout, spacing, interaction patterns), consult the Figma WordPress Design System library before implementing.
- New screens should align with the `@wordpress/ui` package direction — components in `@wordpress/components` are progressively migrating toward `@wordpress/ui` design tokens and visual patterns. As of `@wordpress/components` 42, `SelectControl`, `CheckboxControl`, `RadioControl`, `ToggleControl`, and `Notice` are marked not recommended in favor of `@wordpress/ui` equivalents. `@wordpress/ui` has no core script handle (still true in 7.2) and must be bundled, so decide per screen whether that weight is worth it. A bundled `@wordpress/ui` must be ≥ 0.26.0 to avoid class-name collisions with core's copy. Bundled `@wordpress/components` 44.0.0+ also deprecates `FormToggle`, `Tooltip`, `ProgressBar`, and `TabbableContainer` (see [references/components-version-notes.md](references/components-version-notes.md)).
- Storybook (living component docs): [Gutenberg Storybook](https://wordpress.github.io/gutenberg/)
- Figma: [WordPress Design System](https://www.figma.com/design/804HN2REV2iap2ytjRQ055/WordPress-Design-System)
