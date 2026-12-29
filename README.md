# Tinypath

> URL shortener for WordPress — short links on your own domain, like Bitly but self-hosted.

[![License: GPL v2+](https://img.shields.io/badge/License-GPL%20v2+-blue.svg)](https://www.gnu.org/licenses/gpl-2.0)
![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-blue)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-purple)

## Description

Tinypath turns the domain WordPress runs on into a URL shortener. Create short links such as `example.com/download/brochure`, redirect them to any URL and see how often they are used. The target can be changed at any time without touching the printed or shared short link.

## Features

- **Short links** with custom or random slugs. Slashes are allowed (`download/brochure`), upper and lower case are treated the same when a link is opened.
- **Redirection methods** — 301, 302, 307 or HTML meta refresh.
- **Click counter** — optionally ignores bots and link previews. Prefetch and `HEAD` requests are never counted.
- **Link options** — title, anchor text, new window, nofollow, forward GET parameters, remove referrer.
- **Categories**, search, sorting and bulk delete in the link list.
- **Copy field** — copy each link as URL, HTML or shortcode.
- **CSV import** — create or update many links at once, with a sample file to download.
- **Link defaults** — preselected options for new links.
- **Protection against mistakes** — duplicate slugs, WordPress paths, existing files and links to themselves are rejected; a warning is shown if a short link hides an existing page.
- **AI access** — manage short links through an MCP plugin (WordPress 6.9+).
- **Unified admin design** based on WP-Backend UI. German translation included.

## Requirements

- WordPress 6.0 or higher with pretty permalinks (any structure except "Plain")
- PHP 7.4 or higher
- Bundled, nothing to install: [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) 5.7 and WP-Backend UI 1.0.2

## Installation

1. Download `tinypath.zip` from the [Releases page](https://github.com/mrclksr2409/Tinypath/releases).
2. Upload it via **Plugins → Add New → Upload Plugin**.
3. Activate the plugin.

## Usage

1. Go to **Tinypath → Add New**, enter the short link (or leave it empty for a random one) and the target URL.
2. Copy the link from the list under **Tinypath → All Links**.
3. Set the defaults for new links under **Tinypath → Settings**.

### CSV import

Under **Tinypath → Import** you can download a sample CSV and upload your own file. The first row contains the column names; only `target_url` is required and the order does not matter.

| Column | Content | If empty (new link) |
|---|---|---|
| `slug` | Short link without the domain, e.g. `download/brochure` | Random short link |
| `target_url` | Target URL, or a path on this site such as `/contact` | Not allowed |
| `redirect_type` | `301`, `302`, `307` or `meta` | Default from the settings |
| `title` | Title attribute | No title |
| `anchor_text` | Link text for the shortcode | Short URL is shown |
| `new_window`, `nofollow`, `forward_params`, `no_referrer` | `1` or `0` (also yes/no, true/false) | Default from the settings |
| `categories` | Category names separated by commas, missing ones are created | No category |

- Semicolon, comma and tab are detected as delimiters, UTF-8 and Windows-1252 as encodings.
- Links that already exist are skipped, or updated if **Update existing links** is enabled. When updating, empty cells keep the current value.
- Rows with errors are listed with their row number, all other rows are imported.
- Rows without a `slug` create a new random short link on every import.

### Shortcode

```
[tinypath id="12"]
[tinypath id="12"]Download our brochure[/tinypath]
[tinypath slug="download/brochure"]
```

Without its own text, the anchor text of the link is used, then the short URL.

### AI access (MCP)

On WordPress 6.9 and higher, Tinypath registers its functions with the Abilities API. A plugin that offers abilities as MCP tools, such as [Easy MCP AI](https://docs.easymcpai.com/), makes them available to AI clients. Tinypath itself opens no additional access to the site.

| Ability | Purpose | Access |
|---|---|---|
| `tinypath/links-query` | Search, filter and sort links, including click counts | Read |
| `tinypath/categories-query` | List link categories | Read |
| `tinypath/link-create` | Create a short link | Write |
| `tinypath/link-update` | Change the submitted fields of a link | Write |
| `tinypath/link-delete` | Delete a link permanently | Destructive |

All abilities require the capability `manage_options`, like the admin pages. In Easy MCP AI you switch them on and off under **Easy MCP AI → Tools**; with its default settings, the two read abilities are switched on automatically and the others stay off until you enable them.

### Good to know

- Short links take precedence over posts and pages with the same address.
- Redirects are sent with `Cache-Control: no-store`, so browsers do not cache 301 redirects: every click is counted and a changed target works immediately.
- Files and directories that exist on the server are delivered by the web server and never reach the plugin.
- Links are kept when the plugin is deleted, unless **Settings → Delete all data** is enabled.

## Updates

This plugin uses the [Plugin Update Checker](https://github.com/YahnisElsts/plugin-update-checker) library to deliver updates directly from GitHub. WordPress checks automatically (every 12 hours by default) and shows updates on the standard **Dashboard → Updates** screen. You can trigger a manual check via **Plugins → Check for updates**.

Under **Tinypath → Settings → Update Channel** you can choose the source:

- **Stable** (default) — GitHub Releases of the `main` branch.
- **Beta** — the current head of the `beta` branch. An update is offered as soon as the `Version` header in `tinypath.php` on `beta` is higher than the installed version.

Switching back from beta to stable does not downgrade; the next stable release is installed once its version is higher.

Releases are built by `.github/workflows/release.yml`: pushing a tag `vX.Y.Z` creates `tinypath.zip` and attaches it to the GitHub release of that tag.

## Hooks & Filters

| Hook | Type | Parameters | Description |
|---|---|---|---|
| `tinypath_link_saved` | action | `$id, $row` | Fires after a link was created or updated. |
| `tinypath_redirect_url` | filter | `$target, $link` | Target URL right before the redirect. |
| `tinypath_count_click` | filter | `$count, $user_agent` | Whether the current request is counted. |
| `tinypath_is_reserved_slug` | filter | `$reserved, $slug` | Whether a slug cannot be used. |

## Changelog

### 0.3.0 — 2026-12-29

- Abilities for AI clients: find, create, change and delete short links through an MCP plugin (WordPress 6.9+).

### 0.2.0 — 2026-12-25

- CSV import for short links with a sample file.

### 0.1.0 — 2026-12-23

- Initial beta: short links, redirects, click counter, categories, shortcode, link defaults, update channels (stable/beta).

## License

GPL-2.0-or-later
