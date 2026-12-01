# WordPress 7.2 — New APIs Worth Adopting

This file is the API reference: signatures, rules, and examples. To decide **which** of these a given site should adopt, start from [adoption-opportunities.md](adoption-opportunities.md), which maps what a site already does to the 7.2 feature that can replace or improve it.

Everything below is **in the RC** and checked against the RC4 source and the 7.2 dev notes. Guard new calls with `function_exists()` (or a version check) in code that also runs on 7.1.

---

## Secrets API — pulled from 7.2

The Secrets API (`wp_set_secret()`, `wp_get_secret()`, `WP_SECRETS_KEY`, the `secrets.php` drop-in, `manage_secrets`) was in Beta 1–5 and was **reverted on 17 November 2026** ([r65538](https://core.trac.wordpress.org/changeset/65538), [#66187](https://core.trac.wordpress.org/ticket/66187)) "to allow more time for the API to mature". The [11 November dev note](https://make.wordpress.org/core/2026/11/11/the-secrets-api-in-wordpress-7-2/) carries an update saying so.

- Don't migrate plaintext options to it. Expect it in 7.3 or later, probably with a different design (by Beta 5 it already required `WP_SECRETS_KEY` and had turned its drop-in interfaces into abstract classes).
- Code already written against a beta must be guarded with `function_exists( 'wp_set_secret' )` and must keep working without it.

---

## Entity fields and actions registries

[r64517](https://core.trac.wordpress.org/changeset/64517) (actions), [r64528](https://core.trac.wordpress.org/changeset/64528) (fields), [r64566](https://core.trac.wordpress.org/changeset/64566) and [r64581](https://core.trac.wordpress.org/changeset/64581) (core's own registrations). [Dev note: extending the inspector and Site Editor screens](https://make.wordpress.org/core/2026/11/24/extending-the-inspector-and-site-editor-screens-in-wordpress-7-2/).

Server-side registration of DataViews/DataForm fields and actions for an entity (`kind` + `name`, e.g. `postType` / `page`), exposed through `/wp/v2/entity-fields`, `/wp/v2/entity-actions`, and `/wp/v2/view-config`. Register only inside the matching init action.

| Function                                                                                 | Notes                                          |
| ---------------------------------------------------------------------------------------- | ---------------------------------------------- |
| `wp_register_entity_fields( $source, $kind, $name, $fields, $script_module = null )`     | `$script_module` supplies JS-only properties   |
| `wp_update_entity_fields()` / `wp_unregister_entity_fields( $kind, $name, $ids = null )` | Change or remove registered fields, core's too |
| `wp_get_registered_entity_fields()`                                                      | Read the registry                              |
| `wp_register_entity_actions( $source, $kind, $name, $actions, $script_module = null )`   | Same shape for actions                         |
| `wp_unregister_entity_actions()`                                                         | Remove actions, including core's               |
| `wp_register_entity_field_collection( $directory )`                                      | Reads `*/field.php` files returning arrays     |

```php
add_action( 'wp_entity_fields_api_init', function () {
	wp_register_entity_fields( 'my-plugin', 'postType', 'book', array(
		array(
			'id'            => 'isbn',
			'type'          => 'text',
			'label'         => __( 'ISBN', 'my-plugin' ),
			'enableSorting' => false,
		),
	), '@my-plugin/book-fields' );
} );

// Registered fields are NOT shown by default — add them to the view and form.
add_filter( 'get_entity_view_config_posttype_book', function ( $config ) {
	$config['default_view']['fields'][] = 'isbn';
	$config['form']['fields'][]         = 'isbn';
	return $config;
} );
```

- **Visibility:** a registered field appears nowhere until it is added through `get_entity_view_config_posttype_{name}` (`default_view.fields` for lists, `form.fields` for the inspector).
- **Script module:** default-exports an object keyed by field id, with any of `getValue`, `setValue`, `render`, `Edit`.
- **Actions:** without `'context' => 'list'` an action shows in the DataViews lists _and_ the inspector's actions menu; set it to keep the action list-only.
- Field definitions use DataViews properties (`type`, `label`, `placeholder`, `enableSorting`, `enableHiding`, `filterBy`, …). For actions, a JS-only property passed from PHP is reported and removed; a field whose `type` DataViews doesn't provide is reported but still registered. A duplicate id is reported and skipped.
- _(Beta 5–RC4)_ The fields registry closes once `wp_entity_fields_api_init` has fired; firing it again by hand doesn't reopen it ([r65782](https://core.trac.wordpress.org/changeset/65782)). Bad `kind`/`name` input returns an empty list with `_doing_it_wrong()` instead of a `TypeError`.
- Core ids worth knowing: fields `excerpt`, `post-content-info`, `parent` (hierarchical types with `page-attributes` only); action `order-pages`; "Set as homepage" / "Set as posts page".
- This is the **only** way to add or remove entity fields and actions. The JS `registerEntityAction` / `registerEntityField` (and `unregister*`) are no-ops. The post and site editor inspectors are built from this registry ([breaking-changes.md §10](breaking-changes.md#10-post-editor-document-sidebar-is-dataform-pluginpostexcerpt-fills-dont-render)).

---

## Interactivity API: `data-wp-html`

`@wordpress/interactivity` 7.0.0+ ([#83092](https://github.com/WordPress/gutenberg/pull/83092)); server side `wp_interactivity_as_dangerous_html( string $html )`. [Dev note](https://make.wordpress.org/core/2026/11/17/changes-to-the-interactivity-api-in-wordpress-7-2/).

Renders trusted HTML from reactive state as an element's content. It renders **only** values explicitly marked trusted: `asDangerousHTML()` (or a `TrustedHTML` value) on the client, `wp_interactivity_as_dangerous_html()` on the server. A plain string is not rendered, and on the server triggers `_doing_it_wrong()`.

```php
// render.php — sanitize first; the function does not.
wp_interactivity_state( 'my-plugin', array(
	'summary' => wp_interactivity_as_dangerous_html( wp_kses_post( $summary ) ),
) );
?>
<div data-wp-interactive="my-plugin" data-wp-html="state.summary"></div>
```

```js
import { store, asDangerousHTML } from "@wordpress/interactivity";

store("my-plugin", {
	state: {
		get summary() {
			return asDangerousHTML(buildTrustedMarkup());
		},
	},
});
```

Rules at RC4:

- The content is **inert**: the server doesn't process directives inside it, and nothing inside hydrates or acts as a router region.
- `null` or `undefined` empties the element; a pending value keeps the current content; an unresolved reference empties it on the server.
- Only the plain `data-wp-html` attribute counts. Suffixes and unique IDs (`data-wp-html---id`) are ignored, and their children hydrate normally.
- On void elements and text-only elements (`textarea`, `title`, `script`, `style`, `iframe`, `xmp`, `noembed`, `noframes`) the directive is ignored with a development warning.
- It is ignored, with a warning, when combined with `data-wp-text`, `data-wp-each`, or `data-wp-router-region` on the same element.
- Never create a token from `context` or from user input; context is client-controlled.

---

## Abilities API

[Abilities dev note](https://make.wordpress.org/core/2026/11/19/abilities-api-updates-in-wordpress-7-2/), [core abilities dev note](https://make.wordpress.org/core/2026/11/24/core-abilities-for-content-users-and-settings-in-wordpress-7-2/).

- **`required_capabilities`** argument on `wp_register_ability()`. When it covers every call, `permission_callback` can be omitted.
- **`show_in_abilities`** argument on `register_post_type()` and `register_setting()` (default `false`, not inherited) exposes that content or setting to the core abilities.
- Core abilities: `core/content-query`, `core/settings-get` (requires `manage_options`), `core/users-query`. Read-only, for agents and MCP clients.
- `WP_Ability::prepare_input()` (normalize, validate, sanitize) is public; call it before a direct `check_permissions()`.
- `wp_prepare_json_value_for_client()` encodes values so empty objects stay `{}`.

```php
wp_register_ability( 'my-plugin/export-orders', array(
	'label'                 => __( 'Export orders', 'my-plugin' ),
	'category'              => 'my-plugin',
	'required_capabilities' => array( 'manage_woocommerce' ),
	'input_schema'          => array( /* … */ ),
	'execute_callback'      => 'my_plugin_export_orders',
) );
```

---

## Block supports and `theme.json`

| Support                                         | How to use                                                                                                                                                                                                                                                                                                                                                                                                                                                                             | Replaces                                    |
| ----------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------- |
| `typography.textShadow`                         | `"supports": { "typography": { "textShadow": true } }`; on by default for Paragraph and Heading. The control is hidden unless `__experimentalDefaultControls.textShadow` is set. Default presets Light and Strong; theme presets in `settings.typography.textShadowPresets` generate `--wp--preset--text-shadow--{slug}`. `settings.typography.textShadow: false` turns it off. [Dev note](https://make.wordpress.org/core/2026/11/11/new-block-support-in-wordpress-7-2-text-shadow/) | Custom text-shadow CSS and style variations |
| `background.backgroundClip`                     | Values `border-box`, `padding-box`, `content-box`, `text`. `text` with a gradient gives gradient text. KSES allows `background-clip`. ([r64590](https://core.trac.wordpress.org/changeset/64590))                                                                                                                                                                                                                                                                                      | Hand-rolled gradient-text CSS               |
| Responsive `position`                           | Position can vary by viewport alongside the 7.1 responsive states.                                                                                                                                                                                                                                                                                                                                                                                                                     | Media-query CSS for sticky/fixed blocks     |
| Core blocks gained existing supports (~140 PRs) | Background images, gradients, shadows, link/button colors, borders, text columns and alignment — now styleable from `theme.json` `styles.blocks`.                                                                                                                                                                                                                                                                                                                                      | Theme CSS targeting core block classes      |

**Style states for custom blocks** ([dev note](https://make.wordpress.org/core/2026/11/18/api-for-style-state-aware-block-styling-controls/)): `InspectorControls` and `BlockControls` accept `group="style-state"`; `getStyleForState()` / `setStyleForState()` and the `getSelectedBlockStyleState()` / `hasSelectedBlockStyleState()` selectors let third-party blocks write responsive and pseudo-state styles. `getViewportMediaQueries()` (JS) and `wp_get_viewport_media_queries()` (PHP) return the breakpoints (480px and 782px by default).

---

## Icons

- The `add_menu_page()` icon argument, and `register_post_type()`'s `menu_icon`, accept a **namespaced icon name** for a registered icon, rendered as inline SVG that follows the admin color scheme:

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

    On 7.1 and earlier the same string would be treated as an image URL, so keep a `dashicons-*` or base64 SVG fallback when the plugin supports both. `wp_is_valid_icon_name()` checks only the form of a name; `WP_Icons_Registry::get_instance()->is_registered( $name )` checks that it exists.

- Core's own `core-admin/*` names are stable and safe to reuse (for example `core-admin/cart`). Don't use the `core` collection for admin icons; it serves the Icon block.
- `wp_register_icon()` accepts `keywords` for the Icon block search. Collections take `public` (default `true`); `core` and `core-admin` are reserved.
- **Toolbar nodes** take an `icon` argument (`@since 7.2.0`). It also hides the node's legacy Dashicon, so one call works on every version:

    ```php
    $wp_admin_bar->add_node( array(
    	'id'    => 'my-plugin',
    	'icon'  => 'my-plugin/logo', // 7.2+: inline SVG; legacy icon below is hidden.
    	'title' => '<span class="ab-icon dashicons dashicons-admin-generic"></span>' . esc_html__( 'My Plugin', 'my-plugin' ),
    ) );
    ```

    On 7.1 and earlier the `icon` key is ignored and the Dashicon shows. If the icon isn't registered, no SVG prints and the legacy Dashicon stays visible.

- `WP_Icons_Registry::get_instance()->get_admin_icon_name_for_dashicon( 'dashicons-…' )` returns the `core-admin/*` icon that replaces a Dashicon in the admin menu, or `null` ([breaking-changes.md §5](breaking-changes.md#5-admin-menu-and-toolbar-icons-are-inline-svg)).

---

## Smaller additions

| API                                                                         | Use                                                                                                                                                                                            |
| --------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `/random/` URLs, `randomable` post type arg, `wp_is_random_content_query()` | Core "random post" links per post type, term, and author ([breaking-changes.md §8](breaking-changes.md#8-random-content-urls-and-the-random-query-var))                                        |
| `pre_wp_count_posts`, `pre_wp_count_attachments` filters                    | Short-circuit expensive counts on large sites with a precomputed value                                                                                                                         |
| `wp_ai_client_embedding()`, `WP_AI_Client_Embedding_Builder`                | Embedding vectors through the bundled PHP AI Client (1.5.0); `wp_ai_client_prevent_embedding`                                                                                                  |
| `register_site_meta()` / `unregister_site_meta()`                           | Registered meta for multisite sites (wraps `register_meta( 'blog', ... )`)                                                                                                                     |
| `wp_truncate_slug()`                                                        | Replaces `_truncate_post_slug()`                                                                                                                                                               |
| `wp_is_meta_box_reordering_enabled()`                                       | Respect the per-user "disable meta box rearranging" screen option in custom meta box UIs                                                                                                       |
| `wp_change_password_url` filter                                             | Point `/.well-known/change-password` at a custom account screen                                                                                                                                |
| `wp_feed_namespaces` filter, `wp_get_feed_namespaces()`                     | Add XML namespaces to feeds without echoing into the root element                                                                                                                              |
| `wp_generate_animated_image_subsizes` filter (default `true`)               | Keep or drop animation in GIF/WebP sub-sizes                                                                                                                                                   |
| `auto_approve_ping` filter                                                  | Control same-site pingback auto-approval                                                                                                                                                       |
| `rest_allowed_cors_methods` filter                                          | Narrow `Access-Control-Allow-Methods` ([r64730](https://core.trac.wordpress.org/changeset/64730))                                                                                              |
| REST route `data_processing` option                                         | `false`, or `array( 'fields' => false, 'embed' => false, 'links' => false )` in `register_rest_route()`, to serve data as returned ([r64689](https://core.trac.wordpress.org/changeset/64689)) |
| `WP_Meta_Query::sanitize_relation()`                                        | Normalize a user-supplied `relation` the way core now does                                                                                                                                     |
| `isClientSideSupportedFormat()` (`@wordpress/upload-media`)                 | Check whether client-side media processing handles a file type                                                                                                                                 |
| Interactivity router `state.navigating`, `state.initiator`                  | Loading indicators and analytics for client-side navigation                                                                                                                                    |
