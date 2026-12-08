=== WP GitHub Updater ===
Contributors: gavalierm
Tags: github, updater, updates, private repository, deployment
Requires at least: 5.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Native WordPress updates for themes and plugins hosted on GitHub, public or private. One header, push, click Update.

== Description ==

You keep your theme or plugin on GitHub. Your client's site should get the new version without FTP, without SSH and without a paid license.

WP GitHub Updater teaches WordPress where your code lives. Add one header to the theme or plugin, raise the `Version` and push. The site shows the update on **Dashboard > Updates** like any other update, with the familiar **Update now** button.

= Features =

* Updates **themes and plugins** from GitHub through the core update screens.
* Works with **private repositories** (one read-only token in `wp-config.php`).
* **Zero configuration UI**: everything lives in headers you already know from Git Updater.
* **View details** window filled from your `readme.txt`, with icon and banner from `.wordpress-org/`.
* Keeps the installed folder name, so the theme or plugin stays active after the update.
* Sends the token only to the GitHub API of the repositories it manages.
* Caches GitHub responses for an hour; **Check again** refreshes them at once.
* One small PHP file, no dependencies, no tracking, no ads. GPL.

= Prepare a theme =

Add to the header of `style.css`:

`GitHub Theme URI: https://github.com/owner/my-theme`
`Primary Branch: main`

= Prepare a plugin =

Add to the header of the main plugin file:

`GitHub Plugin URI: https://github.com/owner/my-plugin`
`Primary Branch: main`

The files must be in the root of the repository. To release, raise `Version` and push to the branch.

== Installation ==

1. Download `wp-github-updater.zip` from the [latest release](https://github.com/gavalierm/wp-github-updater/releases/latest).
2. Go to **Plugins > Add New > Upload Plugin**, upload the ZIP and activate it.
3. For private repositories add a token to `wp-config.php`: `define( 'WPGHU_GITHUB_TOKEN', 'github_pat_...' );`
4. Open **Dashboard > Updates** and click **Check again**.

The plugin updates itself from GitHub the same way.

== Frequently Asked Questions ==

= Which token do I need for a private repository? =

A [fine-grained personal access token](https://github.com/settings/personal-access-tokens/new) limited to the selected repositories, with **Contents: Read-only** and **Metadata: Read-only**.

= Does it work with public repositories without a token? =

Yes. GitHub allows 60 anonymous API requests per hour per server IP and the plugin caches its requests for an hour.

= When does the update appear? =

When the `Version` header of the file on the branch is higher than the installed version (PHP `version_compare`). WordPress checks twice a day; **Check again** checks immediately.

= Is it on WordPress.org? =

No. The plugin directory does not allow plugins that install updates from other servers, so it is distributed on GitHub.

= Does it support tags, releases, GitLab or Bitbucket? =

Not yet. Updates come from a GitHub branch.

== Screenshots ==

1. A plugin from GitHub on the core Updates screen, with its icon and compatibility.
2. The View details window, filled from the repository's readme.txt.

== Changelog ==

= 1.1.0 =
* "View details" window from readme.txt, with icon and banner.
* Plugin icons on the Updates screen for public repositories.
* WordPress coding standards, uninstall cleanup.

= 1.0.0 =
* First release: theme and plugin updates from public and private GitHub repositories.
