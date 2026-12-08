<?php
/**
 * Plugin Name:       GitHub to WordPress Updater
 * Plugin URI:        https://github.com/gavalierm/github-to-wordpress
 * Description:       Update your themes and plugins from GitHub, public or private, through the native WordPress update screens. Uses the core Update URI header.
 * Version:           2.0.4
 * Requires at least: 6.1
 * Requires PHP:      7.4
 * Author:            Marcel Gavalier
 * Author URI:        https://github.com/gavalierm
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       github-to-wordpress
 * Update URI:        https://github.com/gavalierm/github-to-wordpress
 *
 * @package GitHub_To_WordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers the core "Update URI" filters for github.com and installs the GitHub archive.
 */
final class GTWP_Updater {

	const CACHE    = 'gtwp_cache';
	const TTL_OK   = 3600;
	const TTL_FAIL = 600;
	const ASSETS   = '.wordpress-org';
	const OPTION   = 'gtwp_connect';
	const PAGE     = 'gtwp-connect';

	/**
	 * Managed items: [ 'themes' => [ stylesheet => info ], 'plugins' => [ file => info ] ].
	 *
	 * @var array|null
	 */
	private static $managed = null;

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'plugin_update' ), 10, 3 );
		add_filter( 'update_themes_github.com', array( __CLASS__, 'theme_update' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_information' ), 20, 3 );
		add_filter( 'http_request_args', array( __CLASS__, 'auth' ), 10, 2 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'rename_source' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_cache' ) );
		// Priority 1: clear the cache before core checks for updates on the same hook (priority 10).
		add_action( 'load-update-core.php', array( __CLASS__, 'force_check' ), 1 );
		// Connected items have no GitHub header, so core never asks GitHub about them: offer their update here.
		add_filter( 'pre_set_site_transient_update_themes', array( __CLASS__, 'inject_themes' ) );
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_plugins' ) );
		add_action( 'admin_menu', array( __CLASS__, 'settings_menu' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'option_changed' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'option_changed' ) );
	}

	/**
	 * GitHub token from wp-config.php ('' when none).
	 *
	 * @return string
	 */
	private static function token() {
		return defined( 'GTWP_GITHUB_TOKEN' ) ? (string) GTWP_GITHUB_TOKEN : '';
	}

	/**
	 * Reads "https://github.com/owner/repo" or "https://github.com/owner/repo/tree/branch".
	 *
	 * @param string $uri Update URI header.
	 * @return array|null [ 'repo' => owner/repo, 'branch' => branch ]
	 */
	private static function parse_uri( $uri ) {
		if ( preg_match( '~^https?://(?:www\.)?github\.com/([\w.-]+)/([\w.-]+?)(?:\.git)?(?:/tree/([^?#]+?))?/?$~i', trim( (string) $uri ), $m ) ) {
			return array(
				'repo'   => $m[1] . '/' . $m[2],
				'branch' => ! empty( $m[3] ) ? $m[3] : 'main',
			);
		}
		return null;
	}

	/**
	 * GitHub API URL of a repository.
	 *
	 * @param string $repo owner/repo.
	 * @param string $path Path starting with "/" ('' for the repository itself).
	 * @return string
	 */
	private static function api( $repo, $path = '' ) {
		return 'https://api.github.com/repos/' . $repo . $path;
	}

	/**
	 * ZIP of the branch.
	 *
	 * @param array $info Managed item.
	 * @return string
	 */
	private static function package( $info ) {
		return self::api( $info['repo'], '/zipball/' . rawurlencode( $info['branch'] ) );
	}

	/**
	 * GitHub URL connected by the administrator to an installed theme or plugin ('' when none).
	 *
	 * @param string $type 'themes' or 'plugins'.
	 * @param string $key  Theme stylesheet or plugin file.
	 * @return string
	 */
	private static function connection( $type, $key ) {
		$connect = get_option( self::OPTION, array() );
		return is_array( $connect ) && isset( $connect[ $type ][ $key ] ) ? (string) $connect[ $type ][ $key ] : '';
	}

	/**
	 * Canonical URL of a parsed repository, as stored in the option.
	 *
	 * @param array $info [ 'repo' => owner/repo, 'branch' => branch ]
	 * @return string
	 */
	private static function uri_of( $info ) {
		return 'https://github.com/' . $info['repo'] . ( 'main' === $info['branch'] ? '' : '/tree/' . $info['branch'] );
	}

	/**
	 * Lists the themes and plugins whose Update URI points to GitHub, or that the administrator connected to GitHub.
	 *
	 * The Update URI header always wins. 'connected' holds the keys that came from the option.
	 *
	 * @return array
	 */
	private static function managed() {
		if ( null !== self::$managed ) {
			return self::$managed;
		}
		$list = array(
			'themes'    => array(),
			'plugins'   => array(),
			'connected' => array(
				'themes'  => array(),
				'plugins' => array(),
			),
		);
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$info = self::parse_uri( $theme->get( 'UpdateURI' ) );
			if ( ! $info ) {
				$info = self::parse_uri( self::connection( 'themes', $stylesheet ) );
				if ( $info ) {
					$list['connected']['themes'][ $stylesheet ] = true;
				}
			}
			if ( $info ) {
				$list['themes'][ $stylesheet ] = $info + array( 'file' => 'style.css' );
			}
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $data ) {
			// A single-file plugin has no folder to replace, so it is skipped.
			if ( '.' === dirname( $file ) ) {
				continue;
			}
			$info = self::parse_uri( isset( $data['UpdateURI'] ) ? $data['UpdateURI'] : '' );
			if ( ! $info ) {
				$info = self::parse_uri( self::connection( 'plugins', $file ) );
				if ( $info ) {
					$list['connected']['plugins'][ $file ] = true;
				}
			}
			if ( $info ) {
				$list['plugins'][ $file ] = $info + array(
					'file' => basename( $file ),
					'data' => $data,
				);
			}
		}
		self::$managed = $list;
		return $list;
	}

	/**
	 * Installed themes and plugins without a GitHub Update URI header, which the administrator can connect.
	 *
	 * @return array [ 'themes' => [ stylesheet => name ], 'plugins' => [ file => name ] ]
	 */
	private static function unconnected() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$items = array(
			'themes'  => array(),
			'plugins' => array(),
		);
		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			if ( ! self::parse_uri( $theme->get( 'UpdateURI' ) ) ) {
				$items['themes'][ $stylesheet ] = $theme->get( 'Name' );
			}
		}
		foreach ( get_plugins() as $file => $data ) {
			if ( '.' !== dirname( $file ) && ! self::parse_uri( isset( $data['UpdateURI'] ) ? $data['UpdateURI'] : '' ) ) {
				$items['plugins'][ $file ] = $data['Name'];
			}
		}
		return $items;
	}

	/**
	 * Forgets the cached remote data.
	 */
	public static function clear_cache() {
		delete_site_transient( self::CACHE );
		self::$managed = null;
	}

	/**
	 * Connections changed: forget the cached data and let core recheck the updates on the next admin page.
	 */
	public static function option_changed() {
		self::clear_cache();
		delete_site_transient( 'update_themes' );
		delete_site_transient( 'update_plugins' );
	}

	/**
	 * The "Check again" button on Dashboard > Updates bypasses the cache.
	 *
	 * Core skips the theme and plugin check when the last one ran less than a minute ago,
	 * so the update transients are deleted too and every click checks GitHub again.
	 */
	public static function force_check() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag set by core.
		if ( ! empty( $_GET['force-check'] ) ) {
			self::clear_cache();
			delete_site_transient( 'update_themes' );
			delete_site_transient( 'update_plugins' );
		}
	}

	/**
	 * Cached GET request to the GitHub API.
	 *
	 * @param string $key Cache key.
	 * @param string $url API URL.
	 * @param bool   $raw True for the raw file content, false for decoded JSON.
	 * @return mixed Body (string or array), or null when the request failed.
	 */
	private static function remote( $key, $url, $raw ) {
		$cache = get_site_transient( self::CACHE );
		$cache = is_array( $cache ) ? $cache : array();
		if ( isset( $cache[ $key ] ) && $cache[ $key ]['until'] > time() ) {
			return $cache[ $key ]['body'];
		}
		$res  = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
				'headers' => array( 'Accept' => $raw ? 'application/vnd.github.raw+json' : 'application/vnd.github+json' ),
			)
		);
		$body = null;
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$body = $raw ? wp_remote_retrieve_body( $res ) : json_decode( wp_remote_retrieve_body( $res ), true );
		}
		$cache[ $key ] = array(
			'body'  => $body,
			'until' => time() + ( null === $body ? self::TTL_FAIL : self::TTL_OK ),
		);
		set_site_transient( self::CACHE, $cache, DAY_IN_SECONDS );
		return $body;
	}

	/**
	 * Raw content of a file on the branch, or null.
	 *
	 * @param array  $info Managed item.
	 * @param string $file Path in the repository.
	 * @return string|null
	 */
	private static function remote_file( $info, $file ) {
		$path = '/contents/' . str_replace( '%2F', '/', rawurlencode( $file ) ) . '?ref=' . rawurlencode( $info['branch'] );
		return self::remote( 'file|' . $info['repo'] . '|' . $info['branch'] . '|' . $file, self::api( $info['repo'], $path ), true );
	}

	/**
	 * Version header of the main file on the branch ('' when unknown).
	 *
	 * @param array $info Managed item.
	 * @return string
	 */
	private static function remote_version( $info ) {
		$body = self::remote_file( $info, $info['file'] );
		if ( is_string( $body ) && preg_match( '/^[ \t\/*#@]*Version:(.*)$/mi', $body, $m ) ) {
			return trim( $m[1] );
		}
		return '';
	}

	/**
	 * Public image URLs from the .wordpress-org folder of a public repository.
	 *
	 * @param array $info Managed item.
	 * @return array [ 'icons' => [], 'banners' => [] ]
	 */
	private static function assets( $info ) {
		$out  = array(
			'icons'   => array(),
			'banners' => array(),
		);
		$repo = self::remote( 'repo|' . $info['repo'], self::api( $info['repo'] ), false );
		// Images of a private repository cannot be loaded by the browser.
		if ( ! is_array( $repo ) || ! empty( $repo['private'] ) ) {
			return $out;
		}
		$files = self::remote( 'assets|' . $info['repo'] . '|' . $info['branch'], self::api( $info['repo'], '/contents/' . self::ASSETS . '?ref=' . rawurlencode( $info['branch'] ) ), false );
		if ( ! is_array( $files ) ) {
			return $out;
		}
		$base = 'https://raw.githubusercontent.com/' . $info['repo'] . '/' . rawurlencode( $info['branch'] ) . '/' . self::ASSETS . '/';
		$map  = array(
			'icon.svg'            => array( 'icons', 'svg' ),
			'icon-128x128.png'    => array( 'icons', '1x' ),
			'icon-256x256.png'    => array( 'icons', '2x' ),
			'banner-772x250.png'  => array( 'banners', 'low' ),
			'banner-1544x500.png' => array( 'banners', 'high' ),
		);
		foreach ( $files as $f ) {
			if ( isset( $f['name'], $map[ $f['name'] ] ) ) {
				$out[ $map[ $f['name'] ][0] ][ $map[ $f['name'] ][1] ] = $base . $f['name'] . ( isset( $f['sha'] ) ? '?sha=' . substr( $f['sha'], 0, 8 ) : '' );
			}
		}
		return $out;
	}

	/**
	 * Answers update_plugins_github.com: the version on the branch and its package.
	 *
	 * @param array|false $update      Update so far.
	 * @param array       $plugin_data Plugin headers.
	 * @param string      $plugin_file Plugin file.
	 * @return array|false
	 */
	public static function plugin_update( $update, $plugin_data, $plugin_file ) {
		$managed = self::managed();
		if ( $update || ! isset( $managed['plugins'][ $plugin_file ] ) ) {
			return $update;
		}
		$info    = $managed['plugins'][ $plugin_file ];
		$version = self::remote_version( $info );
		if ( '' === $version ) {
			return $update;
		}
		$readme = self::parse_readme( (string) self::remote_file( $info, 'readme.txt' ) );
		$assets = self::assets( $info );
		return array(
			'slug'         => dirname( $plugin_file ),
			'version'      => $version,
			'url'          => 'https://github.com/' . $info['repo'],
			'package'      => self::package( $info ),
			'tested'       => self::tested( $readme ),
			'requires_php' => $plugin_data['RequiresPHP'],
			'icons'        => $assets['icons'],
			'banners'      => $assets['banners'],
		);
	}

	/**
	 * Answers update_themes_github.com: the version on the branch and its package.
	 *
	 * @param array|false $update     Update so far.
	 * @param array       $theme_data Theme headers.
	 * @param string      $stylesheet Theme folder.
	 * @return array|false
	 */
	public static function theme_update( $update, $theme_data, $stylesheet ) {
		$managed = self::managed();
		if ( $update || ! isset( $managed['themes'][ $stylesheet ] ) ) {
			return $update;
		}
		$info    = $managed['themes'][ $stylesheet ];
		$version = self::remote_version( $info );
		if ( '' === $version ) {
			return $update;
		}
		return array(
			'theme'   => $stylesheet,
			'version' => $version,
			'url'     => 'https://github.com/' . $info['repo'],
			'package' => self::package( $info ),
		);
	}

	/**
	 * Offers the update of every GitHub theme and keeps wordpress.org from answering for them.
	 *
	 * Core asks update_themes_github.com only after wordpress.org answered (3 s timeout); when that
	 * request fails, this filter is the only place where the GitHub update is offered.
	 *
	 * @param object|false $value Update transient about to be saved.
	 * @return object|false
	 */
	public static function inject_themes( $value ) {
		if ( ! is_object( $value ) ) {
			return $value;
		}
		foreach ( array_keys( self::managed()['themes'] ) as $stylesheet ) {
			if ( isset( $value->response[ $stylesheet ] ) ) {
				unset( $value->response[ $stylesheet ] );
			}
			if ( isset( $value->no_update[ $stylesheet ] ) ) {
				unset( $value->no_update[ $stylesheet ] );
			}
			$offer = self::theme_update( false, null, $stylesheet );
			if ( $offer && version_compare( $offer['version'], wp_get_theme( $stylesheet )->get( 'Version' ), '>' ) ) {
				$offer['new_version'] = $offer['version'];
				unset( $offer['version'] );
				$value->response[ $stylesheet ] = $offer;
			}
		}
		return $value;
	}

	/**
	 * Offers the update of every GitHub plugin and keeps wordpress.org from answering for them (see inject_themes).
	 *
	 * @param object|false $value Update transient about to be saved.
	 * @return object|false
	 */
	public static function inject_plugins( $value ) {
		if ( ! is_object( $value ) ) {
			return $value;
		}
		$managed = self::managed();
		foreach ( array_keys( $managed['plugins'] ) as $file ) {
			if ( isset( $value->response[ $file ] ) ) {
				unset( $value->response[ $file ] );
			}
			if ( isset( $value->no_update[ $file ] ) ) {
				unset( $value->no_update[ $file ] );
			}
			$data  = $managed['plugins'][ $file ]['data'];
			$offer = self::plugin_update( false, $data, $file );
			if ( $offer && version_compare( $offer['version'], $data['Version'], '>' ) ) {
				$offer['new_version'] = $offer['version'];
				unset( $offer['version'] );
				$offer['plugin']          = $file;
				$value->response[ $file ] = (object) $offer;
			}
		}
		return $value;
	}

	/**
	 * Fills the "View details" window for GitHub plugins from their readme.txt.
	 *
	 * @param false|object|array $result Result so far.
	 * @param string             $action API action.
	 * @param object             $args   Request arguments.
	 * @return false|object|array
	 */
	public static function plugin_information( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) ) {
			return $result;
		}
		foreach ( self::managed()['plugins'] as $file => $info ) {
			if ( dirname( $file ) !== $args->slug ) {
				continue;
			}
			$data     = $info['data'];
			$readme   = self::parse_readme( (string) self::remote_file( $info, 'readme.txt' ) );
			$remote   = self::remote_version( $info );
			$repo     = self::remote( 'repo|' . $info['repo'], self::api( $info['repo'] ), false );
			$assets   = self::assets( $info );
			$sections = $readme['sections'];
			if ( empty( $sections['description'] ) ) {
				$sections = array( 'description' => '<p>' . esc_html( $data['Description'] ) . '</p>' ) + $sections;
			}
			return (object) array(
				'name'          => $data['Name'],
				'slug'          => $args->slug,
				'version'       => '' !== $remote ? $remote : $data['Version'],
				'author'        => $data['AuthorURI'] ? '<a href="' . esc_url( $data['AuthorURI'] ) . '">' . esc_html( $data['AuthorName'] ) . '</a>' : esc_html( $data['AuthorName'] ),
				'homepage'      => $data['PluginURI'] ? $data['PluginURI'] : 'https://github.com/' . $info['repo'],
				'requires'      => $data['RequiresWP'],
				'requires_php'  => $data['RequiresPHP'],
				'tested'        => self::tested( $readme ),
				'last_updated'  => is_array( $repo ) && ! empty( $repo['pushed_at'] ) ? $repo['pushed_at'] : '',
				'download_link' => self::package( $info ),
				'sections'      => $sections,
				'banners'       => $assets['banners'],
				'icons'         => $assets['icons'],
			);
		}
		return $result;
	}

	/**
	 * "Tested up to" from readme.txt; a major version such as 7.1 covers its minor releases, as on WordPress.org.
	 *
	 * @param array $readme Parsed readme.
	 * @return string
	 */
	private static function tested( $readme ) {
		$tested = isset( $readme['headers']['tested up to'] ) ? $readme['headers']['tested up to'] : '';
		$wp     = get_bloginfo( 'version' );
		if ( '' !== $tested && 0 === strpos( $wp, $tested . '.' ) ) {
			return $wp;
		}
		return $tested;
	}

	/**
	 * Minimal parser of the WordPress.org readme.txt format.
	 *
	 * @param string $text readme.txt content.
	 * @return array [ 'headers' => [ lowercase name => value ], 'sections' => [ key => html ] ]
	 */
	private static function parse_readme( $text ) {
		$out   = array(
			'headers'  => array(),
			'sections' => array(),
		);
		$parts = preg_split( '/^==\s*([^=].*?)\s*==\s*$/m', str_replace( "\r\n", "\n", $text ), -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( preg_match_all( '/^([A-Za-z ]+):\s*(.+)$/m', (string) array_shift( $parts ), $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $h ) {
				$out['headers'][ strtolower( trim( $h[1] ) ) ] = trim( $h[2] );
			}
		}
		$count = count( $parts );
		for ( $i = 0; $i + 1 < $count; $i += 2 ) {
			$key                     = str_replace( ' ', '_', strtolower( $parts[ $i ] ) );
			$key                     = 'frequently_asked_questions' === $key ? 'faq' : $key;
			$out['sections'][ $key ] = self::readme_html( $parts[ $i + 1 ] );
		}
		return $out;
	}

	/**
	 * Converts a readme section (Markdown subset) to safe HTML.
	 *
	 * @param string $text Section text.
	 * @return string
	 */
	private static function readme_html( $text ) {
		$html = '';
		foreach ( preg_split( '/\n\s*\n/', trim( $text ) ) as $block ) {
			$block = trim( $block );
			if ( preg_match( '/^=\s*(.+?)\s*=$/', $block, $m ) ) {
				$html .= '<h4>' . self::inline( $m[1] ) . '</h4>';
			} elseif ( preg_match( '/^[*-] /', $block ) ) {
				$items = preg_split( '/\n[*-] /', substr( $block, 2 ) );
				$html .= '<ul><li>' . implode( '</li><li>', array_map( array( __CLASS__, 'inline' ), $items ) ) . '</li></ul>';
			} elseif ( preg_match( '/^\d+\. /', $block ) ) {
				$items = preg_split( '/\n\d+\. /', preg_replace( '/^\d+\. /', '', $block ) );
				$html .= '<ol><li>' . implode( '</li><li>', array_map( array( __CLASS__, 'inline' ), $items ) ) . '</li></ol>';
			} elseif ( '' !== $block ) {
				$html .= '<p>' . self::inline( $block ) . '</p>';
			}
		}
		return $html;
	}

	/**
	 * Escapes a line and applies **bold**, `code` and [links](url).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function inline( $text ) {
		$text = esc_html( $text );
		$text = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text );
		$text = preg_replace( '/`(.+?)`/', '<code>$1</code>', $text );
		return preg_replace_callback(
			'/\[([^\]]+)\]\((https?:[^)\s]+)\)/',
			function ( $m ) {
				return '<a href="' . esc_url( html_entity_decode( $m[2] ) ) . '">' . $m[1] . '</a>';
			},
			$text
		);
	}

	/**
	 * "Settings" link in the row of this plugin on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'github-to-wordpress' ) . '</a>' );
		}
		return $links;
	}

	/**
	 * Adds the settings screen under Settings.
	 */
	public static function settings_menu() {
		add_options_page(
			__( 'GitHub to WordPress', 'github-to-wordpress' ),
			__( 'GitHub to WordPress', 'github-to-wordpress' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'settings_screen' )
		);
	}

	/**
	 * Registers the option and one field per installed theme or plugin without a GitHub header.
	 */
	public static function register_settings() {
		register_setting(
			self::OPTION,
			self::OPTION,
			array(
				'type'              => 'array',
				'default'           => array(),
				'sanitize_callback' => array( __CLASS__, 'sanitize_connect' ),
			)
		);
		add_settings_section( 'gtwp_connect_items', __( 'Installed without a GitHub header', 'github-to-wordpress' ), '__return_false', self::PAGE );
		foreach ( self::unconnected() as $type => $items ) {
			foreach ( $items as $key => $name ) {
				add_settings_field(
					'gtwp_' . $type . '_' . md5( $key ),
					esc_html( $name ) . '<br><code>' . esc_html( $key ) . '</code>',
					array( __CLASS__, 'render_field' ),
					self::PAGE,
					'gtwp_connect_items',
					array(
						'type'      => $type,
						'key'       => $key,
						'label_for' => 'gtwp_' . $type . '_' . md5( $key ),
					)
				);
			}
		}
	}

	/**
	 * Prints the GitHub URL input of one theme or plugin.
	 *
	 * @param array $args Field arguments: type, key, label_for.
	 */
	public static function render_field( $args ) {
		printf(
			'<input type="text" class="regular-text code" id="%1$s" name="%2$s" value="%3$s" placeholder="https://github.com/owner/repo">',
			esc_attr( $args['label_for'] ),
			esc_attr( self::OPTION . '[' . $args['type'] . '][' . $args['key'] . ']' ),
			esc_attr( self::connection( $args['type'], $args['key'] ) )
		);
		echo '<p class="description">' . esc_html__( 'Repository URL, for example https://github.com/owner/repo or https://github.com/owner/repo/tree/branch. Leave empty to disconnect.', 'github-to-wordpress' ) . '</p>';
	}

	/**
	 * Keeps only valid GitHub URLs of the items listed on the screen. An invalid URL keeps the previous value.
	 *
	 * @param mixed $input Submitted value.
	 * @return array
	 */
	public static function sanitize_connect( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = array(
			'themes'  => array(),
			'plugins' => array(),
		);
		foreach ( self::unconnected() as $type => $items ) {
			$posted = isset( $input[ $type ] ) && is_array( $input[ $type ] ) ? $input[ $type ] : array();
			foreach ( $items as $key => $name ) {
				$uri = isset( $posted[ $key ] ) && is_string( $posted[ $key ] ) ? trim( $posted[ $key ] ) : '';
				if ( '' === $uri ) {
					continue;
				}
				$info = self::parse_uri( $uri );
				if ( $info ) {
					$clean[ $type ][ $key ] = self::uri_of( $info );
					continue;
				}
				add_settings_error(
					self::OPTION,
					'gtwp_invalid_uri',
					sprintf(
						/* translators: 1: theme or plugin name, 2: folder or file. */
						__( '%1$s (%2$s): enter a GitHub URL such as https://github.com/owner/repo or https://github.com/owner/repo/tree/branch.', 'github-to-wordpress' ),
						$name,
						$key
					)
				);
				$previous = self::connection( $type, $key );
				if ( '' !== $previous ) {
					$clean[ $type ][ $key ] = $previous;
				}
			}
		}
		return $clean;
	}

	/**
	 * Renders Settings > GitHub to WordPress.
	 */
	public static function settings_screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'github-to-wordpress' ) );
		}
		$items = self::unconnected();
		echo '<div class="wrap"><h1>' . esc_html__( 'GitHub to WordPress', 'github-to-wordpress' ) . '</h1>';
		echo '<p>' . esc_html__( 'Connect an installed theme or plugin that has no GitHub Update URI header to its repository. Its updates then come from that GitHub branch, as with the header. A theme or plugin with the header keeps the header.', 'github-to-wordpress' ) . '</p>';
		echo '<p><strong>' . esc_html__( 'Connect only your own repositories that nobody else can push to.', 'github-to-wordpress' ) . '</strong></p>';
		settings_errors();
		if ( empty( $items['themes'] ) && empty( $items['plugins'] ) ) {
			echo '<p>' . esc_html__( 'Every installed theme and plugin already has a GitHub Update URI header, or is a single-file plugin.', 'github-to-wordpress' ) . '</p></div>';
			return;
		}
		echo '<form method="post" action="options.php">';
		settings_fields( self::OPTION );
		do_settings_sections( self::PAGE );
		submit_button();
		echo '</form></div>';
	}

	/**
	 * Sends the token only to the GitHub API of repositories this plugin manages.
	 *
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return array
	 */
	public static function auth( $args, $url ) {
		if ( '' === self::token() || 0 !== strpos( $url, 'https://api.github.com/repos/' ) ) {
			return $args;
		}
		$managed = self::managed();
		foreach ( array_merge( $managed['themes'], $managed['plugins'] ) as $info ) {
			if ( 0 === strpos( $url, self::api( $info['repo'] ) . '/' ) || self::api( $info['repo'] ) === $url ) {
				if ( ! isset( $args['headers'] ) || ! is_array( $args['headers'] ) ) {
					$args['headers'] = array();
				}
				$args['headers']['Authorization'] = 'Bearer ' . self::token();
				break;
			}
		}
		return $args;
	}

	/**
	 * GitHub archives unpack to "owner-repo-sha/"; renames it to the installed folder.
	 *
	 * @param string|WP_Error $source        Unpacked folder.
	 * @param string          $remote_source Parent folder.
	 * @param WP_Upgrader     $upgrader      Upgrader.
	 * @param array           $hook_extra    Item being updated.
	 * @return string|WP_Error
	 */
	public static function rename_source( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;
		$managed = self::managed();
		$folder  = '';
		if ( ! empty( $hook_extra['theme'] ) && isset( $managed['themes'][ $hook_extra['theme'] ] ) ) {
			$folder = $hook_extra['theme'];
		} elseif ( ! empty( $hook_extra['plugin'] ) && isset( $managed['plugins'][ $hook_extra['plugin'] ] ) ) {
			$folder = dirname( $hook_extra['plugin'] );
		}
		if ( '' === $folder || is_wp_error( $source ) ) {
			return $source;
		}
		$target = trailingslashit( $remote_source ) . $folder . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $target ) ) {
			return $source;
		}
		if ( ! $wp_filesystem->move( $source, $target, true ) ) {
			return new WP_Error(
				'gtwp_rename',
				/* translators: %s: folder name. */
				sprintf( __( 'GitHub to WordPress Updater could not rename the downloaded folder to %s.', 'github-to-wordpress' ), $folder )
			);
		}
		return $target;
	}
}

GTWP_Updater::init();
