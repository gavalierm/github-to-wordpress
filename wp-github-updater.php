<?php
/**
 * Plugin Name:       WP GitHub Updater
 * Plugin URI:        https://github.com/gavalierm/wp-github-updater
 * Description:       Updates themes and plugins straight from GitHub repositories (public or private) using the "GitHub Theme URI" / "GitHub Plugin URI" header.
 * Version:           1.0.0
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            Marcel Gavalier
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * GitHub Plugin URI: https://github.com/gavalierm/wp-github-updater
 * Primary Branch:    main
 */

if (!defined('ABSPATH')) {
    exit;
}

final class WPGHU_Updater
{
    const CACHE = 'wpghu_versions';
    const TTL_OK = 3600;
    const TTL_FAIL = 600;

    /** @var array|null ['themes' => [slug => info], 'plugins' => [file => info]] */
    private static $managed = null;

    public static function init()
    {
        add_filter('extra_theme_headers', [__CLASS__, 'headers']);
        add_filter('extra_plugin_headers', [__CLASS__, 'headers']);
        add_filter('pre_set_site_transient_update_themes', [__CLASS__, 'check_themes']);
        add_filter('pre_set_site_transient_update_plugins', [__CLASS__, 'check_plugins']);
        add_filter('http_request_args', [__CLASS__, 'auth'], 10, 2);
        add_filter('upgrader_source_selection', [__CLASS__, 'rename_source'], 10, 4);
        add_action('upgrader_process_complete', [__CLASS__, 'clear_cache']);
    }

    public static function headers($headers)
    {
        return array_merge($headers, ['GitHub Theme URI', 'GitHub Plugin URI', 'Primary Branch']);
    }

    private static function token()
    {
        return defined('WPGHU_GITHUB_TOKEN') ? (string) WPGHU_GITHUB_TOKEN : '';
    }

    /** "https://github.com/owner/repo(.git)" or "owner/repo" -> "owner/repo". */
    private static function parse_repo($uri)
    {
        $uri = trim((string) $uri);
        if (preg_match('~^(?:https?://github\.com/)?([\w.-]+)/([\w.-]+?)(?:\.git)?/?$~i', $uri, $m)) {
            return $m[1] . '/' . $m[2];
        }
        return '';
    }

    private static function api($repo, $path)
    {
        return 'https://api.github.com/repos/' . $repo . $path;
    }

    private static function managed()
    {
        if (self::$managed !== null) {
            return self::$managed;
        }
        $list = ['themes' => [], 'plugins' => []];
        foreach (wp_get_themes() as $slug => $theme) {
            $repo = self::parse_repo($theme->get('GitHub Theme URI'));
            if ($repo) {
                $list['themes'][$slug] = [
                    'repo' => $repo,
                    'branch' => $theme->get('Primary Branch') ?: 'main',
                    'file' => 'style.css',
                    'version' => $theme->get('Version'),
                ];
            }
        }
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        foreach (get_plugins() as $file => $data) {
            $repo = self::parse_repo(isset($data['GitHub Plugin URI']) ? $data['GitHub Plugin URI'] : '');
            // A single-file plugin has no folder to replace, so it is skipped.
            if ($repo && dirname($file) !== '.') {
                $list['plugins'][$file] = [
                    'repo' => $repo,
                    'branch' => !empty($data['Primary Branch']) ? $data['Primary Branch'] : 'main',
                    'file' => basename($file),
                    'version' => $data['Version'],
                ];
            }
        }
        return self::$managed = $list;
    }

    public static function clear_cache()
    {
        delete_site_transient(self::CACHE);
        self::$managed = null;
    }

    /** Version header of the file on the branch ('' when it cannot be read). */
    private static function remote_version($info)
    {
        $key = $info['repo'] . '|' . $info['branch'] . '|' . $info['file'];
        $cache = get_site_transient(self::CACHE);
        $cache = is_array($cache) ? $cache : [];
        if (isset($cache[$key]) && $cache[$key]['until'] > time()) {
            return $cache[$key]['version'];
        }
        $res = wp_remote_get(self::api($info['repo'], '/contents/' . rawurlencode($info['file']) . '?ref=' . rawurlencode($info['branch'])), [
            'timeout' => 10,
            'headers' => ['Accept' => 'application/vnd.github.raw+json'],
        ]);
        $version = '';
        if (!is_wp_error($res) && (int) wp_remote_retrieve_response_code($res) === 200
            && preg_match('/^[ \t\/*#@]*Version:(.*)$/mi', wp_remote_retrieve_body($res), $m)) {
            $version = trim($m[1]);
        }
        $cache[$key] = ['version' => $version, 'until' => time() + ($version !== '' ? self::TTL_OK : self::TTL_FAIL)];
        set_site_transient(self::CACHE, $cache, DAY_IN_SECONDS);
        return $version;
    }

    private static function begin_check($transient)
    {
        if (!is_object($transient) || empty($transient->checked)) {
            return false;
        }
        // "Check again" button in Dashboard -> Updates.
        if (!empty($_GET['force-check'])) {
            delete_site_transient(self::CACHE);
        }
        return true;
    }

    public static function check_themes($transient)
    {
        if (!self::begin_check($transient)) {
            return $transient;
        }
        foreach (self::managed()['themes'] as $slug => $info) {
            $remote = self::remote_version($info);
            if ($remote === '') {
                continue;
            }
            $item = [
                'theme' => $slug,
                'new_version' => $remote,
                'url' => 'https://github.com/' . $info['repo'],
                'package' => self::api($info['repo'], '/zipball/' . rawurlencode($info['branch'])),
                'requires' => '',
                'requires_php' => '',
            ];
            if (version_compare($remote, $info['version'], '>')) {
                $transient->response[$slug] = $item;
                unset($transient->no_update[$slug]);
            } else {
                unset($transient->response[$slug]);
                $transient->no_update[$slug] = $item;
            }
        }
        return $transient;
    }

    public static function check_plugins($transient)
    {
        if (!self::begin_check($transient)) {
            return $transient;
        }
        foreach (self::managed()['plugins'] as $file => $info) {
            $remote = self::remote_version($info);
            if ($remote === '') {
                continue;
            }
            $item = (object) [
                'id' => 'github.com/' . $info['repo'],
                'slug' => dirname($file),
                'plugin' => $file,
                'new_version' => $remote,
                'url' => 'https://github.com/' . $info['repo'],
                'package' => self::api($info['repo'], '/zipball/' . rawurlencode($info['branch'])),
            ];
            if (version_compare($remote, $info['version'], '>')) {
                $transient->response[$file] = $item;
                unset($transient->no_update[$file]);
            } else {
                unset($transient->response[$file]);
                $transient->no_update[$file] = $item;
            }
        }
        return $transient;
    }

    /** Sends the token only to the GitHub API of repositories this plugin manages. */
    public static function auth($args, $url)
    {
        if (self::token() === '' || strpos($url, 'https://api.github.com/repos/') !== 0) {
            return $args;
        }
        $managed = self::managed();
        foreach (array_merge($managed['themes'], $managed['plugins']) as $info) {
            if (strpos($url, self::api($info['repo'], '/')) === 0) {
                if (!isset($args['headers']) || !is_array($args['headers'])) {
                    $args['headers'] = [];
                }
                $args['headers']['Authorization'] = 'Bearer ' . self::token();
                break;
            }
        }
        return $args;
    }

    /** GitHub zips unpack to "owner-repo-sha/"; rename it to the installed folder. */
    public static function rename_source($source, $remote_source, $upgrader, $hook_extra = [])
    {
        global $wp_filesystem;
        $managed = self::managed();
        $folder = '';
        if (!empty($hook_extra['theme']) && isset($managed['themes'][$hook_extra['theme']])) {
            $folder = $hook_extra['theme'];
        } elseif (!empty($hook_extra['plugin']) && isset($managed['plugins'][$hook_extra['plugin']])) {
            $folder = dirname($hook_extra['plugin']);
        }
        if ($folder === '' || is_wp_error($source)) {
            return $source;
        }
        $target = trailingslashit($remote_source) . $folder . '/';
        if (untrailingslashit($source) === untrailingslashit($target)) {
            return $source;
        }
        if (!$wp_filesystem->move($source, $target, true)) {
            return new WP_Error('wpghu_rename', 'WP GitHub Updater: could not rename the downloaded folder to ' . $folder . '.');
        }
        return $target;
    }
}

WPGHU_Updater::init();
