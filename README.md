<p align="center">
  <img src=".wordpress-org/social-preview.png" alt="WP GitHub Updater: native WordPress updates straight from GitHub" width="100%">
</p>

<p align="center">
  <a href="https://github.com/gavalierm/wp-github-updater/releases/latest"><img alt="Latest release" src="https://img.shields.io/github/v/release/gavalierm/wp-github-updater?label=release&color=2f81f7"></a>
  <img alt="WordPress 5.9+" src="https://img.shields.io/badge/WordPress-5.9%2B-21759b?logo=wordpress">
  <img alt="PHP 7.4+" src="https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white">
  <a href="LICENSE"><img alt="License GPL-2.0-or-later" src="https://img.shields.io/badge/license-GPL--2.0--or--later-3fb950"></a>
  <a href="https://github.com/gavalierm/wp-github-updater/stargazers"><img alt="GitHub stars" src="https://img.shields.io/github/stars/gavalierm/wp-github-updater?style=flat&color=f6c445"></a>
</p>

<h3 align="center">Push to GitHub. Click <em>Update now</em> in WordPress. Done.</h3>

<p align="center">
  A free, single-file plugin that gives your GitHub-hosted <b>themes and plugins</b> the same one-click updates as anything from WordPress.org,
  <b>private repositories included</b>. No FTP, no SSH, no license keys.
</p>

---

## Why

You build a theme or plugin for a client and keep it on GitHub. Every change then means FTP uploads, SSH access to someone else's hosting, or a paid updater.

WP GitHub Updater makes WordPress itself watch your repository. Raise the `Version`, push, and the site offers the update on **Dashboard → Updates**, right next to core and WordPress.org updates.

<p align="center">
  <img src=".wordpress-org/screenshot-1.png" alt="A plugin from GitHub on the WordPress Updates screen" width="85%">
</p>

<details>
<summary><b>And the familiar <i>View details</i> window, filled from your <code>readme.txt</code></b></summary>
<p align="center"><img src=".wordpress-org/screenshot-2.png" alt="View details window of a GitHub plugin" width="60%"></p>
</details>

## Quick start

**1. Install the plugin** – download [`wp-github-updater.zip`](https://github.com/gavalierm/wp-github-updater/releases/latest/download/wp-github-updater.zip), then *Plugins → Add New → Upload Plugin* and activate.

**2. Point your theme or plugin to its repository** – add two lines to the header:

```css
/* style.css of your theme */
/*
Theme Name:       Client Theme
Version:          2.1.0
GitHub Theme URI: https://github.com/you/client-theme
Primary Branch:   main
*/
```

```php
<?php
/**
 * Plugin Name:       My Plugin
 * Version:           1.5.0
 * GitHub Plugin URI: https://github.com/you/my-plugin
 * Primary Branch:    main
 */
```

**3. Private repository?** Add a read-only token to `wp-config.php`:

```php
define( 'WPGHU_GITHUB_TOKEN', 'github_pat_...' );
```

**4. Release** – bump `Version`, `git push`. The site shows the update within an hour, or right away after *Check again*.

## Features

|   |   |
|---|---|
| 🔄 **Native updates** | Uses the core update screens, bulk updates and the *Update now* button. Nothing new to learn. |
| 🔒 **Private repos** | One fine-grained, read-only token. It is sent only to the GitHub API of the repositories this plugin manages. |
| 🎨 **Themes and plugins** | Both are supported, any number of them, each from its own repository and branch. |
| 📄 **View details** | The core details window is filled from your `readme.txt`, with icon and banner from `.wordpress-org/`. |
| 📁 **Keeps the folder name** | GitHub archives unpack to `owner-repo-sha/`; the plugin renames them back, so nothing gets deactivated or duplicated. |
| ⚡ **Light** | One PHP file, no settings page, no dependencies, no tracking. GitHub responses are cached for an hour. |
| 🤝 **Git Updater headers** | Uses the same `GitHub Theme URI`, `GitHub Plugin URI` and `Primary Branch` headers, so existing projects work as they are. |
| ♻️ **Updates itself** | The plugin is managed by its own header, so new releases arrive the same way. |

## How it works

```mermaid
flowchart LR
    A[WordPress checks for updates] --> B[Reads Version of style.css / plugin file<br/>on the GitHub branch]
    B -->|higher than installed| C[Update offered on Dashboard → Updates]
    C --> D[Downloads the branch ZIP<br/>and keeps the folder name]
```

## Token for private repositories

Create a [fine-grained personal access token](https://github.com/settings/personal-access-tokens/new):

- **Repository access:** only the repositories the site needs
- **Permissions:** `Contents: Read-only`, `Metadata: Read-only`

Public repositories need no token. GitHub allows 60 anonymous API requests per hour per server IP and the plugin caches its requests.

## FAQ

<details>
<summary><b>Why is it not on WordPress.org?</b></summary>

The plugin directory does not allow plugins that install or update code from servers other than WordPress.org ([guideline 8](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/)). An updater from GitHub cannot be listed there by design, so it lives here.
</details>

<details>
<summary><b>When does an update show up?</b></summary>

When the `Version` header on the branch is higher than the installed one (PHP `version_compare`). WordPress checks twice a day; *Dashboard → Updates → Check again* checks immediately.
</details>

<details>
<summary><b>Can I keep development files out of the site?</b></summary>

Yes. Mark them `export-ignore` in `.gitattributes`. GitHub leaves them out of the ZIP that WordPress installs.
</details>

<details>
<summary><b>Does it support tags, releases, GitLab or Bitbucket?</b></summary>

Not yet. Updates come from a GitHub branch. Issues and pull requests are welcome.
</details>

## Contributing

Bug reports, ideas and pull requests are welcome in [Issues](https://github.com/gavalierm/wp-github-updater/issues). To publish a release, update `Version` in the plugin header, `Stable tag` and the changelog in `readme.txt`, then push a tag `vX.Y.Z`. The release workflow builds `wp-github-updater.zip`.

---

<p align="center">
  If it saves you an FTP session, please <a href="https://github.com/gavalierm/wp-github-updater/stargazers">⭐ star the repository</a>. It helps others find it.
</p>

<p align="center"><sub>GPL-2.0-or-later · made by <a href="https://github.com/gavalierm">@gavalierm</a></sub></p>
