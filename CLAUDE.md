# Agent Skills Repository

This repo collects AI agent skills for use across projects.

## Layout

- `skills/` — custom skills authored here; follow the SKILL.md format below
- `vendor/wordpress/` — WordPress/agent-skills submodule (trunk branch)

Current custom WordPress client-repo skills (canonical list with version badges is in README.md — keep in sync when adding skills):

- `wp-client-repo-setup` for adding or normalizing Composer and NPM tooling in existing repos
- `wp-client-repo-review` for security and best-practice review passes on existing repos
- `wp-production-git-adoption` for connecting an existing production site to GitHub for the first time, or re-aligning a diverged local snapshot to its remote
- `wp-github-deploy` for setting up GitHub Actions deployment workflows and drift-detection for WordPress sites (Kinsta, WP Engine, Pantheon, Pressable, generic SSH)
- `wp-integrity-check` for auditing a WordPress site's plugins, themes, and core for unexpected modifications using checksums and upstream comparisons
- `wp-plugin-version-check` for automated plugin version tracking via a scheduled GitHub Actions workflow that opens PRs when installed versions fall behind upstream
- `skill-freshness-remediation` for refreshing stale skills while preserving older-version guidance that still matters
- `newspack` for building, configuring, and maintaining Newspack-powered WordPress news sites (onboarding, themes, revenue, engagement, analytics, optimization)
- `wp-importing` for custom one-off data migrations into WordPress (headless CMS exports, legacy databases, CSV/JSON dumps) — source profiling, content-model mapping, idempotent import scripts, `WP_IMPORTING` safety, throttling, media, production runbook
- `wp-site-launch` for taking a rebuilt or migrated site live on its real domain — runbook, traffic-based redirects, domain verification and DNS cutover, SSL, stored-host rewrite, content freeze and catch-up import, outgoing email (sender, Reply-To, DMARC), post-launch checks, and the first-week problems clients report
- `wp-plugin-directory-review` for reviewing a plugin's code against all 18 WordPress.org Plugin Directory Guidelines before submission or when addressing review team feedback
- `wp-7-1-upgrade` for auditing and updating a codebase for WordPress 7.1 — the always-iframed post editor, removed `@wordpress/components` APIs, moved list-table row headers, jQuery UI 1.14.2, changed filter defaults — and for adopting 7.1's new APIs (SVG icons, tooltips, Abilities filters, responsive and pseudo style states, new block supports)
- `wp-7-2-upgrade` for preparing a codebase for WordPress 7.2 (pre-release, verified against RC4) — retired script/style concatenation and the 410 `load-scripts.php`, `wp_kses()` on the HTML API, SVG admin menu and toolbar icons, the DataForm inspector, client-side media uploads, removed Interactivity API directives, items reverted before release (Secrets API, dashboard widgets) — and for an opportunities pass that maps existing plugins, custom code, theme CSS, and tooling to 7.2 features that can replace them
- `enfold-alb` for the Enfold theme's Avia Advanced Layout Builder — shortcode element catalog, nesting rules, ALB post meta, custom elements, Custom Element Templates, dynamic content, and the classic/block editor switch

Utility skills (cross-project):

- `cove` for spinning up and managing local WordPress (and static) dev sites with the Cove CLI (Caddy + FrankenPHP + MariaDB + Mailpit; auto-HTTPS, no Docker)
- `playground-dev-env` for spinning up disposable local WordPress dev environments with `@wp-playground/cli` (the `start` command; the wp-now replacement) — WASM + SQLite, no Docker
- `content-pull` for fetching all public content from a WordPress site via the REST API and saving it as Markdown, HTML, or Word files
- `github-cli` for GitHub PR, issue, release, and workflow management from the terminal
- `local-wp-db` for querying Local by WPEngine site databases on macOS
- `terminus-wp-cli` for WP-CLI on Pantheon environments via Terminus
- `wpengine-api` for scripting WP Engine account-level actions (environment copy/clone, backups + restore, cache purge, domains/SSL) via their Hosting Platform REST API instead of the dashboard
- `wp-admin-ui` for building or extending WordPress admin screens (legacy PHP or React/DataViews)
- `specification-website` (`vendor/specification-website/`) for querying The Website Specification — use when asked what a site should have, whether something is required, how to audit a URL, or anything about web best practice backed by primary standards (WHATWG, W3C, IETF, WCAG)
- `google-ads-js` for implementing Google Ads JavaScript integrations: gtag.js conversion tracking, remarketing, enhanced conversions, Consent Mode v2, and programmatic campaign management via the Google Ads REST API
- `harvest-clickup-reconcile` for auditing Harvest time entries against the
  ClickUp tasks they reference, catching time billed to the wrong client

## Skill file format

Each skill is a directory containing `SKILL.md` with mandatory YAML frontmatter:

```yaml
---
name: skill-name
description: "One-line description used for routing"
compatibility: "Platform and version constraints"
---
```

Sections (required, in order): When to use → Inputs required → Procedure → Verification → Failure modes → Escalation.

Push depth into `references/*.md`; keep `SKILL.md` concise.

## Working in this repo

- To scaffold a new skill: `node vendor/wordpress/shared/scripts/scaffold-skill.mjs <name>`
- To validate skills: `npm run validate` (`.github/scripts/validate-skills.mjs`: frontmatter, required sections in order, relative links). Don't use `vendor/wordpress/eval/harness/run.mjs` here; it enforces upstream's WordPress 6.9 + PHP 7.2.24 contract, which this repo's skills don't follow.
- Submodule branch is `trunk` — run `git submodule update --remote vendor/wordpress` to pull upstream changes

## Linting

Run `npm run lint` before finishing any task that touches `.md` files. It runs Prettier (formatting) and markdownlint-cli2 (rules) over the whole repo. Fix all errors before considering the task done; the pre-commit hook enforces the same checks and will block commits otherwise.
