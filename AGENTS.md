# AGENTS.md

## Project overview

**php-dirindex** is a single-file PHP directory index. Drop `index.php` into any folder (or document root), open it in a browser, and get a dark-themed listing of files and folders with navigation, in-browser text preview, optional authenticated uploads, and optional IP access controls.

There is no runtime build step, no Composer dependencies, and no framework. Almost all application logic lives in `index.php` (~4000 lines): PHP helpers at the top, request handling in the middle, and inline HTML/CSS/JavaScript at the bottom.

An optional **release build** produces `index.min.php` — a smaller, functionally identical copy of `index.php` (like `*.min.js`). Edit `index.php` only; never hand-edit the minified file.

## Repository layout

| File | Purpose |
|------|---------|
| `index.php` | The entire application (listing, preview, auth, uploads, UI); **source of truth** |
| `$dirindexVersion` in `index.php` | Semver shown in the About modal; bumped by `scripts/release.php` when tagging |
| `scripts/build-min.php` | Builds `index.min.php` from `index.php` (PHP-only, no npm) |
| `scripts/ci.php` | Local CI: build min, syntax check, staleness check (replaces GitHub Actions) |
| `scripts/release.php` | Finalizes `CHANGELOG.md`, tags, pushes to `origin`, moves `main` to the release, waits for the mirror to copy the tag to GitHub, publishes stable release via `gh` |
| `scripts/dev-release.php` | Publishes/updates the rolling `dev-rolling` GitHub prerelease locally via `gh` |
| `scripts/git-push.php` | `git push` wrapper behind the `git pushdev` alias: on success while on `dev`, runs `dev-release.php` |
| `scripts/install-hooks.php` | Installs local hooks: `git pushdev` alias (push + dev release) + `core.hooksPath` → `scripts/githooks` (rebuild `index.min.php` on pull/checkout) |
| `scripts/rebuild-min-if-needed.php` | Shared helper used by githooks to rebuild `index.min.php` when sources change |
| `scripts/githooks/` | Versioned `post-merge` / `post-checkout` hooks (enabled via `install-hooks.php`) |
| `scripts/common.php` | Shared helpers for the scripts (running commands, changelog sections, `gh` CLI); refuses to run outside the PHP CLI, so every script must load it first (`build-min.php` is standalone and has its own check) |
| `scripts/changelog-section.php` | Prints one version's section from `CHANGELOG.md` (used by release script) |
| `scripts/dev-release-notes.php` | Release notes for the rolling `dev-rolling` GitHub prerelease |
| `$dirindexBuildRef` in `index.php` | Short git ref; empty in source, embedded in dev release artifacts by `scripts/dev-release.php` |
| `CHANGELOG.md` | Keep a Changelog format; user-facing history of releases |
| `README.md` | User-facing setup and configuration guide |
| `assets/` | Local copies of branding images (favicons, logo, banner, hero); runtime UI prefers local `assets/` when present, else `https://cdn.roste.org/custom/php-dirindex/images/` |
| `.gitignore` | Ignores runtime files and generated `index.min.php` |

Runtime files (not in git): `.dirindex.sqlite` (settings and share links when PDO SQLite is available), or `.dirindex.json` (settings fallback without SQLite); `.dirindex-setup-code-<random>.php` until setup is done. Legacy `config.php` is imported once if present, then ignored.

Generated (not in git): `index.min.php` — deploy artifact from `scripts/build-min.php`. Rebuild after changing `index.php` before shipping or tagging a release.

When both deploy files exist, `index.php` redirects GET requests to `index.min.php` (query string preserved). In-place updates download and replace **both** `index.php` and `index.min.php` from GitHub release assets.

## How it works

- **Listing root** — Defaults to `__DIR__` (the script folder). Optional `listing_from_document_root` uses `resolveListingBaseDir()` with `DOCUMENT_ROOT` heuristics (web root, or its parent for symlink/subfolder cases) so sibling directories can be listed.
- **Navigation** — Subfolders use `?path=subfolder`. Breadcrumbs and a `..` row go up. Path traversal (`..`, null bytes) is rejected; resolved paths must stay under the base unless `allow_open_symlinks_outside` is enabled.
- **Preview** — Text-like files open in a modal via `?content=1` (JSON API). Markdown (`.md`, `.markdown`) is rendered to HTML in the modal (and on share landing pages). highlight.js provides syntax highlighting.
- **Uploads** — Optional, session-authenticated. First visit can run a setup wizard that stores credentials in `.dirindex.sqlite` (or `.dirindex.json` without SQLite). Setup requires the one-time code from `.dirindex-setup-code-<random>.php` (created by `dirindexSetupCodes()`, deleted after setup and on reset; the random name keeps its URL unguessable). CSRF tokens protect all POST actions.
- **Create entries** — Signed-in admins can create empty folders (`mkdir`) and files in the current listing directory via `create_entry` POST when `create_enabled` is true (default). Uses `cleanUploadFilename()` and blocks hidden storage names (`.dirindex.sqlite`, etc.). Independent of `upload_enabled`; toggle in Settings → Server settings.
- **Access control** — Optional IP whitelist/blacklist with CIDR support; optional path whitelist/blacklist with folder-prefix and basename rules; optional `ip_header` for reverse proxies.
- **Share links** — Token-based public links stored in `.dirindex.sqlite` (`shares` table). Valid `?share=TOKEN` requests bypass IP and path access checks. File shares render a download landing page; directory shares scope listing navigation to the shared folder. File shares also expose a separate forced download URL (`?share=TOKEN&download=1`) for copy/show in the create banner, Shared links list, listing row actions, and file modal (distinct from the landing share link). Create/revoke requires admin session + CSRF; viewing is read-only (POST blocked in share mode).

## Development and testing

```sh
# Run a local PHP built-in server from the repo root
php -S localhost:8080

# Open http://localhost:8080/index.php

# Build index.min.php for release (CSS/JS/HTML/comment minification)
php scripts/build-min.php

# Local CI (build, syntax, staleness)
php scripts/ci.php

# Install local hooks (one-time per clone: git pushdev → push + dev release; pull/checkout → rebuild min)
php scripts/install-hooks.php

# Publish rolling dev release manually (optional if hooks installed)
php scripts/dev-release.php

# Tag, push, and publish a stable release (prompts for version if omitted)
php scripts/release.php

# Generate a password hash for manual config
php -r "echo password_hash('change-me', PASSWORD_DEFAULT), PHP_EOL;"
```

### `index.min.php` build

`scripts/build-min.php` reads `index.php` and writes `index.min.php`. It:

- Strips PHP comments from the main logic block and inline `<?php … ?>` snippets
- Minifies inline `<style>` / `<script>` blocks and `$css = '…'` string literals
- Collapses HTML whitespace outside `<pre>`, `<textarea>`, `<script>`, and `<style>`
- Preserves required whitespace after inline `<?php` tags (e.g. `<?php if` must not become `<?phpif`)
- Tracks `<script>` / `<style>` / `<pre>` / `<textarea>` blocks across inline PHP tags: a block split by `<?= … ?>` is minified per fragment (JS keeps line breaks and drops whole-line `//` comments; CSS runs through the CSS minifier) instead of being collapsed as HTML
- Runs `php -l` and rejects broken inline-PHP patterns (`<?phpif`, etc.)

Typical size reduction: ~25% raw, ~10–15% gzipped. Behavior is identical to `index.php`; settings (`.dirindex.sqlite` / `.dirindex.json`) are stored next to whichever file is deployed.

**Remotes:** `origin` → GitLab (`gitlab.kriss.li/kriss/php-dirindex`) is the only remote; push only there. GitHub `Darknetzz/php-dirindex` is a read-only copy kept in sync by a GitLab push mirror (mirror id 7, SSH deploy key, all branches and tags, keep divergent refs on). Never push to GitHub or add it as a remote. The scripts take the GitHub slug from `GITHUB_REPO` in `scripts/common.php`, and `release.php` waits (up to 10 min) for the mirror to copy the new tag before running `gh release`. Default branch is **`dev`**; all work goes there. **`main`** is the latest stable release: only `release.php` moves it (fast-forward), never commit or push to it by hand. Releases are published **locally** with the `gh` CLI (`scripts/release.php`, `scripts/dev-release.php`) — there are no GitHub Actions workflows.

**Dev channel:** Run `php scripts/install-hooks.php` once per clone (hooks are not transferred by `git clone`) so `git pushdev` on `dev` pushes and then runs `php scripts/dev-release.php`; plain `git push` only pushes (git ignores aliases named after built-in commands, so the alias can't be called `push`). The dev release step embeds a short commit ref in `$dirindexBuildRef`, builds `index.min.php`, and updates the rolling prerelease at tag `dev-rolling`. The same installer points `core.hooksPath` at `scripts/githooks`, so `git pull` / branch checkout rebuilds `index.min.php` when needed. The About modal **Dev** channel fetches that release (`/releases/tags/dev-rolling`) and compares build refs for update availability; a build with a lower version than the installed one is never offered. Without an embedded ref, `dirindexGitCheckoutRef()` reads the commit from `.git`, and the `**Same as:** vX.Y.Z` line from `dev-release-notes.php` marks a dev build identical to a stable release. `release.php` also runs `dev-release.php` so the dev build is not left behind a stable release.

When changing inline PHP in HTML templates, run `php scripts/build-min.php` locally and spot-check `index.min.php` in a browser before tagging.

No automated test suite exists. Verify changes manually in a browser: listing, `?path=` navigation, file preview modal, upload flow (if enabled), create folder/file when signed in, symlink/IP/path restrictions, and share links (create, copy, browse, download, expiry/revoke, IP and path bypass).

## Code conventions

- **Monolith** — New behavior belongs in `index.php` unless there is a strong reason to split. Reuse existing helpers (`pathUnderBase`, `h`, `currentListingUrl`, config load/save functions, etc.) rather than duplicating logic.
- **PHP style** — Procedural PHP with named functions (no classes). Use `h()` for HTML escaping. Prefer early `exit` after setting headers for API-style responses.
- **Config** — Defaults live in `$dirindexConfig`; merge order is defaults → stored settings (SQLite or JSON). Legacy `config.php` keys are imported once if missing from storage. Document new keys in `README.md`.
- **POST actions** — Use `action` field values (`setup`, `login`, `logout`, `upload`, `create_entry`, `settings`, `account`). Always validate CSRF. Redirect with flash-style message keys via `redirectToCurrentListing`.
- **Frontend** — Vanilla JS in `<script>` blocks at the bottom of `index.php`. UI preferences (theme, accent, font, density, columns, breadcrumb style) use `localStorage`; the ones that must apply before first paint live in the `dirindexDisplay` head script. Use `--font-ui`, `--font-mono`, `--font-list` and `--accent` in CSS, never a hardcoded font or accent color. External CDN: highlight.js only.

## Security boundaries

Treat these as non-negotiable when making changes:

1. **Path safety** — Never bypass `pathUnderBase()` or `..` / null-byte checks when resolving user-supplied paths.
2. **Symlinks** — Respect `show_symlinks` and `allow_open_symlinks_outside`; do not silently follow links outside the base when disabled.
3. **Uploads** — Require authentication, CSRF, `is_uploaded_file()`, sanitized filenames (`cleanUploadFilename`), and writable-directory checks. Existing files need explicit overwrite confirmation.
4. **Secrets** — Do not commit `.dirindex.sqlite`, `.dirindex.json`, `.dirindex-lockouts.json`, `.dirindex-setup-code-*.php`, or legacy `config.php`. Never show or log the setup code or its file name. Passwords are stored as `password_hash()` output only.
5. **Output** — Escape user-controlled strings in HTML (`h()`). JSON responses use safe encoding flags.
6. **Auth lockout** — Login and setup POST handlers use `dirindexRejectIfLoginLocked()` / `dirindexLoginRecordFailure()`; thresholds in Settings → Security (`login_lockout_enabled`, `login_max_attempts`, `login_lockout_seconds`); state in `.dirindex-lockouts.json` (blocked by `.htaccess`).
7. **Response headers** — `dirindexSendSecurityHeaders()` runs after config load; toggle with `security_headers_enabled` in Settings → Security.
8. **Update checks** — `update_check_requires_auth` restricts `?update_check=1` to signed-in admins when enabled.
9. **Hidden files** — `denyHiddenEntryAccess()` returns 404 for every name in `dirindexIsHiddenListingEntry()` (case-insensitive), also in share mode; run it (or `pathIsHiddenEntry()`) before serving anything about a user-supplied path.

## Common change patterns

- **New config option** — Add default in `$dirindexConfig`, wire through settings save/load, update `README.md`.
- **New previewable file type** — Add extension → highlight.js language mapping in `$textExts` / `$previewExts`.
- **New POST action** — Add handler after existing actions, include CSRF check, redirect with a new `$messageMap` entry. Block POST in share mode (`$inShareMode`).
- **Share links** — Use `dirindexGetSharesPdo()`, `shareUrl()`, `pathWithinShareScope()`. Preserve `share` in URLs via `currentListingUrl()` / `$shareTokenActive`. Binary files in share mode use `?download=1` through `index.php`, not `directEntryUrl()`.
- **UI tweak** — CSS is in the same file; match existing dark/light theme variables and modal patterns.
- **Release minify** — After UI or inline-template changes, run `php scripts/build-min.php` and verify the minified file in a browser. If the build script is changed, test inline `<?php if` / `<?php endif` blocks especially.
- **Changelog** — On every user-visible or notable change, add a bullet under `## [Unreleased]` in `CHANGELOG.md` (sections: Added, Changed, Fixed, Removed, Security). `php scripts/release.php` renames `[Unreleased]` to `[x.y.z] - date`, prepends a fresh empty `[Unreleased]`, commits, then tags.

## What not to do

- Do not edit or commit `index.min.php`; always change `index.php` and rebuild.
- Do not add Composer, npm, or a bundler unless explicitly requested.
- Do not extract into multiple PHP files without a clear maintenance benefit.
- Do not weaken upload or path-traversal checks for convenience.
- Do not add unrelated features (databases beyond SQLite settings, user management beyond single admin, etc.) unless asked.

## Documentation

- **README.md** — End-user setup, config keys, and upload instructions.
- **CHANGELOG.md** — Release notes in [Keep a Changelog](https://keepachangelog.com/) format.

When adding user-visible behavior, update README.md and add an `[Unreleased]` entry to CHANGELOG.md. When adding agent-relevant architecture or workflow notes, update this file.
