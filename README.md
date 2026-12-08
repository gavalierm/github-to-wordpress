# WP GitHub Updater

A small, free WordPress plugin that installs updates of your **themes and plugins straight from GitHub** – public or private repositories – through the normal *Dashboard → Updates* screen. No license, no account, one PHP file.

## How it works

1. The plugin looks for the header `GitHub Theme URI` (in a theme's `style.css`) or `GitHub Plugin URI` (in a plugin's main file).
2. When WordPress checks for updates, it reads the `Version` header of that file on the repository branch (`Primary Branch`, default `main`) via the GitHub API. The result is cached for one hour; *Check again* on the Updates screen refreshes it.
3. If the remote version is higher than the installed one (`version_compare`), WordPress offers the update. The package is the ZIP of the branch; the downloaded folder is renamed back to the installed folder name.

The headers are the same ones used by [Git Updater](https://git-updater.com), so a theme or plugin prepared for it works here too.

## Install

1. Download the ZIP of this repository (*Code → Download ZIP*) or the latest release.
2. *Plugins → Add New → Upload Plugin*, upload it, activate.
3. The plugin updates itself from this repository the same way.

## Prepare a theme or plugin

Theme `style.css`:

```css
/*
Theme Name: My Theme
Version: 1.0.0
GitHub Theme URI: https://github.com/owner/my-theme
Primary Branch: main
*/
```

Plugin main file:

```php
/**
 * Plugin Name: My Plugin
 * Version: 1.0.0
 * GitHub Plugin URI: https://github.com/owner/my-plugin
 * Primary Branch: main
 */
```

The theme or plugin files must be in the root of the repository. To release a new version, raise `Version` and push to the branch.

## Private repositories

Add a GitHub token to `wp-config.php`:

```php
define('WPGHU_GITHUB_TOKEN', 'github_pat_...');
```

Create a [fine-grained token](https://github.com/settings/personal-access-tokens/new) with access to the selected repositories only and the permissions **Contents: Read-only** and **Metadata: Read-only**. The token is sent only to the GitHub API URLs of the repositories this plugin manages. Public repositories need no token (GitHub allows 60 anonymous API requests per hour per server IP).

## Limits

- GitHub only; updates come from a branch (no tags or release assets).
- A single-file plugin (not in its own folder) is skipped.
- The whole repository content is installed, so keep development files out of it or accept them on the server.

## License

GPL-2.0-or-later
