# WordPress Version Compatibility Notes

Use this reference when building or maintaining admin UI that must support more than one WordPress version: 6.x through 7.2. Most notes cover the 6.x → 7.0 move; later sections cover changes in 7.1 and 7.2.

---

## PHP minimum

WordPress 6.x supported PHP 7.2.24 as the minimum. WordPress 7.0 raised this to **PHP 7.4.0**. Code using 7.4+ features (typed properties, arrow functions, `array_is_list()`) is safe in WP 7.0 but must be avoided or gated in 6.x–compatible code.

---

## Post editor CSS enqueuing

**WP 6.x behaviour:** The post editor was only iframed for blocks using API v3. API v2 blocks forced a non-iframed editor, and CSS enqueued via `admin_enqueue_scripts` would reach the editor UI.

**WP 7.0:** Same rule as 6.x. The post editor is iframed only when every block is API v3 or higher; one older block drops the iframe.

**WP 7.1+:** The post editor is always iframed, regardless of block API version. There is no opt-out.

For code that must run on several versions, enqueue on both hooks:

```php
// Reaches the editor when it is not iframed (6.x / 7.0 with older blocks) and the outer admin everywhere
add_action( 'admin_enqueue_scripts', 'my_plugin_admin_styles' );

// Reaches the editor when it is iframed (always on 7.1+)
add_action( 'enqueue_block_editor_assets', 'my_plugin_editor_styles' );
```

For code that supports only 7.1+, use `enqueue_block_editor_assets` exclusively for editor-targeting CSS.

---

## DataViews grouping API

**WP 6.x:** `groupByField` accepted a string (field key):

```js
<DataViews
  groupByField="status"
  ...
/>
```

**WP 7.0:** `groupByField` is removed. Use `groupBy` (object):

```js
<DataViews
  groupBy={{ field: 'status', direction: 'asc', labelVisibility: 'always' }}
  ...
/>
```

Migration: replace any `groupByField="<key>"` with `groupBy={{ field: '<key>' }}`.

---

## Default admin color scheme

**WP 6.x:** The default color scheme was "Default" (the classic grey scheme). "Modern" (blue/indigo) was opt-in.

**WP 7.0:** "Modern" is the default for all users. "Fresh" (the classic blue, formerly called "Default") is now the second option.

Visual impact: any UI that assumed the old grey scheme as the baseline may look different out of the box. No markup changes required — the change is CSS-only and existing CSS custom property consumption is unaffected.

---

## `wp-base-styles` stylesheet handle (WP 7.0+)

WP 7.0 introduced `wp-base-styles` as a consolidated stylesheet that delivers admin CSS custom properties (the five `--wp-admin-*` variables) to both wp-admin and the block editor iframe. In WP 6.x, these variables were only reliably available inside wp-admin, not the editor iframe.

Code that needs `--wp-admin-theme-color` inside the editor iframe can now depend on `wp-base-styles` being enqueued.

---

## Admin menu and toolbar icons (WP 7.2)

**WP 7.1 and earlier:** The `add_menu_page()` icon and `register_post_type()`'s `menu_icon` take a `dashicons-*` class, a base64 SVG data URI, or `none`. Dashicons render through the font on `::before`, so CSS like `#adminmenu .toplevel_page_my-plugin div.wp-menu-image:before { color: … }` recolors or hides them. Toolbar icons are an empty `<span class="ab-icon">` or CSS on `.ab-item::before`.

**WP 7.2:** 144 Dashicons that have a `core-admin` replacement render as inline SVG with classes `dashicons-before svg-icon`. That includes `dashicons-admin-generic` and `dashicons-admin-post` (the default for a post type with no `menu_icon`). Unmapped Dashicons still use the font. To check one, call `WP_Icons_Registry::get_instance()->get_admin_icon_name_for_dashicon( 'dashicons-cart' )` on a 7.2 site; `null` means it stays a font glyph.

What breaks: `::before` rules that recolor, resize, or hide a mapped icon match nothing. Rules that swap the icon with `content:` on `div.wp-menu-image::before` mostly keep working, because core hides the SVG when `content` is set.

Fix: target the SVG and use `color`, since the icons use `currentColor`. Keep the `::before` rule for 7.1 and earlier.

```css
/* 7.2+ */
#adminmenu .toplevel_page_my-plugin .wp-menu-image svg {
	color: var(--my-plugin-icon-color);
}
/* 7.1 and earlier */
#adminmenu .toplevel_page_my-plugin div.wp-menu-image::before {
	color: var(--my-plugin-icon-color);
}
```

Your own icon on 7.2: register it, then pass the namespaced name. It renders as inline SVG and follows the admin color scheme.

```php
add_action( 'init', function () {
	wp_register_icon_collection( 'my-plugin', array(
		'label'  => __( 'My Plugin', 'my-plugin' ),
		'public' => false, // Admin-only: hidden from REST and the Icon block.
	) );
	wp_register_icon( 'my-plugin/logo', array(
		'label'     => __( 'My Plugin', 'my-plugin' ),
		'file_path' => __DIR__ . '/assets/logo.svg',
	) );
} );

add_menu_page( 'My Plugin', 'My Plugin', 'manage_options', 'my-plugin', 'my_plugin_page', 'my-plugin/logo' );
```

On 7.1 and earlier a namespaced name is treated as an image URL, so pass a `dashicons-*` or data-URI value there instead. An unregistered name on 7.2 logs `_doing_it_wrong()` and leaves the icon slot empty.

Toolbar nodes take an `icon` argument on 7.2. With it, core hides the legacy Dashicon, so the same node works on every version:

```php
$wp_admin_bar->add_node( array(
	'id'    => 'my-plugin',
	'icon'  => 'my-plugin/logo', // 7.2+: inline SVG; the span below is hidden.
	'title' => '<span class="ab-icon dashicons dashicons-admin-generic"></span>' . esc_html__( 'My Plugin', 'my-plugin' ),
) );
```

Custom color schemes registered with `wp_admin_css_color()` color the SVG menu icons from the icon colors passed to that function.

Full detail: the `wp-7-2-upgrade` skill, `references/breaking-changes.md` §5 and `references/new-apis.md` (Icons).
