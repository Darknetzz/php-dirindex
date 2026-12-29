<p align="center">
  <img src="https://cdn.roste.org/custom/php-dirindex/images/php-dirindex-banner.png" alt="php-dirindex" width="720">
</p>

# PHP Directory Index

> **Source:** [gitlab.kriss.li/kriss/php-dirindex](https://gitlab.kriss.li/kriss/php-dirindex) on GitLab (issues, merge requests, CI). [github.com/Darknetzz/php-dirindex](https://github.com/Darknetzz/php-dirindex) is a read-only push mirror.

A single-file directory index that lists files and folders in a dark-themed, readable layout.

- **Place** `index.php` (or the smaller `index.min.php` from [releases](https://github.com/Darknetzz/php-dirindex/releases)) in any folder (or document root) and open it in a browser.
- **Lists** the current directory with name, type/extension, size, modified date, owner, and Unix permissions. Directories appear first, then files (alphabetically). Click a column header to sort; use **Reset sort** to restore the default order. Use the search box above the listing to filter the current directory by name or type. Use the **Columns** menu to show or hide optional columns (saved in the browser). After a successful upload or create, matching rows are briefly highlighted.
- **Display** (gear icon → Settings → Display): theme (follow system, light, or dark), accent color (six presets or your own), font (Outfit, system, monospace, or Atkinson Hyperlegible), text size (extra small through extra large), row density, visible columns, and a custom breadcrumb separator — all saved in the browser. The system font loads nothing from Google Fonts.
- **Navigate** subfolders via `?path=subfolder`; breadcrumbs and a ".." row let you go back. Path traversal is restricted to the base directory.
- **Upload** files after setting up the built-in upload login. Upload a single file or an entire folder (preserving subfolders). Existing filenames require confirmation before overwrite. Upload and create names must be safe (letters, numbers, spaces, `. _ - ( ) [ ]`; not `* ? " < > | : \\ /`). Invalid upload names can be renamed via a confirmation prompt.
- **Create** empty folders and files in the current directory when signed in as admin (toolbar buttons in the listing). Same naming rules as uploads.
- **Requires** PHP and a web server. By default the index lists the folder where the script lives. Enable **Use document root as listing base** in Settings → Filesystem to list from the web server root instead (legacy behavior for symlinked or nested installs).

**Settings storage:** Drop in a single PHP file (`index.php` or `index.min.php`). On first run, the setup wizard asks for a one-time **setup code**, then saves upload credentials and other settings locally in the same folder. The code is in a file named `.dirindex-setup-code-<random>.php` next to `index.php`, created when the setup page is first opened and deleted when setup is done. Read it with `cat .dirindex-setup-code-*.php`. Only someone with access to the server can create the admin account. Repeated wrong codes trigger the login lockout; delete `.dirindex-lockouts.json` to clear it before setup is done. You can optionally enable **private-network browsing** during setup (RFC1918, link-local, and IPv6 private ranges). If you complete setup from a public IP, your current address is added to the whitelist automatically so you are not locked out.

- **PDO SQLite available (recommended):** `.dirindex.sqlite` next to the script (upload settings, share links, and UI-managed options).
- **No SQLite:** `.dirindex.json` in the same folder (upload and UI-managed options; share links require SQLite).

Shipped `.htaccess` (Apache) denies direct HTTP access to `.git`, `.dirindex.sqlite` (including `-wal` / `-shm` sidecars), `.dirindex.json`, `.dirindex-lockouts.json` (login rate-limit state), `.dirindex-setup-code-*.php`, and legacy `config.php`. PHP still reads them normally; only browser downloads are blocked. Nginx and `php -S` need equivalent rules if you use those instead.

Failed sign-in attempts are rate-limited per client IP when **Enable login rate limiting** is on (default: **5** failures → **15-minute** lockout). Thresholds are configurable in Settings → Security. Lockout state is stored in `.dirindex-lockouts.json` next to the script.

If you still have a legacy `config.php`, missing keys are imported into the active store on first request. You can delete `config.php` afterward.

**Configurable options** (via the admin settings UI, or by editing `.dirindex.json` when SQLite is unavailable):

| Key | Default | Description |
|-----|---------|-------------|
| `show_symlinks` | `true` | Hide symlinks from the listing when set to `false`. |
| `allow_open_symlinks_outside` | `false` | Allow opening and following symlinks outside the index base. When `false`, a message is shown instead. |
| `upload_enabled` | `false` | Show the upload form when auth credentials are configured. |
| `create_enabled` | `true` | When signed in as admin, show **New folder** / **New file** in the listing toolbar. Independent of `upload_enabled`. |
| `delete_enabled` | `true` | When signed in as admin, show a delete button on each listing row. Requires confirmation; folders are removed recursively. |
| `browse_requires_auth` | `false` | When `true`, visitors must sign in to browse listings or open files through the index. Share links are not affected. |
| `auth_username` | — | Admin login username. |
| `auth_password_hash` | — | Password hash from `password_hash()` (not plain text). |
| `upload_max_bytes` | `0` | Per-file upload limit in bytes; `0` uses PHP/web-server limits. |
| `path_whitelist` | `[]` | When non-empty, only matching paths are visible/browsable (see below). |
| `path_blacklist` | `[]` | Matching paths hidden from listings and blocked from index access (see below). |
| `web_root_url` | *(auto)* | Public URL base for **Open in new tab** links to files and folders (absolute URL or path from the site root). Saved during setup from the current request; leave empty in Settings to keep auto-detecting from the index script path. |
| `listing_from_document_root` | `false` | When `true`, the listing root follows `DOCUMENT_ROOT` heuristics (web root, or its parent when the script is in or symlinked from the doc root). When `false`, the listing root is the folder containing `index.php`. |
| `image_preview_enabled` | `true` | When `false`, image files open in the binary download dialog instead of the preview modal. |
| `markdown_preview_enabled` | `true` | When `false`, `.md` and `.markdown` files open as syntax-highlighted source instead of rendered HTML in the preview modal and on share landing pages. |
| `preview_blocklist` | `["php"]` | File extensions (without dots) that must not be previewed in the modal or on share landing pages; matching files open as binary instead. |
| `hash_sha256_sha512_enabled` | `false` | When `true`, the file info modal can compute SHA-256 and SHA-512 in addition to CRC32, MD5, and SHA-1. Disabled by default because the stronger digests are much slower on large files. |
| `login_lockout_enabled` | `true` | When `true`, failed sign-in and setup attempts are rate-limited per client IP. |
| `login_max_attempts` | `5` | Consecutive failures before lockout (1–100). |
| `login_lockout_seconds` | `900` | Lockout duration in seconds (60–86400). |
| `security_headers_enabled` | `true` | When `true`, send CSP, `X-Frame-Options`, `Referrer-Policy`, and related headers on every response. |
| `update_check_requires_auth` | `false` | When `true`, the About modal’s update check requires an admin session. |

**Security** (Settings → Security when signed in as admin):

- **Login rate limiting** — configurable thresholds; lockout state in `.dirindex-lockouts.json` (blocked by `.htaccess`). Use **Settings → Login lockouts → Clear all login lockouts** to reset IP blocks.

**Path access** (Settings → Server settings when signed in as admin):

- One relative path per line (from the index root). Lines starting with `#` are ignored.
- **Folder path** (trailing slash or contains `/`, e.g. `public/` or `backups/old`): matches that path and everything beneath it.
- **Name rule** (no slash, e.g. `.git` or `.env`): matches any file or folder with that name anywhere in the tree.
- **Wildcards** — `*` (within one path segment), `?` (one character), `[…]` (character class), and `**` (match across `/`, e.g. `logs/**` or `backups/**/cache`). Examples: `*.log`, `*.tmp`, `public/*.html`, `src/**/test_*.php`.
- **Path blacklist** — matching paths are omitted from listings and cannot be opened, previewed, downloaded, uploaded to, or shared through the index (unless opened via a valid share link).
- **Path whitelist** — when non-empty, only whitelisted paths (and parent folders needed to reach them) are visible and browsable; everything else is hidden/blocked. When empty, no whitelist restriction applies (blacklist still applies).
- Legacy `hidden_paths` values are treated as `path_blacklist` until settings are saved again.
- This applies to the directory index only; protect sensitive files at the web-server level if they must not be reachable by direct URL.

**Access control** (Settings → Server settings when signed in as admin):

- **IP whitelist** — one IP or CIDR per line (e.g. `192.168.0.0/16`). If non-empty, only these addresses may browse the index; others get 403. Loopback (`127.0.0.0/8`, `::1`) is always allowed so local access and `php -S` still work.
- **IP blacklist** — one IP or CIDR per line. Matching addresses are denied unless they open a valid share link. Loopback is never blocked.
- **Client IP header** — when behind a reverse proxy, choose the header that carries the real client IP (e.g. X-Forwarded-For). If unset and the connection comes from a private/local address (typical reverse-proxy setup), the app automatically uses `X-Real-IP` or `X-Forwarded-For` instead of the proxy's `REMOTE_ADDR`.

These keys can also be edited in `.dirindex.sqlite` or `.dirindex.json` if needed.

**Reset:** Signed-in admins can use **Settings → Reset** to delete the settings file and return to first-run setup (admin account, access rules, and share links are removed; indexed files are not deleted). Finishing setup again needs a new setup code from the server.

**Share links:** When signed in as admin (and PDO SQLite is available), use the share button on any file or folder to create a public link. Share links use a secret token in the URL (`?share=…`) and **bypass IP and path whitelist/blacklist** so recipients outside your network can view the shared item. Directory shares allow browsing inside that folder only; file shares open a landing page with a download button (text and image files may also show a preview when enabled). Optional expiry: never, 1 day, 7 days, or 30 days. Revoke links from the **Shared links** button (link icon) in the page header.

For **file** shares you can copy two URLs separately (create banner, Shared links, listing hover actions, and file modal): the **share link** (landing page) and the **download link** (forced download via `download=1`, still requires the share token). If no share exists yet, the copy actions open the create-share dialog first.

Example URLs:

- File: `index.php?share=TOKEN` (landing page), `index.php?share=TOKEN&download=1` (download)
- Directory: `index.php?share=TOKEN`, `index.php?share=TOKEN&path=shared/subfolder`

To create a password hash manually:

```sh
php -r "echo password_hash('change-me', PASSWORD_DEFAULT), PHP_EOL;"
```

PHP settings such as `upload_max_filesize`, `post_max_size`, and `max_file_uploads` still apply. If a request exceeds `post_max_size`, PHP discards the body and the app reports that the upload is too large for `post_max_size` (raise both `post_max_size` and `upload_max_filesize` for large files). Folder uploads are limited to 500 files per request; empty subfolders are not uploaded (only files).

**Updates:** Open **About** (footer version link or toolbar info icon), choose **Stable** or **Dev** channel, and use **Check for updates**. **Stable** compares your semver with the [latest tagged release](https://github.com/Darknetzz/php-dirindex/releases). **Dev** tracks the rolling [dev prerelease](https://github.com/Darknetzz/php-dirindex/releases/tag/dev-rolling) built from the `dev` branch (compares embedded build refs; a git checkout uses its own commit; a dev build with a lower version than yours, or the same code as your stable release, is not offered). When an update is available, signed-in admins can **Update now** to replace both `index.php` and `index.min.php` in place (PHP must be able to write the script directory; outbound HTTPS to GitHub is required). **Changelog** opens an in-app modal with the rendered release notes (from a local `CHANGELOG.md` when present, otherwise from GitHub).

No dependencies—just drop the file and run.

## `index.php` vs `index.min.php`

Both files are the same application. Use whichever fits your workflow:

| | `index.php` | `index.min.php` |
|--|-------------|-----------------|
| **Purpose** | Development and patching | Smaller production drop-in |
| **Size** | Full source (~200 KB) | Minified (~145 KB; ~10–15% smaller over gzip) |
| **Readable** | Yes | No (minified CSS, JS, HTML; stripped comments) |
| **In git** | Yes | No (built at release time) |

`index.min.php` is generated from `index.php` — like `app.min.js` beside `app.js`. Settings (`.dirindex.sqlite` / `.dirindex.json`) are created next to whichever filename you deploy; the app does not require the file to be named `index.php`.

If both files are present, visiting `index.php` in a browser redirects to `index.min.php` for GET requests (bookmarks and links can still use either name; POST actions such as sign-in must target the file that handles the request).

**Download:** GitHub Releases include both files and a zip. **Build locally:**

```sh
php scripts/build-min.php          # writes index.min.php
php scripts/build-min.php --check  # exit 1 if index.min.php is missing or stale
```

Requires PHP only (no npm). After editing `index.php`, rebuild before shipping `index.min.php`.

## Development and releases

One remote: **GitLab** (`origin`) is the source of truth. GitHub (`Darknetzz/php-dirindex`) is a read-only push mirror configured on the GitLab project, used for public visibility and releases. Push to `origin` only; the mirror updates GitHub within a few minutes.

**One-time hooks** (run after every fresh clone — git does not copy hooks):

```sh
php scripts/install-hooks.php
```

That installs:

- a `git pushdev` alias that pushes and, on `dev`, publishes the rolling GitHub prerelease (requires `gh`)
- `core.hooksPath` → `scripts/githooks` so `git pull` / branch checkout rebuilds `index.min.php` when `index.php` or `scripts/build-min.php` changed (or when the min file is missing)

**Day-to-day** (default branch is `dev`):

```sh
git pushdev origin dev
```

`git pushdev` takes the same arguments as `git push`; after a successful push on `dev` it also runs `php scripts/dev-release.php` (updates the GitHub `dev` prerelease). Plain `git push` only pushes. Skip a min rebuild once: `SKIP_MIN_BUILD=1 git pull …`.

**Local checks** (replaces GitHub Actions CI — no Actions minutes used):

```sh
php scripts/ci.php
```

Requires PHP only. Run before pushing when you want the same build + syntax checks the old workflow ran.

**Rolling dev release** (About → Dev channel): automatic after each stable release and after each `git pushdev` on `dev`, or run manually:

```sh
php scripts/dev-release.php
```

Embeds the current commit ref in release artifacts, builds `index.min.php`, moves the `dev-rolling` tag to the pushed commit (on GitHub first, then on `origin`, so the push mirror has nothing to sync), and publishes/updates the `dev-rolling` prerelease on GitHub via `gh`. The commit must already be on `origin`.

**Stable release** (tags + GitHub Release assets; requires `gh`):

```sh
php scripts/release.php                    # prompt; defaults to last tag + 1 patch (v1.0.0 → v1.0.1)
php scripts/release.php v1.0.0
php scripts/release.php v1.2.0 "Optional tag message"
php scripts/release.php --dry-run          # preview only
```

The script finalizes `CHANGELOG.md` (moves `[Unreleased]` notes under the new version), commits that update, runs `scripts/build-min.php`, creates an annotated tag (message defaults to that version's CHANGELOG section), pushes `dev` if needed, pushes the tag to GitLab (`origin`), moves `main` to the released commit, waits for the push mirror to copy the tag to GitHub, then publishes `index.php`, `index.min.php`, and a zip to the GitHub Release page via `gh`. Run it from the `dev` branch. `main` always holds the latest stable release: don't commit to it directly, or the script stops until those commits are merged into `dev`.

Release notes live in [CHANGELOG.md](CHANGELOG.md). Add bullets under `## [Unreleased]` as you make changes.

## License

Copyright (C) 2026 Kristian Røste

[AGPL-3.0-or-later](LICENSE): use, change and share it freely, but if you distribute a modified version, or let others use one over a network, you must offer them its source under the same license.
