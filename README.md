<p align="center">
  <img src=".wordpress-org/hero-github-to-wordpress-2.png" alt="GitHub to WordPress Updater: update your themes and plugins from GitHub" width="100%">
</p>

<p align="center">
  <a href="https://github.com/gavalierm/github-to-wordpress/releases/latest"><img alt="Latest release" src="https://img.shields.io/github/v/release/gavalierm/github-to-wordpress?label=release&color=2f81f7"></a>
  <img alt="WordPress 6.1+" src="https://img.shields.io/badge/WordPress-6.1%2B-21759b?logo=wordpress">
  <img alt="PHP 7.4+" src="https://img.shields.io/badge/PHP-7.4%2B-777bb4?logo=php&logoColor=white">
  <a href="LICENSE"><img alt="License GPL-2.0-or-later" src="https://img.shields.io/badge/license-GPL--2.0--or--later-3fb950"></a>
  <a href="https://github.com/gavalierm/github-to-wordpress/stargazers"><img alt="GitHub stars" src="https://img.shields.io/github/stars/gavalierm/github-to-wordpress?style=flat&color=f6c445"></a>
</p>

<h3 align="center">Push to GitHub. Click <em>Update now</em> in WordPress. Done.</h3>

<p align="center">
  A free, single-file plugin that brings your <b>themes and plugins from GitHub to WordPress</b> with the same one-click updates as anything from WordPress.org,
  <b>private repositories included</b>. No FTP, no SSH, no license keys.
</p>

> [!WARNING]
> **Recommendation: install plugins like this only if you trust them!**
> An updater installs code from GitHub straight into WordPress. Whoever can push to a connected repository can reach your client's data. [Read why ↓](#%EF%B8%8F-security-trust-before-you-install)
>
> — Marcel, creator of the plugin

---

## Why

You build a theme or plugin for a client and keep it on GitHub. Every change then means FTP uploads, SSH access to someone else's hosting, or a paid service.

GitHub to WordPress Updater makes WordPress itself watch your repository. Raise the `Version`, push, and the site offers the update on **Dashboard → Updates**, right next to core and WordPress.org updates.

<p align="center">
  <img src=".wordpress-org/screenshot-1.png" alt="A plugin from GitHub on the WordPress Updates screen" width="85%">
</p>

<details>
<summary><b>And the familiar <i>View details</i> window, filled from your <code>readme.txt</code></b></summary>
<p align="center"><img src=".wordpress-org/screenshot-2.png" alt="View details window of a GitHub plugin" width="60%"></p>
</details>

## Quick start

**1. Install the plugin** – download [`github-to-wordpress.zip`](https://github.com/gavalierm/github-to-wordpress/releases/latest/download/github-to-wordpress.zip), then *Plugins → Add New → Upload Plugin* and activate.

**2. Point your theme or plugin to its repository** – one line in the header, the core `Update URI` field:

```css
/* style.css of your theme */
/*
Theme Name: Client Theme
Version:    2.1.0
Update URI: https://github.com/you/client-theme
*/
```

```php
<?php
/**
 * Plugin Name: My Plugin
 * Version:     1.5.0
 * Update URI:  https://github.com/you/my-plugin
 */
```

Updates come from `main`. Another branch? Use `https://github.com/you/my-plugin/tree/develop`.

**3. Private repository?** Add a read-only token to `wp-config.php`:

```php
define( 'GTWP_GITHUB_TOKEN', 'github_pat_...' );
```

**4. Release** – bump `Version`, `git push`. The site shows the update within an hour, or right away after *Check again*.

## Features

|   |   |
|---|---|
| 🔄 **Native updates** | Uses the core update screens, bulk updates and the *Update now* button. Nothing new to learn. |
| 🧩 **Built on core** | Uses the official `Update URI` header and the `update_plugins_github.com` / `update_themes_github.com` filters. WordPress.org never overwrites your code with a plugin of the same name. |
| 🔒 **Private repos** | One fine-grained, read-only token. It is sent only to the GitHub API of the repositories this plugin manages. |
| 🎨 **Themes and plugins** | Both are supported, any number of them, each from its own repository and branch. |
| 📄 **View details** | The core details window is filled from your `readme.txt`, with icon and banner from `.wordpress-org/`. |
| 📁 **Keeps the folder name** | GitHub archives unpack to `owner-repo-sha/`; the plugin renames them back, so nothing gets deactivated or duplicated. |
| ⚡ **Light** | One PHP file, no settings page, no dependencies, no tracking. GitHub responses are cached for an hour. |
| ♻️ **Updates itself** | The plugin points to its own repository, so new releases arrive the same way. |

## How it works

```mermaid
flowchart LR
    A[WordPress checks for updates] --> B[Update URI points to github.com]
    B --> C[Reads Version of style.css / plugin file<br/>on the branch]
    C -->|higher than installed| D[Update offered on Dashboard → Updates]
    D --> E[Downloads the branch ZIP<br/>and keeps the folder name]
```

## ⚠️ Security: trust before you install

<p align="center">
  <img src=".github/security-risk.png" alt="One push to GitHub means code running on every connected site and access to client data" width="100%">
</p>

Every WordPress plugin runs as PHP with the same rights as WordPress itself. It can read and change the database, users, orders, uploaded files and the secrets in `wp-config.php`.

An updater adds one more door: **it installs whatever is on the branch of a connected repository**. So anyone who can push there, whether the author, a collaborator or an attacker with a stolen GitHub account, can put code on your client's site with the next *Update now*. This applies to every repository you connect **and to this plugin itself**, which updates from this repository.

**How to stay safe**

- Install this plugin, and any plugin like it, only if you trust its author and everyone with push access to the connected repositories.
- Protect those GitHub accounts with two-factor authentication and protect the `main` branch.
- Look at what changed on GitHub before you click *Update now*, and leave automatic updates off for these items.
- Give the token **read-only** access to only the repositories the site needs. If the site leaks it, it exposes code, not write access.

> **Recommendation: install plugins like this only if you trust them!**
> — Marcel, creator of the plugin

## Token for private repositories

Create a [fine-grained personal access token](https://github.com/settings/personal-access-tokens/new):

- **Repository access:** only the repositories the site needs
- **Permissions:** `Contents: Read-only`, `Metadata: Read-only`

Public repositories need no token. GitHub allows 60 anonymous API requests per hour per server IP and the plugin caches its requests.

## FAQ

<details>
<summary><b>Why is this not on the WordPress plugin marketplace?</b></summary>

Because the WordPress plugin marketplace forbids plugins that pull plugin and theme code directly from other servers, such as GitHub ([guideline 8](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/)).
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

Bug reports, ideas and pull requests are welcome in [Issues](https://github.com/gavalierm/github-to-wordpress/issues). To publish a release, update `Version` in the plugin header, `Stable tag` and the changelog in `readme.txt`, then push a tag `vX.Y.Z`. The release workflow builds `github-to-wordpress.zip`.

---

<p align="center">
  If it saves you an FTP session, please <a href="https://github.com/gavalierm/github-to-wordpress/stargazers">⭐ star the repository</a>. It helps others find it.
</p>

<p align="center"><sub>GPL-2.0-or-later · made by <a href="https://github.com/gavalierm">@gavalierm</a></sub></p>
