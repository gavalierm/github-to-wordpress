=== GitHub to WordPress Updater ===
Contributors: gavalierm
Tags: github, updates, private repository, deployment, themes
Requires at least: 6.1
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Update your themes and plugins from GitHub, public or private, through the native WordPress update screens.

== Description ==

You keep your theme or plugin on GitHub. Your client's site should get the new version without FTP, without SSH and without a paid license.

GitHub to WordPress Updater connects the two. Point the theme or plugin to its repository with the core `Update URI` header, raise the `Version` and push. The site shows the update on **Dashboard > Updates** like any other update, with the familiar **Update now** button.

**Security: install plugins like this only if you trust them.** Whoever can push to a connected repository can put code on the site. See the FAQ.

= Features =

* Updates **themes and plugins** from GitHub through the core update screens.
* Works with **private repositories** (one read-only token in `wp-config.php`).
* Built on the core **Update URI** header (WordPress 5.8 for plugins, 6.1 for themes), so WordPress.org never overwrites your code with a plugin of the same name.
* **View details** window filled from your `readme.txt`, with icon and banner from `.wordpress-org/`.
* Keeps the installed folder name, so the theme or plugin stays active after the update.
* Sends the token only to the GitHub API of the repositories it manages.
* Caches GitHub responses for an hour; **Check again** refreshes them at once.
* One small PHP file, no settings page, no dependencies, no tracking. GPL.

= Connect a theme =

Add to the header of `style.css`:

`Update URI: https://github.com/owner/my-theme`

= Connect a plugin =

Add to the header of the main plugin file:

`Update URI: https://github.com/owner/my-plugin`

Updates come from the `main` branch. For another branch use `https://github.com/owner/my-plugin/tree/develop`. The files must be in the root of the repository. To release, raise `Version` and push.

== Installation ==

1. Download `github-to-wordpress.zip` from the [latest release](https://github.com/gavalierm/github-to-wordpress/releases/latest).
2. Go to **Plugins > Add New > Upload Plugin**, upload the ZIP and activate it.
3. For private repositories add a token to `wp-config.php`: `define( 'GTWP_GITHUB_TOKEN', 'github_pat_...' );`
4. Open **Dashboard > Updates** and click **Check again**.

The plugin updates itself from GitHub the same way.

== Frequently Asked Questions ==

= Is it safe? =

Only as safe as the people who can push to the repositories. Every plugin runs with the same rights as WordPress, so code installed from GitHub can read and change the database, users, files and the secrets in `wp-config.php`. Anyone with push access to a connected repository, or to this plugin's repository, can put code on the site with the next update. Use two-factor authentication, protect the main branch and check the changes before you click Update now.

**Recommendation: install plugins like this only if you trust them!** – Marcel, creator of the plugin

= Which token do I need for a private repository? =

A [fine-grained personal access token](https://github.com/settings/personal-access-tokens/new) limited to the selected repositories, with **Contents: Read-only** and **Metadata: Read-only**.

= Does it work with public repositories without a token? =

Yes. GitHub allows 60 anonymous API requests per hour per server IP and the plugin caches its requests for an hour.

= When does the update appear? =

When the `Version` header of the file on the branch is higher than the installed version (PHP `version_compare`). WordPress checks twice a day; **Check again** checks immediately.

= Why is this not on the WordPress plugin marketplace? =

Because the WordPress plugin marketplace forbids plugins that pull plugin and theme code directly from other servers, such as GitHub.

= Does it support tags, releases, GitLab or Bitbucket? =

Not yet. Updates come from a GitHub branch.

== Screenshots ==

1. A plugin from GitHub on the core Updates screen, with its icon and compatibility.
2. The View details window, filled from the repository's readme.txt.

== Changelog ==

= 2.0.0 =
* New name: GitHub to WordPress Updater.
* Uses the core `Update URI` header and the `update_plugins_github.com` / `update_themes_github.com` filters. Requires WordPress 6.1.
* Token constant `GTWP_GITHUB_TOKEN`.

= 1.1.0 =
* "View details" window from readme.txt, with icon and banner.
* Plugin icons on the Updates screen for public repositories.

= 1.0.0 =
* First release: theme and plugin updates from public and private GitHub repositories.
