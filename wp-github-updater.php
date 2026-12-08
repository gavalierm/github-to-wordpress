<?php
/**
 * Plugin Name:       WP GitHub Updater
 * Plugin URI:        https://github.com/gavalierm/wp-github-updater
 * Description:       Native WordPress updates for themes and plugins hosted on GitHub, public or private. Add one header, push a new version, click Update.
 * Version:           1.1.0
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            Marcel Gavalier
 * Author URI:        https://github.com/gavalierm
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-github-updater
 * GitHub Plugin URI: https://github.com/gavalierm/wp-github-updater
 * Primary Branch:    main
 *
 * @package WP_GitHub_Updater
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Offers updates of GitHub-hosted themes and plugins through the core update screens.
 */
final class WPGHU_Updater {

	const CACHE    = 'wpghu_cache';
	const TTL_OK   = 3600;
	const TTL_FAIL = 600;
	const ASSETS   = '.wordpress-org';

	/**
	 * Managed items: [ 'themes' => [ slug => info ], 'plugins' => [ file => info ] ].
	 *
	 * @var array|null
	 */
	private static $managed = null;

	/**
	 * Registers the hooks.
	 */
	public static function init() {
		add_filter( 'extra_theme_headers', array( __CLASS__, 'headers' ) );
		add_filter( 'extra_plugin_headers', array( __CLASS__, 'headers' ) );
		add_filter( 'pre_set_site_transient_update_themes', array( __CLASS__, 'check_themes' ) );
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check_plugins' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_information' ), 20, 3 );
		add_filter( 'http_request_args', array( __CLASS__, 'auth' ), 10, 2 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'rename_source' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_cache' ) );
	}

	/**
	 * Adds the GitHub headers to the theme and plugin headers WordPress reads.
	 *
	 * @param array $headers Extra headers.
	 * @return array
	 */
	public static function headers( $headers ) {
		return array_merge( (array) $headers, array( 'GitHub Theme URI', 'GitHub Plugin URI', 'Primary Branch' ) );
	}

	/**
	 * GitHub token from wp-config.php ('' when none).
	 *
	 * @return string
	 */
	private static function token() {
		return defined( 'WPGHU_GITHUB_TOKEN' ) ? (string) WPGHU_GITHUB_TOKEN : '';
	}

	/**
	 * Turns "https://github.com/owner/repo(.git)" or "owner/repo" into "owner/repo".
	 *
	 * @param string $uri Header value.
	 * @return string
	 */
	private static function parse_repo( $uri ) {
		if ( preg_match( '~^(?:https?://github\.com/)?([\w.-]+)/([\w.-]+?)(?:\.git)?/?$~i', trim( (string) $uri ), $m ) ) {
			return $m[1] . '/' . $m[2];
		}
		return '';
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
	 * Lists the themes and plugins that carry a GitHub header.
	 *
	 * @return array
	 */
	private static function managed() {
		if ( null !== self::$managed ) {
			return self::$managed;
		}
		$list = array(
			'themes'  => array(),
			'plugins' => array(),
		);
		foreach ( wp_get_themes() as $slug => $theme ) {
			$repo = self::parse_repo( $theme->get( 'GitHub Theme URI' ) );
			if ( $repo ) {
				$list['themes'][ $slug ] = array(
					'repo'    => $repo,
					'branch'  => $theme->get( 'Primary Branch' ) ? $theme->get( 'Primary Branch' ) : 'main',
					'file'    => 'style.css',
					'version' => $theme->get( 'Version' ),
				);
			}
		}
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $data ) {
			$repo = self::parse_repo( isset( $data['GitHub Plugin URI'] ) ? $data['GitHub Plugin URI'] : '' );
			// A single-file plugin has no folder to replace, so it is skipped.
			if ( $repo && '.' !== dirname( $file ) ) {
				$list['plugins'][ $file ] = array(
					'repo'    => $repo,
					'branch'  => ! empty( $data['Primary Branch'] ) ? $data['Primary Branch'] : 'main',
					'file'    => basename( $file ),
					'version' => $data['Version'],
					'data'    => $data,
				);
			}
		}
		self::$managed = $list;
		return $list;
	}

	/**
	 * Forgets the cached remote data.
	 */
	public static function clear_cache() {
		delete_site_transient( self::CACHE );
		self::$managed = null;
	}

	/**
	 * Cached GET request to the GitHub API.
	 *
	 * @param string $key  Cache key.
	 * @param string $url  API URL.
	 * @param bool   $raw  True for the raw file content, false for decoded JSON.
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
	 * Starts an update check; false when WordPress is not checking yet.
	 *
	 * @param mixed $transient Update transient.
	 * @return bool
	 */
	private static function begin_check( $transient ) {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return false;
		}
		// The "Check again" button on Dashboard > Updates bypasses the cache.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag set by core.
		if ( ! empty( $_GET['force-check'] ) ) {
			self::clear_cache();
		}
		return true;
	}

	/**
	 * Adds GitHub theme updates to the update transient.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function check_themes( $transient ) {
		if ( ! self::begin_check( $transient ) ) {
			return $transient;
		}
		foreach ( self::managed()['themes'] as $slug => $info ) {
			$remote = self::remote_version( $info );
			if ( '' === $remote ) {
				continue;
			}
			$item = array(
				'theme'        => $slug,
				'new_version'  => $remote,
				'url'          => 'https://github.com/' . $info['repo'],
				'package'      => self::api( $info['repo'], '/zipball/' . rawurlencode( $info['branch'] ) ),
				'requires'     => '',
				'requires_php' => '',
			);
			if ( version_compare( $remote, $info['version'], '>' ) ) {
				$transient->response[ $slug ] = $item;
				unset( $transient->no_update[ $slug ] );
			} else {
				unset( $transient->response[ $slug ] );
				$transient->no_update[ $slug ] = $item;
			}
		}
		return $transient;
	}

	/**
	 * Adds GitHub plugin updates to the update transient.
	 *
	 * @param object $transient Update transient.
	 * @return object
	 */
	public static function check_plugins( $transient ) {
		if ( ! self::begin_check( $transient ) ) {
			return $transient;
		}
		foreach ( self::managed()['plugins'] as $file => $info ) {
			$remote = self::remote_version( $info );
			if ( '' === $remote ) {
				continue;
			}
			$assets = self::assets( $info );
			$readme = self::parse_readme( (string) self::remote_file( $info, 'readme.txt' ) );
			$item   = (object) array(
				'id'           => 'github.com/' . $info['repo'],
				'slug'         => dirname( $file ),
				'plugin'       => $file,
				'new_version'  => $remote,
				'url'          => 'https://github.com/' . $info['repo'],
				'package'      => self::api( $info['repo'], '/zipball/' . rawurlencode( $info['branch'] ) ),
				'icons'        => $assets['icons'],
				'banners'      => $assets['banners'],
				'tested'       => self::tested( $readme ),
				'requires_php' => $info['data']['RequiresPHP'],
			);
			if ( version_compare( $remote, $info['version'], '>' ) ) {
				$transient->response[ $file ] = $item;
				unset( $transient->no_update[ $file ] );
			} else {
				unset( $transient->response[ $file ] );
				$transient->no_update[ $file ] = $item;
			}
		}
		return $transient;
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
			$data   = $info['data'];
			$readme = self::parse_readme( (string) self::remote_file( $info, 'readme.txt' ) );
			$remote = self::remote_version( $info );
			$repo   = self::remote( 'repo|' . $info['repo'], self::api( $info['repo'] ), false );
			$assets = self::assets( $info );
			$url    = 'https://github.com/' . $info['repo'];

			$sections = $readme['sections'];
			if ( empty( $sections['description'] ) ) {
				$sections = array( 'description' => '<p>' . esc_html( $data['Description'] ) . '</p>' ) + $sections;
			}
			return (object) array(
				'name'          => $data['Name'],
				'slug'          => $args->slug,
				'version'       => '' !== $remote ? $remote : $info['version'],
				'author'        => $data['AuthorURI'] ? '<a href="' . esc_url( $data['AuthorURI'] ) . '">' . esc_html( $data['AuthorName'] ) . '</a>' : esc_html( $data['AuthorName'] ),
				'homepage'      => $data['PluginURI'] ? $data['PluginURI'] : $url,
				'requires'      => $data['RequiresWP'],
				'requires_php'  => $data['RequiresPHP'],
				'tested'        => self::tested( $readme ),
				'last_updated'  => is_array( $repo ) && ! empty( $repo['pushed_at'] ) ? $repo['pushed_at'] : '',
				'download_link' => self::api( $info['repo'], '/zipball/' . rawurlencode( $info['branch'] ) ),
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
				'wpghu_rename',
				/* translators: %s: folder name. */
				sprintf( __( 'WP GitHub Updater could not rename the downloaded folder to %s.', 'wp-github-updater' ), $folder )
			);
		}
		return $target;
	}
}

WPGHU_Updater::init();
