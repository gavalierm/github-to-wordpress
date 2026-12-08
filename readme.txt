=== GitHub to WordPress Updater ===
Contributors: gavalierm
Tags: github, updates, private repository, deployment, themes
Requires at least: 6.1
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Update your themes and plugins from GitHub, public or private, through the native WordPress update screens.

== Description ==

You keep your theme or plugin on GitHub. Your client's site should get the new version without FTP, without SSH and without a paid license.

GitHub to WordPress Updater connects the two. Point the theme or plugin to its repository with the core `Update URI` header, raise the `Version` and push. The site shows the update on **Dashboard > Updates** like any other update, with the familiar **Update now** button.

**Security: connect only your own repositories that nobody else can push to.** See the FAQ.

= Features =

* Updates **themes and plugins** from GitHub through the core update screens.
* Works with **private repositories** (one read-only token in `wp-config.php`).
* Built on the core **Update URI** header (WordPress 5.8 for plugins, 6.1 for themes), so WordPress.org never overwrites your code with a plugin of the same name.
* **View details** window filled from your `readme.txt`, with icon and banner from `.wordpress-org/`.
* Keeps the installed folder name, so the theme or plugin stays active after the update.
* Sends the token only to the GitHub API of the repositories it manages.
* Caches GitHub responses for an hour; **Check again** refreshes them at once.
* One small PHP file with one settings screen, no dependencies, no tracking. GPL.

= Connect a theme =

Add to the header of `style.css`:

`Update URI: https://github.com/owner/my-theme`

= Connect a plugin =

Add to the header of the main plugin file:

`Update URI: https://github.com/owner/my-plugin`

Updates come from the `main` branch. For another branch use `https://github.com/owner/my-plugin/tree/develop`. The files must be in the root of the repository. To release, raise `Version` and push.

= Connect a theme or plugin without the header =

A theme or plugin installed from a ZIP has no `Update URI` header. Open **Settings > GitHub to WordPress**, paste its GitHub URL next to it and save, for example `https://github.com/owner/my-theme/tree/main`. The settings screen lists only installed themes and plugins without a GitHub header; a header always wins over the settings. Leave the field empty to disconnect. Single-file plugins cannot be connected.

== Installation ==

1. Download `github-to-wordpress.zip` from the [latest release](https://github.com/gavalierm/github-to-wordpress/releases/latest).
2. Go to **Plugins > Add New > Upload Plugin**, upload the ZIP and activate it.
3. For private repositories add a token to `wp-config.php`: `define( 'GTWP_GITHUB_TOKEN', 'github_pat_...' );`
4. Open **Dashboard > Updates** and click **Check again**.

The plugin updates itself from GitHub the same way.

== Frequently Asked Questions ==

= Is it safe? =

Only with your own repositories. The owner of any repository you connect decides what code runs on your site: one push, and the next update gives that code full access to the database, users, files and passwords. The same happens if someone steals the owner's GitHub account.

**Recommendation: connect only your own repositories that nobody else can push to. Plugins and themes from other people's GitHub repositories are strongly not recommended.** – Marcel, creator of the plugin

= Can I update a theme that was installed from a ZIP? =

Yes. Connect it on **Settings > GitHub to WordPress** with its GitHub URL. The plugin then checks the same `Version` header and downloads the same branch ZIP as for a theme with the `Update URI` header. The folder name stays the same.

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

= 2.0.4 =
* Fix: an update from GitHub did not appear when the request to wordpress.org failed or timed out. Every GitHub theme and plugin is now offered from the update transient filter, not only the connected ones.
* Fix: "Check again" on Dashboard > Updates always checks GitHub, also when the last check ran less than a minute ago.

= 2.0.3 =
* New: a Settings link in the plugin row on the Plugins screen.

= 2.0.2 =
* New: Settings > GitHub to WordPress connects an installed theme or plugin without a GitHub `Update URI` header to its repository.

= 2.0.1 =
* Fix: "Check again" on Dashboard > Updates now shows a new version right away instead of after the one-hour cache.

= 2.0.0 =
* New name: GitHub to WordPress Updater.
* Uses the core `Update URI` header and the `update_plugins_github.com` / `update_themes_github.com` filters. Requires WordPress 6.1.
* Token constant `GTWP_GITHUB_TOKEN`.

= 1.1.0 =
* "View details" window from readme.txt, with icon and banner.
* Plugin icons on the Updates screen for public repositories.

= 1.0.0 =
* First release: theme and plugin updates from public and private GitHub repositories.
