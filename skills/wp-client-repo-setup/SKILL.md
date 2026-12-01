---
name: wp-client-repo-setup
description: "Use when adopting an existing WordPress client repository and adding or aligning Composer and NPM tooling for WPCS/PHPCS, PHP compatibility checks, and @wordpress/scripts linting or formatting."
compatibility: "Existing WordPress plugins, themes, mu-plugins, or site repos. Requires PHP 7.4+ target environment; Composer and/or Node.js must be installable."
license: MIT
metadata:
    author: georgestephanis
    version: "1.5"
    written: "2026-12-01"
    written_against:
        wordpress: "7.0.4"
        phpcs: "3.13.6"
        wpcs: "3.4.1"
        wordpress-scripts: "37.2.0"
---

# WordPress Client Repo Setup

## When to use

Use this skill when an existing WordPress plugin, theme, mu-plugin, or site repository needs development tooling added or normalized without doing a large behavioral rewrite.

## Inputs required

- The repository root
- Whether the repo is a plugin, theme, mu-plugin, site, or mixed codebase
- Existing `composer.json`, `package.json`, lockfiles, CI config, and lint or format scripts
- The dominant file types present: PHP, JS, JSX, CSS, SCSS
- The preferred package manager if one is already in use: `npm`, `pnpm`, or `yarn`
- The target PHP support range if PHP compatibility checks matter
- The stack profile, if the user named one: `phpcs-only`, `phpcs-phpstan`, or `pnpm-first`

## Procedure

1. Inspect the repo before proposing changes.
    - Detect whether Composer and NPM already exist.
    - Reuse the existing package manager and script naming style.
    - Extend existing lint or format scripts rather than replacing them.

2. Select a stack profile before adding any packages.
    - If the user named a profile, use it.
    - Otherwise check the repo for profile signals: `phpstan.neon`, `phpstan.neon.dist`, or `phpstan/phpstan` in `composer.json` points to `phpcs-phpstan`; `pnpm-lock.yaml` points to `pnpm-first`. If exactly one profile is signalled, propose it and confirm with the user; if signals conflict, ask.
    - With no named profile and no signal, use the default path below (steps 3–6 unchanged). Profiles are opt-in; the default never changes because profiles exist.
    - For `pnpm-first`, confirm the repo has opted into pnpm — a `packageManager` field naming `pnpm`, `pnpm` in `engines` in `package.json`, or pnpm settings in `.npmrc` — before proceeding. If it has not, stop and ask rather than switching the repo's package manager.
    - See [references/toolchain.md](references/toolchain.md#stack-profiles) for each profile's package list and config templates. A selected profile's package list replaces steps 3–5, including step 3's file-type rule (for example, `phpcs-only` deliberately adds no JS tooling even when JS is present); step 6 still applies.

3. Add only the tooling that matches the code present.
    - If PHP exists, prefer Composer-based PHP tooling.
    - If JS, JSX, CSS, or SCSS exists, prefer NPM-based front-end tooling.
    - Do not add NPM to a PHP-only repo unless the task explicitly needs it.

4. For PHP, prefer a minimal WordPress-oriented toolchain.
    - Add `squizlabs/php_codesniffer` `^3.13.6` (not 4.x; WPCS 3.4.1 does not support it yet).
    - Add `wp-coding-standards/wpcs` `^3.4.1`.
    - Add `dealerdirect/phpcodesniffer-composer-installer`.
    - Add `phpcompatibility/phpcompatibility-wp` `^2.1` (not the 3.0 alpha) when target hosting constraints or support promises justify it.
    - Add `phpcs.xml.dist` if the repo does not already define a ruleset.
    - See [references/toolchain.md](references/toolchain.md) for the canonical `phpcs.xml.dist` template and `composer.json` script conventions.

5. For JS, JSX, CSS, and SCSS, prefer WordPress-native tooling.
    - Check the repo's Node.js version first. `@wordpress/scripts` 36+ requires Node `^22.22.2 || ^24.15.0 || >=26`, and the current `@wordpress/stylelint-config`, `@wordpress/prettier-config`, and `@wordpress/eslint-plugin` require Node `>=22.13.0`. On older Node (Node 20 is end of life), recommend upgrading to a supported LTS. Pin `@wordpress/scripts@^35` and older companion majors only as a stopgap the user agrees to.
    - Add `@wordpress/scripts` for linting and formatting when it fits the project.
    - Add `@wordpress/stylelint-config` when style linting is needed, and commit a project `.stylelintrc.json` so `lint-style` does not resolve a config from a parent directory or `~/.config/stylelint`.
    - Use scripts such as `lint:js`, `lint:css`, `format`, and `format:check` only if they fit the repo's conventions. `wp-scripts format --check` does **not** check: it rewrites files and exits 0. Build `format:check` on `prettier --check` as shown in the reference.
    - See [references/toolchain.md](references/toolchain.md) for package install commands, script templates, and coexistence notes.

6. Keep adoption incremental.
    - Put new dependencies in development-only sections.
    - Avoid broad formatting churn unless the task explicitly asks for normalization.
    - Explain any exclusions or relaxations for legacy code.

## Verification

- The repo still uses its existing package manager unless a change was explicitly requested.
- When a profile was used, the final summary names it and why it was selected; the tooling added matches that profile's package list and nothing more.
- Composer and NPM config changes are minimal and development-only.
- Added scripts execute successfully or fail only on genuine code issues.
- `format:check` exits non-zero on a deliberately misformatted file and leaves that file unchanged.
- Lint or format commands match the file types actually present in the repo.
- The final summary explains why each tool was added.
- A team member can run `composer install && vendor/bin/phpcs` (or the equivalent npm script) from a fresh checkout without additional configuration.

## Failure modes

- Replacing an existing standards stack instead of extending it
- Adding overlapping formatters or linters that fight each other
- Introducing NPM to a PHP-only legacy repo for no real gain
- Running a repo-wide formatter on untouched legacy code without approval
- Enabling PHP compatibility rules without confirming the target PHP range
- Applying a profile from a weak or conflicting signal instead of confirming it, or treating a profile as the new default
- Running `pnpm-first` on a repo that has not opted into pnpm via `packageManager`, `engines`, or `.npmrc`
- Raising the PHPStan level until the build fails on existing code, instead of starting low or recording a baseline
- Using `wp-scripts format --check` as a CI check; it rewrites files and always passes
- Installing a `@wordpress/scripts` or companion `@wordpress/*` major the repo's Node.js cannot run, or bumping `@wordpress/scripts` past 35.x without warning that the Prettier upgrade reformats existing code

## Escalation

Ask for user input when:

- The repo already has a strongly opinionated standards stack and the desired outcome is unclear.
- Tooling changes would create massive style churn.
- The PHP support matrix or package-manager choice is ambiguous.
- The repo's Node.js version is below what current `@wordpress/scripts` requires and nobody has decided whether to upgrade Node (preferred) or pin older majors as a stopgap.
- Repo signals point at more than one stack profile, or the requested profile conflicts with what the repo already uses.
- CI expectations require a stricter or broader toolchain than the local repo currently implies.

## Natural next skills for plugin repos

Once base tooling is in place, consider these for WordPress plugin repos specifically:

- **`wp-github-actions`** — adds full GitHub Actions CI automation: PHPCS/PHPUnit in CI, Composer security scanning, WordPress Playground PR previews, and automated WordPress.org SVN deployment. Pick this up once local tooling is confirmed working and the repo should enforce quality gates on every PR.
- **`wp-readme-optimizer`** — reviews and rewrites the WordPress.org `readme.txt` for discoverability and quality. Useful if the plugin has or is targeting a WordPress.org listing, after or alongside the tooling pass.
