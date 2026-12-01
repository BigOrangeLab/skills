# WordPress 7.2 — Sources, Status, and Schedule

First researched 22 October 2026 against Beta 1 (`7.2-beta1-64606`, Gutenberg pinned at 24.2.0 `7b95ee96b`). Refreshed 3 November 2026 against Beta 4 (trunk@65230, Gutenberg `c035c1a`). **Refreshed 1 December 2026 against RC4** (`branches/7.2` r65852; Gutenberg pinned at `423bdf3`, the head of Gutenberg's `wp/7.2` branch). For the RC4 pass, all 322 `wordpress-develop` commits between Beta 4 and RC4, the 74 Gutenberg `wp/7.2` commits since `c035c1a`, the package changelogs, the Field Guide, and every 7.2 dev note were checked. The high-impact claims (`wp_kses()` default, Secrets API removal, dashboard revert, 144-icon mapping, `WP_DEBUG` display logic) were confirmed in the RC4 source. **Update this file at the final release.**

## Schedule

| Milestone                    | Date                                                                                                                                                  |
| ---------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------- |
| Beta 1 (feature freeze)      | 20 October 2026                                                                                                                                       |
| Beta 2                       | 27 October 2026                                                                                                                                       |
| Beta 3                       | 28 October 2026 — released inside the [7.1.4 security release](https://wordpress.org/news/2026/10/wordpress-7-1-4/); no announcement of its own       |
| Beta 4                       | 3 November 2026                                                                                                                                       |
| Beta 5                       | 10 November 2026                                                                                                                                      |
| RC1 (string and code freeze) | 17 November 2026 (trunk r65558)                                                                                                                       |
| RC2                          | 18 November 2026 (r65604) — released inside the [7.1.5 security release](https://wordpress.org/news/2026/11/wordpress-7-1-5-release/), six days early |
| RC3                          | 24 November 2026 (r65756); `branches/7.2` created right after (r65762)                                                                                |
| RC4                          | 1 December 2026 (`branches/7.2` r65852) — an extra RC                                                                                                 |
| Dry run, 24-hour code freeze | 7 December 2026                                                                                                                                       |
| Final release                | **8 December 2026** (release party livestream 16:00 UTC)                                                                                              |

Sources: [WordPress 7.2 release page](https://make.wordpress.org/core/7-2/), [RC4 announcement](https://wordpress.org/news/2026/12/wordpress-7-2-release-candidate-4/), [RC3](https://wordpress.org/news/2026/11/wordpress-7-2-release-candidate-3/), [RC1](https://wordpress.org/news/2026/11/wordpress-7-2-release-candidate-1/), [Beta 5](https://wordpress.org/news/2026/11/wordpress-7-2-beta-5/).

Gutenberg range: 7.2 merges Gutenberg **23.7 through 24.3**, plus selected fixes backported from 24.4, 24.5, and the unreleased 24.6, delivered through Gutenberg's `wp/7.2` branch. It does not include the full 24.4 or 24.5 releases. Package versions on `wp/7.2` at RC4 are unchanged from Beta 4 (new entries sit under "Unreleased"): `@wordpress/components` 43, `@wordpress/interactivity` 8.0.0, `@wordpress/interactivity-router` 3.0.0, `@wordpress/icons` 19, `@wordpress/block-editor` 19, `@wordpress/editor` 16, `@wordpress/dataviews` 21, `@wordpress/scripts` 37. The first **npm** releases with the CSS-module class-name fix are components 44.0.0, ui 0.26.0, and dataviews 22.0.0; core's own build already includes it. Packages need Node ≥ 22.13 (`@wordpress/scripts`: `^22.22.2 || ^24.15.0 || >=26`). React stays 18.3.1. Read package changelogs on the [`wp/7.2` branch](https://github.com/WordPress/gutenberg/tree/wp/7.2/packages), not on trunk.

## Primary sources

| Source                                                                                                                                                                                                              | Covers                                                                        |
| ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------- |
| [WordPress 7.2 Field Guide](https://make.wordpress.org/core/2026/11/20/wordpress-7-2-field-guide/) (20 November)                                                                                                    | Index of every dev note; doesn't cover kses, concatenation, or dashboards     |
| [SVG icons in the admin bar and menu](https://make.wordpress.org/core/2026/11/05/svg-icons-in-the-admin-bar-and-menu-in-wordpress-7-2/)                                                                             | Admin icons, `::before` rules, toolbar `icon`, `menu_icon`                    |
| [Your content is going to get more random](https://make.wordpress.org/core/2026/11/05/your-content-is-going-to-get-more-random/)                                                                                    | `/random/` URLs, `randomable`, hooks                                          |
| [Editor components updates](https://make.wordpress.org/core/2026/11/10/editor-components-updates-in-wordpress-7-2/)                                                                                                 | Deprecations, Emotion removal, `presentation`                                 |
| [Options and View menus use the new Menu component](https://make.wordpress.org/core/2026/11/11/editor-the-options-and-view-menus-now-use-the-new-menu-component/)                                                   | `PluginMoreMenuItem`, Panels submenu                                          |
| [Text shadow block support](https://make.wordpress.org/core/2026/11/11/new-block-support-in-wordpress-7-2-text-shadow/)                                                                                             | `typography.textShadow`                                                       |
| [The Secrets API](https://make.wordpress.org/core/2026/11/11/the-secrets-api-in-wordpress-7-2/)                                                                                                                     | **Superseded**: updated 17 November to say the API was pulled                 |
| [CSS module class name collisions](https://make.wordpress.org/core/2026/11/16/update-bundled-wordpress-packages-and-wordpress-build-to-fix-css-module-class-name-collisions/)                                       | Minimum versions for bundled UI packages                                      |
| [Interactivity API changes](https://make.wordpress.org/core/2026/11/17/changes-to-the-interactivity-api-in-wordpress-7-2/)                                                                                          | Directive removals, `data-wp-html`, router state                              |
| [REST API changes](https://make.wordpress.org/core/2026/11/17/rest-api-changes-in-wordpress-7-2/)                                                                                                                   | Comment `status` array, revision meta                                         |
| [Media changes](https://make.wordpress.org/core/2026/11/17/media-changes-in-wordpress-7-2/)                                                                                                                         | Client-side uploads, cross-origin isolation, auto-attach                      |
| [Preparing for jQuery 4](https://make.wordpress.org/core/2026/11/17/preparing-for-jquery-4-with-wordpress-7-2/)                                                                                                     | jQuery Migrate 3.6; jQuery 4 targeted for 7.3                                 |
| [Style state-aware block controls](https://make.wordpress.org/core/2026/11/18/api-for-style-state-aware-block-styling-controls/)                                                                                    | `group="style-state"`, viewport queries                                       |
| [Miscellaneous editor changes](https://make.wordpress.org/core/2026/11/18/miscellaneous-editor-changes-in-wordpress-7-2/)                                                                                           | `__experimentalGroup`, `editableRoot`, more                                   |
| [Abilities API updates](https://make.wordpress.org/core/2026/11/19/abilities-api-updates-in-wordpress-7-2/)                                                                                                         | `required_capabilities`, input preparation                                    |
| [Miscellaneous developer changes](https://make.wordpress.org/core/2026/11/19/miscellaneous-developer-changes-in-wordpress-7-2/)                                                                                     | Howdy, `WP_DEBUG`, Add Theme menu, `.git` file, app passwords                 |
| [WordPress and PHP 8.6](https://make.wordpress.org/core/2026/11/23/wordpress-and-php-8-6/)                                                                                                                          | PHP 8.6 support and deprecations                                              |
| [The editor inspector is now built with DataForm](https://make.wordpress.org/core/2026/11/24/the-editor-inspector-is-now-built-with-dataform/)                                                                      | `PluginPostExcerpt` not rendered; what still works                            |
| [Extending the inspector and Site Editor screens](https://make.wordpress.org/core/2026/11/24/extending-the-inspector-and-site-editor-screens-in-wordpress-7-2/)                                                     | Entity fields/actions, view-config filter                                     |
| [Core abilities for content, users, and settings](https://make.wordpress.org/core/2026/11/24/core-abilities-for-content-users-and-settings-in-wordpress-7-2/)                                                       | `show_in_abilities`, core abilities                                           |
| [Dev note: `NO_BACKSLASH_ESCAPES` turned off](https://make.wordpress.org/core/2026/10/09/no_backslash_escapes-sql-mode-is-now-turned-off-by-default-in-wordpress-7-2/)                                              | wpdb SQL mode change, `db.php` opt-out                                        |
| [Progress report: `wp_kses()`](https://make.wordpress.org/core/2026/10/07/progress-report-wp_kses/)                                                                                                                 | HTML API kses rebuild, `wp_kses_force_legacy_parser`                          |
| [Introducing Ipsum](https://make.wordpress.org/core/2026/09/16/introducing-ipsum-the-new-default-theme/), [Introducing Mētis](https://make.wordpress.org/core/2026/11/13/introducing-metis-our-new-flagship-theme/) | Ipsum is the bundled default; Mētis is a separate flagship theme, not bundled |
| [Roadmap to 7.2](https://make.wordpress.org/core/2026/09/18/roadmap-to-7-2/)                                                                                                                                        | What was planned; explicitly not a promise                                    |
| [`wp/7.2` package changelogs](https://github.com/WordPress/gutenberg/tree/wp/7.2/packages)                                                                                                                          | Editor, components, icons, Interactivity changes                              |

Core changesets cited in the references link to `core.trac.wordpress.org/changeset/<rev>`. When a claim matters, read the changeset message and the `@since 7.2.0` docblock; both are more precise than the announcement posts. Dev notes can be overtaken by later commits (the Secrets API note was), so check the source when a note and a commit disagree.

## Status

### In the RC

Script/style concatenation retired · `wp_kses()` on the HTML API (enabled by default) · SVG icons in the admin menu and toolbar (144 mapped Dashicons) · DataForm post and site editor inspector (`PluginPostExcerpt` not rendered) · entity fields/actions registries · client-side media uploads · application password created email · `NO_BACKSLASH_ESCAPES` stripped · `WP_DEBUG` local default · meta box reordering screen option · random content URLs · sitemap XSL removal · `data-wp-html` · Interactivity directive removals · text-shadow and background-clip supports · style-state controls · Abilities `required_capabilities` and core abilities · Notes reactions · Ipsum default theme · PHP 8.6 support · Gutenberg 23.7–24.3 plus backports.

### Reverted before RC

| Item                                                                                | Reverted by                                                                                                      |
| ----------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| Secrets API                                                                         | [r65538](https://core.trac.wordpress.org/changeset/65538), 17 November — "allow more time for the API to mature" |
| Dashboard "On This Day" and separate Recent Comments widget                         | [r65732](https://core.trac.wordpress.org/changeset/65732), before RC3                                            |
| Admin notice accessibility ([#50486](https://core.trac.wordpress.org/ticket/50486)) | Reverted on 14 October, before Beta 1                                                                            |

### Not in 7.2

None of these are in the RC4 build or the Field Guide; expect 7.3 or later.

| Item                                                                                          | Note                                             |
| --------------------------------------------------------------------------------------------- | ------------------------------------------------ |
| Description List block ([gutenberg#4880](https://github.com/WordPress/gutenberg/issues/4880)) | Not on `wp/7.2`                                  |
| Table of Contents block made stable                                                           | Still `__experimental`                           |
| React 19                                                                                      | Core still bundles React 18.3.1                  |
| Sudo mode                                                                                     | Proposal not published                           |
| Safer `default_role` values ([#46744](https://core.trac.wordpress.org/ticket/46744))          | No commit                                        |
| SameSite cookies ([#37000](https://core.trac.wordpress.org/ticket/37000))                     | No commit                                        |
| Widget accessibility mode removal ([#52399](https://core.trac.wordpress.org/ticket/52399))    | No commit                                        |
| jQuery 4                                                                                      | Targeted for 7.3; jQuery Migrate 3.6 is the step |
| Real-time collaborative editing, AI features beyond the PHP AI Client update                  | Deliberately excluded                            |

No change to minimum PHP (7.4) or MySQL (5.5.5); MySQL 8.4 is now the recommended version.
