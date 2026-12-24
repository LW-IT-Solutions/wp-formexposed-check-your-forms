<?php
/**
 * Plugin Name:       formexposed – check your forms
 * Plugin URI:        https://formexposed.com/
 * Description:       Shows the contact form protection of all your MainWP child sites from formexposed.com: rating, risk score, last check, problems and blocked bots, with the report one click away.
 * Version:           1.4.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            LW IT Solutions
 * Author URI:        https://www.lukaswojcik.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       formexposed-check-your-forms
 *
 * For agencies with a formexposed Business plan. Reads GET /api/v1/domains with the agency's API key
 * and matches the result with the child sites of MainWP by host name. Without MainWP it works as a
 * plain overview under Settings -> formexposed portfolio. The API key stays in this dashboard (option,
 * not autoloaded) and goes only to https://formexposed.com; the child site URLs never leave this site.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Another copy of this plugin is already loaded: stop here.
if ( defined( 'FORMEXPOSED_MAINWP_FILE' ) ) {
	return;
}

define( 'FORMEXPOSED_MAINWP_FILE', __FILE__ );
define( 'FORMEXPOSED_MAINWP_VERSION', '1.4.0' );

class Formexposed_MainWP {

	const OPT_KEY   = 'formexposed_mainwp_key';
	const OPT_SAVED = 'formexposed_mainwp_key_saved';
	const OPT_CACHE = 'formexposed_mainwp_cache';
	const ERROR     = 'formexposed_mainwp_error';
	const TRANSIENT = 'formexposed_mainwp_domains';
	const MSG       = 'formexposed_mainwp_msg';
	const API       = 'https://formexposed.com';
	const FRESH     = 600;

	private $child_key = false;

	/** Domains of the stored list by host name, built once per request for the MainWP widgets and column. */
	private $by_host = null;

	/** Child site of the MainWP page that shows the site widget. */
	private $widget_site_id = 0;

	public function __construct() {
		add_filter( 'mainwp_getextensions', array( $this, 'extension' ) );
		if ( false !== apply_filters( 'mainwp_activated_check', false ) ) {
			$this->mainwp_on();
		} else {
			add_action( 'mainwp_activated', array( $this, 'mainwp_on' ) );
		}
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_formexposed_mainwp_key', array( $this, 'save_key' ) );
		add_action( 'admin_post_formexposed_mainwp_refresh', array( $this, 'refresh' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FORMEXPOSED_MAINWP_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'styles' ) );
		add_action( 'current_screen', array( $this, 'help' ) );
		add_action( 'mainwp_help_sidebar_content', array( $this, 'mainwp_help' ) );
		// MainWP: a widget on the Operations page and on the page of a child site, and a column in Manage Sites.
		// All three only read the list that the page of the extension stored; they never send a request themselves.
		add_filter( 'mainwp_getmetaboxes', array( $this, 'widgets' ), 10, 2 );
		add_filter( 'mainwp_widgets_screen_options', array( $this, 'widget_options' ) );
		add_filter( 'mainwp_sitestable_getcolumns', array( $this, 'site_column' ) );
		add_filter( 'mainwp_sitestable_item', array( $this, 'site_column_item' ), 10, 2 );
	}

	/** Host name of the formexposed API, for the texts on the page. */
	private static function api_host() {
		return (string) wp_parse_url( self::API, PHP_URL_HOST );
	}

	/** MainWP lists us as an extension. */
	public function extension( $extensions ) {
		$extensions[] = array(
			'plugin'   => FORMEXPOSED_MAINWP_FILE,
			'api'      => 'formexposed-mainwp',
			'mainwp'   => false,
			'callback' => array( $this, 'page' ),
			'name'     => 'formexposed',
		);
		return $extensions;
	}

	public function mainwp_on() {
		$e               = apply_filters( 'mainwp_extension_enabled_check', FORMEXPOSED_MAINWP_FILE );
		$this->child_key = is_array( $e ) && isset( $e['key'] ) ? $e['key'] : false;
	}

	private static function mainwp_active() {
		return false !== apply_filters( 'mainwp_activated_check', false );
	}

	/** Without MainWP: a page under Settings. */
	public function menu() {
		if ( ! self::mainwp_active() ) {
			add_options_page( __( 'formexposed portfolio', 'formexposed-check-your-forms' ), __( 'formexposed portfolio', 'formexposed-check-your-forms' ), 'manage_options', 'formexposed-mainwp', array( $this, 'page' ) );
		}
	}

	private function page_url() {
		if ( ! self::mainwp_active() ) {
			return admin_url( 'options-general.php?page=formexposed-mainwp' );
		}
		return admin_url( 'admin.php?page=' . self::page_slug() );
	}

	/** The page slug: formexposed-mainwp under Settings, else the MainWP extension page. */
	private static function page_slug() {
		if ( ! self::mainwp_active() ) {
			return 'formexposed-mainwp';
		}
		// MainWP derives the extension page from the plugin folder name, e.g. formexposed-check-your-forms -> Extensions-Formexposed-Check-Your-Forms.
		$folder = dirname( plugin_basename( FORMEXPOSED_MAINWP_FILE ) );
		return 'Extensions-' . str_replace( ' ', '-', ucwords( str_replace( '-', ' ', $folder ) ) );
	}

	/** Whether a hook suffix or screen id belongs to the page of this extension. */
	private static function is_own_page( $id ) {
		$end = '_page_' . strtolower( self::page_slug() );
		return strtolower( substr( (string) $id, -strlen( $end ) ) ) === $end;
	}

	/**
	 * Stylesheet and script of the page, only on the page of this extension. The script filters, sorts and
	 * exports the table, shows the key while typing and asks before the key is removed; it sends nothing anywhere.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function styles( $hook_suffix ) {
		if ( ! self::is_own_page( $hook_suffix ) ) {
			return;
		}
		$url = plugin_dir_url( FORMEXPOSED_MAINWP_FILE );
		wp_enqueue_style( 'formexposed-mainwp', $url . 'assets/admin.css', array( 'dashicons' ), FORMEXPOSED_MAINWP_VERSION );
		wp_enqueue_script(
			'formexposed-mainwp',
			$url . 'assets/admin.js',
			array(),
			FORMEXPOSED_MAINWP_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'formexposed-mainwp',
			'formexposedMainwp',
			array(
				/* translators: 1: number of sites shown, 2: number of all sites */
				'shown'      => __( 'Showing %1$d of %2$d sites.', 'formexposed-check-your-forms' ),
				'show'       => __( 'Show the key', 'formexposed-check-your-forms' ),
				'hide'       => __( 'Hide the key', 'formexposed-check-your-forms' ),
				'format'     => __( 'A formexposed API key is fxk_ followed by 40 characters (0-9, a-f).', 'formexposed-check-your-forms' ),
				'formOk'     => __( 'The format is right. The key is checked with formexposed.com when it is saved.', 'formexposed-check-your-forms' ),
				'checking'   => __( 'Checking the key…', 'formexposed-check-your-forms' ),
				'refreshing' => __( 'Refreshing…', 'formexposed-check-your-forms' ),
				'title'      => __( 'Remove the API key?', 'formexposed-check-your-forms' ),
				'text'       => __( 'The key is deleted from this dashboard and the portfolio is no longer shown. The key itself stays valid on formexposed.com.', 'formexposed-check-your-forms' ),
				'remove'     => __( 'Remove the key', 'formexposed-check-your-forms' ),
				'cancel'     => __( 'Cancel', 'formexposed-check-your-forms' ),
				'search'     => __( 'Search sites', 'formexposed-check-your-forms' ),
				/* translators: %s: column name such as "Problems" */
				'sortBy'     => __( 'Sort by %s', 'formexposed-check-your-forms' ),
				'sortLabel'  => __( 'Sort by', 'formexposed-check-your-forms' ),
				/* translators: %s: column name such as "Problems" */
				'sortedAsc'  => __( 'Sorted by %s, ascending.', 'formexposed-check-your-forms' ),
				/* translators: %s: column name such as "Problems" */
				'sortedDesc' => __( 'Sorted by %s, descending.', 'formexposed-check-your-forms' ),
				'csv'        => __( 'Export CSV', 'formexposed-check-your-forms' ),
				'csvHead'    => array(
					__( 'Site', 'formexposed-check-your-forms' ),
					__( 'Host name', 'formexposed-check-your-forms' ),
					__( 'Workspace', 'formexposed-check-your-forms' ),
					__( 'In MainWP', 'formexposed-check-your-forms' ),
					__( 'Rating', 'formexposed-check-your-forms' ),
					__( 'Risk score', 'formexposed-check-your-forms' ),
					__( 'Last check', 'formexposed-check-your-forms' ),
					__( 'Monitoring', 'formexposed-check-your-forms' ),
					__( 'Problems', 'formexposed-check-your-forms' ),
					__( 'Bots blocked (30 days)', 'formexposed-check-your-forms' ),
					__( 'Report', 'formexposed-check-your-forms' ),
				),
				'yes'        => __( 'Yes', 'formexposed-check-your-forms' ),
				'no'         => __( 'No', 'formexposed-check-your-forms' ),
				'copy'       => __( 'Copy the host name', 'formexposed-check-your-forms' ),
				'copied'     => __( 'Copied', 'formexposed-check-your-forms' ),
				'noMatch'    => __( 'No site matches the search.', 'formexposed-check-your-forms' ),
			)
		);
	}

	/**
	 * Help topics of the page: what the page shows, how sites are matched, what is stored.
	 *
	 * @return array[] Title and paragraphs (plain text) by topic id.
	 */
	private static function help_topics() {
		return array(
			'fxm-help-page'    => array(
				__( 'Overview', 'formexposed-check-your-forms' ),
				array(
					__( 'The page lists every site of the formexposed account of the API key, matched with the child sites of MainWP, with the rating of the last check on formexposed.com.', 'formexposed-check-your-forms' ),
					__( 'A click on a tile filters the table, a click on a column heading sorts it, / jumps to the search field. "Export CSV" saves the rows shown.', 'formexposed-check-your-forms' ),
				),
			),
			'fxm-help-ratings' => array(
				__( 'Ratings and risk', 'formexposed-check-your-forms' ),
				array(
					__( 'Exposed: the contact forms of the site are open to spam bots. Partially protected: some protection was found, but not enough. Protected: the forms are protected. No contact form found: formexposed.com found no form to check.', 'formexposed-check-your-forms' ),
					__( 'The risk score runs from 0 to 100; a higher score means a higher risk. "Monitoring off" means that formexposed.com does not check the site again on its own.', 'formexposed-check-your-forms' ),
				),
			),
			'fxm-help-match'   => array(
				__( 'Matching child sites', 'formexposed-check-your-forms' ),
				array(
					__( 'Child sites and formexposed sites are matched by host name, without "www.". Sub-folder installs on one host all get the result of that host.', 'formexposed-check-your-forms' ),
					__( '"Not in formexposed yet" means that the account of the key has no site with this host name. Add it on formexposed.com under Agency → Import.', 'formexposed-check-your-forms' ),
				),
			),
			'fxm-help-data'    => array(
				__( 'Data', 'formexposed-check-your-forms' ),
				array(
					/* translators: %s: host name of the formexposed API */
					sprintf( __( 'The API key is sent only to %s. The list of the child sites is never sent anywhere; the matching happens in this dashboard.', 'formexposed-check-your-forms' ), self::api_host() ),
					__( 'The last list is kept in this dashboard so that the MainWP widgets can show it. Removing the key, deactivating or uninstalling the extension deletes it.', 'formexposed-check-your-forms' ),
				),
			),
		);
	}

	/**
	 * Help tabs on the page under Settings. MainWP hides them on its pages, see mainwp_help().
	 *
	 * @param WP_Screen $screen Current screen.
	 */
	public function help( $screen ) {
		if ( ! is_object( $screen ) || ! isset( $screen->id ) || ! self::is_own_page( $screen->id ) || ! method_exists( $screen, 'add_help_tab' ) ) {
			return;
		}
		foreach ( self::help_topics() as $id => $tab ) {
			$html = '';
			foreach ( $tab[1] as $paragraph ) {
				$html .= '<p>' . esc_html( $paragraph ) . '</p>';
			}
			$screen->add_help_tab(
				array(
					'id'      => $id,
					'title'   => $tab[0],
					'content' => $html,
				)
			);
		}
		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'More information', 'formexposed-check-your-forms' ) . '</strong></p><p>' . self::fe_link( '/', 'formexposed.com' ) . '</p>'
		);
	}

	/** The same help topics in the help sidebar of MainWP, only on the page of this extension. */
	public function mainwp_help() {
		$screen = get_current_screen();
		if ( ! $screen || ! self::is_own_page( $screen->id ) ) {
			return;
		}
		echo '<div class="fxm-help"><h2 class="ui header">' . esc_html__( 'formexposed portfolio', 'formexposed-check-your-forms' ) . '</h2>';
		foreach ( self::help_topics() as $topic ) {
			echo '<h3 class="ui small header">' . esc_html( $topic[0] ) . '</h3>';
			foreach ( $topic[1] as $paragraph ) {
				echo '<p>' . esc_html( $paragraph ) . '</p>';
			}
		}
		echo '</div>';
	}

	public function action_links( $links ) {
		return array( 'settings' => '<a href="' . esc_url( $this->page_url() ) . '">' . esc_html__( 'Settings', 'formexposed-check-your-forms' ) . '</a>' ) + (array) $links;
	}

	/** Name of the message transient of the current user, so one admin does not see the notice of another. */
	private static function msg_key() {
		return self::MSG . '_' . get_current_user_id();
	}

	private static function message( $kind, $text, $link = '' ) {
		set_transient( self::msg_key(), array( $kind, $text, $link ), 120 );
	}

	/** Stops a request of a user without the right to manage the extension. */
	private static function deny() {
		wp_die(
			esc_html__( 'You are not allowed to manage the formexposed portfolio.', 'formexposed-check-your-forms' ),
			esc_html__( 'formexposed portfolio', 'formexposed-check-your-forms' ),
			array(
				'response'  => 403,
				'back_link' => true,
			)
		);
	}

	public function save_key() {
		if ( ! current_user_can( 'manage_options' ) ) {
			self::deny();
		}
		check_admin_referer( 'formexposed_mainwp_key' );
		$key    = isset( $_POST['fxk'] ) && is_string( $_POST['fxk'] ) ? strtolower( trim( sanitize_text_field( wp_unslash( $_POST['fxk'] ) ) ) ) : '';
		$remove = isset( $_POST['remove'] ) && is_string( $_POST['remove'] ) && '1' === sanitize_key( wp_unslash( $_POST['remove'] ) );
		delete_transient( self::TRANSIENT );
		if ( $remove ) {
			self::forget();
			self::message( 'success', __( 'The API key was removed.', 'formexposed-check-your-forms' ) );
		} elseif ( '' === $key ) {
			self::message( 'warning', __( 'Enter an API key first.', 'formexposed-check-your-forms' ), '#fxm-key' );
		} elseif ( ! preg_match( '/^fxk_[a-f0-9]{40}$/', $key ) ) {
			self::message( 'error', __( 'This is not a formexposed API key (fxk_ followed by 40 characters).', 'formexposed-check-your-forms' ), '#fxm-key' );
		} else {
			$test = $this->fetch( $key );
			if ( is_wp_error( $test ) ) {
				self::message( 'error', __( 'The key was not saved:', 'formexposed-check-your-forms' ) . ' ' . $test->get_error_message(), '#fxm-key' );
			} else {
				update_option( self::OPT_KEY, $key, false );
				update_option( self::OPT_SAVED, time(), false );
				self::store( $key, $test );
				/* translators: %d: number of domains */
				self::message( 'success', sprintf( _n( 'Connected. formexposed.com knows %d site of your account.', 'Connected. formexposed.com knows %d sites of your account.', count( $test ), 'formexposed-check-your-forms' ), count( $test ) ) );
			}
		}
		wp_safe_redirect( $this->page_url() );
		exit;
	}

	/** "Refresh now": fetches the list at once and says how it went. */
	public function refresh() {
		if ( ! current_user_can( 'manage_options' ) ) {
			self::deny();
		}
		check_admin_referer( 'formexposed_mainwp_refresh' );
		delete_transient( self::TRANSIENT );
		$key  = (string) get_option( self::OPT_KEY );
		$wait = self::wait();
		if ( '' === $key ) {
			self::message( 'warning', __( 'Enter your formexposed API key first.', 'formexposed-check-your-forms' ), '#fxm-key' );
		} elseif ( $wait > 0 ) {
			/* translators: %d: number of seconds */
			self::message( 'warning', sprintf( _n( 'formexposed.com asked to wait. Please try again in %d second.', 'formexposed.com asked to wait. Please try again in %d seconds.', $wait, 'formexposed-check-your-forms' ), $wait ) );
		} else {
			$list = $this->fetch( $key );
			if ( is_wp_error( $list ) ) {
				self::remember_error( $list );
				self::message( 'error', $list->get_error_message(), self::is_key_error( $list ) ? '#fxm-key' : '' );
			} else {
				self::store( $key, $list );
				/* translators: %d: number of sites */
				self::message( 'success', sprintf( _n( 'Updated: formexposed.com knows %d site of your account.', 'Updated: formexposed.com knows %d sites of your account.', count( $list ), 'formexposed-check-your-forms' ), count( $list ) ) );
			}
		}
		wp_safe_redirect( $this->page_url() );
		exit;
	}

	/** Deletes the key and everything that came with it (stored list, last error, the date of the key). */
	private static function forget() {
		delete_option( self::OPT_KEY );
		delete_option( self::OPT_SAVED );
		delete_option( self::OPT_CACHE );
		delete_transient( self::ERROR );
		delete_transient( self::TRANSIENT );
	}

	/** Deactivation: the stored list and the last error go, the key stays. */
	public static function deactivate() {
		delete_option( self::OPT_CACHE );
		delete_transient( self::ERROR );
		delete_transient( self::TRANSIENT );
	}

	/** One request to GET /api/v1/domains. Returns the list or WP_Error with a sentence a person understands. */
	private function fetch( $key ) {
		$r = wp_remote_get(
			self::API . '/api/v1/domains',
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => 5 * MB_IN_BYTES,
				// Only the name and version of the extension; the address of this dashboard is not sent.
				'user-agent'          => 'formexposed-check-your-forms/' . FORMEXPOSED_MAINWP_VERSION,
				'headers'             => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				),
			)
		);
		if ( is_wp_error( $r ) ) {
			$why = $r->get_error_message();
			if ( false !== stripos( $why, 'timed out' ) || false !== stripos( $why, 'timeout' ) ) {
				return new WP_Error( 'http', __( 'formexposed.com did not answer within 10 seconds. Please try again later.', 'formexposed-check-your-forms' ) );
			}
			/* translators: %s: error message */
			return new WP_Error( 'http', sprintf( __( 'formexposed.com could not be reached (%s). The server of this dashboard may block outgoing requests.', 'formexposed-check-your-forms' ), $why ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $r );
		$j    = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( 200 === $code && is_array( $j ) && isset( $j['data'] ) && is_array( $j['data'] ) ) {
			$list = array();
			foreach ( $j['data'] as $d ) {
				if ( is_array( $d ) ) {
					$list[] = self::clean_domain( $d );
				}
			}
			return $list;
		}
		if ( 200 === $code ) {
			return new WP_Error( 'api', __( 'formexposed.com sent an answer this extension cannot read. Please try again later.', 'formexposed-check-your-forms' ) );
		}
		$err = is_array( $j ) && isset( $j['error']['code'] ) && is_string( $j['error']['code'] ) ? sanitize_key( $j['error']['code'] ) : '';
		$err = '' !== $err ? $err : 'http_' . $code;
		switch ( $err ) {
			case 'unauthorized':
				return new WP_Error( 'key', __( 'formexposed.com does not accept this API key. It may have been revoked or may have expired - create a new one under Agency → API.', 'formexposed-check-your-forms' ) );
			case 'forbidden':
				return new WP_Error( 'key', __( 'This API key may no longer read the workspace it belongs to. Create a new key under Agency → API.', 'formexposed-check-your-forms' ) );
			case 'plan':
				return new WP_Error( 'key', __( 'The API is part of the Business plan. The account of this key has no Business plan (any more).', 'formexposed-check-your-forms' ) );
			case 'rate_limited':
				$retry = (int) wp_remote_retrieve_header( $r, 'retry-after' );
				return new WP_Error( 'rate', __( 'Too many requests to formexposed.com in the last minute. Please try again shortly.', 'formexposed-check-your-forms' ), array( 'retry' => max( 30, min( 300, $retry ) ) ) );
		}
		if ( $code >= 500 ) {
			/* translators: %d: HTTP status code such as 503 */
			return new WP_Error( 'api', sprintf( __( 'formexposed.com is not available at the moment (HTTP %d). Please try again later.', 'formexposed-check-your-forms' ), $code ) );
		}
		/* translators: %s: error code */
		return new WP_Error( 'api', sprintf( __( 'formexposed.com answered with an error: %s', 'formexposed-check-your-forms' ), $err ) );
	}

	/** Whether an error is about the key (then the page points at the key form). */
	private static function is_key_error( $error ) {
		return is_wp_error( $error ) && 'key' === $error->get_error_code();
	}

	/**
	 * A failed request is remembered for 60 seconds (or as long as formexposed.com asks to wait), so the
	 * page does not ask again on every reload.
	 *
	 * @param WP_Error $error Error of fetch().
	 */
	private static function remember_error( $error ) {
		$data  = $error->get_error_data();
		$retry = is_array( $data ) && isset( $data['retry'] ) ? (int) $data['retry'] : 0;
		set_transient(
			self::ERROR,
			array(
				'code'  => $error->get_error_code(),
				'text'  => $error->get_error_message(),
				'until' => time() + max( 60, $retry ),
				'wait'  => $retry > 0 ? time() + $retry : 0,
			),
			max( 60, $retry )
		);
	}

	/** The last remembered error as WP_Error, or null. */
	private static function last_error() {
		$e = get_transient( self::ERROR );
		if ( ! is_array( $e ) || empty( $e['until'] ) || (int) $e['until'] <= time() ) {
			return null;
		}
		return new WP_Error( isset( $e['code'] ) ? (string) $e['code'] : 'api', isset( $e['text'] ) ? (string) $e['text'] : '' );
	}

	/** Seconds that formexposed.com asked to wait before the next request (0 = none). */
	private static function wait() {
		$e = get_transient( self::ERROR );
		return is_array( $e ) && ! empty( $e['wait'] ) ? max( 0, (int) $e['wait'] - time() ) : 0;
	}

	/**
	 * One domain of the API answer, with only the fields this page uses, each sanitized:
	 * hostname, label, workspace, level (one of levels() or ''), score, problems, bots_blocked_30d (number or null),
	 * last_check, monitoring (daily, weekly, monthly, off or ''), verified (true, false or null) and report_url.
	 */
	private static function clean_domain( array $d ) {
		$number     = static function ( $v ) {
			return is_numeric( $v ) ? absint( $v ) : null;
		};
		$level      = isset( $d['level'] ) && is_string( $d['level'] ) ? sanitize_key( $d['level'] ) : '';
		$monitoring = isset( $d['monitoring'] ) && is_string( $d['monitoring'] ) ? sanitize_key( $d['monitoring'] ) : '';
		return array(
			'hostname'         => isset( $d['hostname'] ) && is_string( $d['hostname'] ) ? sanitize_text_field( $d['hostname'] ) : '',
			'label'            => isset( $d['label'] ) && is_string( $d['label'] ) ? sanitize_text_field( $d['label'] ) : '',
			'workspace'        => isset( $d['workspace']['name'] ) && is_string( $d['workspace']['name'] ) ? sanitize_text_field( $d['workspace']['name'] ) : '',
			'level'            => isset( self::levels()[ $level ] ) ? $level : '',
			'score'            => isset( $d['score'] ) ? $number( $d['score'] ) : null,
			'problems'         => isset( $d['problems'] ) ? $number( $d['problems'] ) : null,
			'bots_blocked_30d' => isset( $d['bots_blocked_30d'] ) ? $number( $d['bots_blocked_30d'] ) : null,
			'last_check'       => isset( $d['last_check'] ) && is_string( $d['last_check'] ) ? sanitize_text_field( $d['last_check'] ) : '',
			'monitoring'       => isset( self::monitoring_labels()[ $monitoring ] ) ? $monitoring : '',
			'verified'         => isset( $d['verified'] ) && is_bool( $d['verified'] ) ? $d['verified'] : null,
			'report_url'       => isset( $d['report_url'] ) && is_string( $d['report_url'] ) ? esc_url_raw( $d['report_url'], array( 'https' ) ) : '',
		);
	}

	/** Short fingerprint of a key: a stored list is only shown for the key it was fetched with. */
	private static function fingerprint( $key ) {
		return substr( hash( 'sha256', (string) $key ), 0, 16 );
	}

	/** Stores the list of a key with the time it was fetched (option, not autoloaded). */
	private static function store( $key, $domains ) {
		update_option(
			self::OPT_CACHE,
			array(
				'key'  => self::fingerprint( $key ),
				'time' => time(),
				'list' => array_values( (array) $domains ),
			),
			false
		);
		delete_transient( self::ERROR );
	}

	/** The stored list of the saved key: array( 'time' => int, 'list' => array ) or null. */
	private static function stored() {
		$key   = (string) get_option( self::OPT_KEY );
		$cache = get_option( self::OPT_CACHE );
		if ( '' === $key || ! is_array( $cache ) || ! isset( $cache['key'], $cache['time'], $cache['list'] ) || ! is_array( $cache['list'] )
			|| ! hash_equals( self::fingerprint( $key ), (string) $cache['key'] ) ) {
			return null;
		}
		return array(
			'time' => (int) $cache['time'],
			'list' => $cache['list'],
		);
	}

	/**
	 * The domains of the account. Fresh for 10 minutes; when a new request fails, the last list is shown with
	 * the error. Returns array( 'list', 'time', 'error' ) or WP_Error when there is no list at all.
	 */
	public function domains() {
		$key = (string) get_option( self::OPT_KEY );
		if ( '' === $key ) {
			return new WP_Error( 'no_key', __( 'Enter your formexposed API key first.', 'formexposed-check-your-forms' ) );
		}
		$stored = self::stored();
		if ( $stored && time() - $stored['time'] < self::FRESH ) {
			return $stored + array( 'error' => null );
		}
		$error = self::last_error();
		if ( ! $error ) {
			$list = $this->fetch( $key );
			if ( ! is_wp_error( $list ) ) {
				self::store( $key, $list );
				return array(
					'list'  => $list,
					'time'  => time(),
					'error' => null,
				);
			}
			self::remember_error( $list );
			$error = $list;
		}
		if ( $stored && ! self::is_key_error( $error ) ) {
			return $stored + array( 'error' => $error );
		}
		return $error;
	}

	/** The child sites of MainWP (id, name, url) - or none without MainWP. */
	public function sites() {
		if ( ! $this->child_key ) {
			return array();
		}
		$s     = apply_filters( 'mainwp_getsites', FORMEXPOSED_MAINWP_FILE, $this->child_key, null );
		$sites = array();
		foreach ( is_array( $s ) ? $s : array() as $site ) {
			if ( is_array( $site ) ) {
				$sites[] = array(
					'id'   => isset( $site['id'] ) && is_numeric( $site['id'] ) ? absint( $site['id'] ) : 0,
					'name' => isset( $site['name'] ) && is_scalar( $site['name'] ) ? sanitize_text_field( (string) $site['name'] ) : '',
					'url'  => isset( $site['url'] ) && is_string( $site['url'] ) ? esc_url_raw( $site['url'] ) : '',
				);
			}
		}
		return $sites;
	}

	public static function host_of( $url ) {
		$h = (string) wp_parse_url( (string) $url, PHP_URL_HOST );
		$h = function_exists( 'mb_strtolower' ) ? mb_strtolower( $h, 'UTF-8' ) : strtolower( $h );
		return preg_replace( '/^www\./', '', $h );
	}

	/**
	 * Host name to compare: lower case, without "www.", domains with umlauts in the ASCII form (xn--…) that
	 * formexposed.com uses. MainWP keeps the address the way it was typed in.
	 */
	private static function host_key( $host ) {
		$h = self::host_of( 'https://' . $host );
		if ( ! preg_match( '/[^\x20-\x7e]/', $h ) ) {
			return $h;
		}
		$ascii = false;
		if ( function_exists( 'idn_to_ascii' ) && defined( 'INTL_IDNA_VARIANT_UTS46' ) ) {
			$ascii = idn_to_ascii( $h, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46 );
		} elseif ( class_exists( '\WpOrg\Requests\IdnaEncoder' ) ) {
			// Without the PHP extension "intl": the encoder WordPress uses for its own requests.
			try {
				$ascii = \WpOrg\Requests\IdnaEncoder::encode( $h );
			} catch ( Exception $e ) {
				$ascii = false;
			}
		}
		return is_string( $ascii ) && '' !== $ascii ? $ascii : $h;
	}

	/**
	 * Domains by host name. A host can be in the account more than once (in two workspaces, or with and without
	 * "www."), so every entry is a list; the domain with the latest check comes first.
	 */
	private static function group_by_host( $domains ) {
		$hosts = array();
		foreach ( (array) $domains as $d ) {
			if ( is_array( $d ) && isset( $d['hostname'] ) && '' !== (string) $d['hostname'] ) {
				$h             = self::host_key( (string) $d['hostname'] );
				$h             = '' !== $h ? $h : strtolower( (string) $d['hostname'] );
				$hosts[ $h ][] = $d;
			}
		}
		foreach ( $hosts as $h => $list ) {
			if ( count( $list ) > 1 ) {
				usort(
					$list,
					static function ( $a, $b ) {
						return self::check_time( $b ) - self::check_time( $a );
					}
				);
				$hosts[ $h ] = $list;
			}
		}
		return $hosts;
	}

	/** Rows: every child site, with its formexposed domain if there is one; then the formexposed domains without a child site. */
	public function rows( $domains, $sites ) {
		$by_host = self::group_by_host( $domains );
		$rows    = array();
		$matched = array();
		foreach ( (array) $sites as $s ) {
			$h   = self::host_of( isset( $s['url'] ) ? $s['url'] : '' );
			$key = self::host_key( $h );
			// One row per domain, so a host in two workspaces shows both results.
			foreach ( isset( $by_host[ $key ] ) ? $by_host[ $key ] : array( null ) as $d ) {
				$rows[] = array(
					'name' => isset( $s['name'] ) && '' !== (string) $s['name'] ? (string) $s['name'] : $h,
					'host' => $h,
					'id'   => isset( $s['id'] ) ? (int) $s['id'] : 0,
					'd'    => $d,
				);
			}
			$matched[ $key ] = true;
		}
		// Removed only after the loop: several child sites on one host (sub-folder installs) all get the domain.
		foreach ( array_keys( $matched ) as $h ) {
			unset( $by_host[ $h ] );
		}
		foreach ( $by_host as $h => $list ) {
			foreach ( $list as $d ) {
				$rows[] = array(
					'name'    => ! empty( $d['label'] ) ? (string) $d['label'] : $h,
					'host'    => $h,
					'id'      => 0,
					'd'       => $d,
					'only_fe' => true,
				);
			}
		}
		foreach ( $rows as $i => $r ) {
			$rows[ $i ]['key'] = self::classify( $r['d'] );
		}
		return $rows;
	}

	/** Key of a row: one of levels(), 'none' (not checked yet) or 'missing' (not in formexposed). */
	private static function classify( $d ) {
		if ( ! $d ) {
			return 'missing';
		}
		return isset( $d['level'] ) && isset( self::levels()[ (string) $d['level'] ] ) ? (string) $d['level'] : 'none';
	}

	/** Level key -> colour and words. */
	public static function levels() {
		return array(
			'exposed'             => array( '#b32d2e', __( 'Exposed', 'formexposed-check-your-forms' ) ),
			'partially_protected' => array( '#8a5d00', __( 'Partially protected', 'formexposed-check-your-forms' ) ),
			'protected'           => array( '#00750f', __( 'Protected', 'formexposed-check-your-forms' ) ),
			'no_form'             => array( '#50575e', __( 'No contact form found', 'formexposed-check-your-forms' ) ),
		);
	}

	/** Monitoring of a site on formexposed.com: how often it is checked again on its own. */
	private static function monitoring_labels() {
		return array(
			'daily'   => __( 'Monitoring: daily', 'formexposed-check-your-forms' ),
			'weekly'  => __( 'Monitoring: weekly', 'formexposed-check-your-forms' ),
			'monthly' => __( 'Monitoring: monthly', 'formexposed-check-your-forms' ),
			'off'     => __( 'Monitoring off', 'formexposed-check-your-forms' ),
		);
	}

	/** Dashicon of a level. */
	private static function level_icon( $level ) {
		$icons = array(
			'exposed'             => 'dashicons-warning',
			'partially_protected' => 'dashicons-shield',
			'protected'           => 'dashicons-shield-alt',
			'no_form'             => 'dashicons-minus',
		);
		return isset( $icons[ $level ] ) ? $icons[ $level ] : 'dashicons-clock';
	}

	/** Words of a row key, also for "Not checked yet" and "Not in formexposed yet". */
	private static function key_label( $key ) {
		$levels = self::levels();
		if ( isset( $levels[ $key ] ) ) {
			return $levels[ $key ][1];
		}
		return 'missing' === $key ? __( 'Not in formexposed yet', 'formexposed-check-your-forms' ) : __( 'Not checked yet', 'formexposed-check-your-forms' );
	}

	/** Colour of a row key. */
	private static function key_colour( $key ) {
		$levels = self::levels();
		if ( isset( $levels[ $key ] ) ) {
			return $levels[ $key ][0];
		}
		return 'missing' === $key ? '#2271b1' : '#50575e';
	}

	/** Unix time of the last check of a domain, 0 when unknown. */
	private static function check_time( $d ) {
		return $d && ! empty( $d['last_check'] ) ? self::time_of( (string) $d['last_check'] ) : 0;
	}

	/**
	 * Unix time of a date from the API, 0 when it is none. formexposed.com sends the local time of its server
	 * ("2026-12-24 01:00:54", Europe/Warsaw) without a time zone; a date with a time zone keeps its own.
	 */
	private static function time_of( $date ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}/', $date ) ) {
			return 0;
		}
		try {
			$time = new DateTimeImmutable( $date, new DateTimeZone( 'Europe/Warsaw' ) );
		} catch ( Exception $e ) {
			return 0;
		}
		return max( 0, $time->getTimestamp() );
	}

	/**
	 * Date of the last check: relative ("3 days ago"), the full date in the title, and a mark when the
	 * check is older than 30 days.
	 *
	 * @param string $last_check Date from the API.
	 */
	private static function last_check_cell( $last_check ) {
		$time = self::time_of( (string) $last_check );
		if ( $time <= 0 ) {
			echo '<span class="fxm-muted">–</span>';
			return;
		}
		$full = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );
		$ago  = $time <= time()
			/* translators: %s: time span such as "3 days" */
			? sprintf( __( '%s ago', 'formexposed-check-your-forms' ), human_time_diff( $time, time() ) )
			: wp_date( get_option( 'date_format' ), $time );
		printf( '<time datetime="%1$s" title="%2$s">%3$s</time>', esc_attr( gmdate( 'c', $time ) ), esc_attr( $full ), esc_html( $ago ) );
		echo '<span class="fxm-sub">' . esc_html( wp_date( get_option( 'date_format' ), $time ) ) . '</span>';
		if ( time() - $time > 30 * DAY_IN_SECONDS ) {
			echo ' <span class="fxm-badge fxm-badge-stale">' . esc_html__( 'older than 30 days', 'formexposed-check-your-forms' ) . '</span>';
		}
	}

	/**
	 * Summary tiles with the number of sites per rating. With the script they filter the table.
	 *
	 * @param array $count Sites per key.
	 * @param int   $total All sites.
	 */
	private function summary( $count, $total ) {
		$levels = self::levels();
		$tiles  = array(
			'all'                 => array( __( 'All sites', 'formexposed-check-your-forms' ), 'dashicons-admin-site-alt3', $total ),
			'exposed'             => array( $levels['exposed'][1], self::level_icon( 'exposed' ), $count['exposed'] ),
			'partially_protected' => array( $levels['partially_protected'][1], self::level_icon( 'partially_protected' ), $count['partially_protected'] ),
			'protected'           => array( $levels['protected'][1], self::level_icon( 'protected' ), $count['protected'] ),
			'no_form'             => array( $levels['no_form'][1], self::level_icon( 'no_form' ), $count['no_form'] ),
			'none'                => array( __( 'Not checked yet', 'formexposed-check-your-forms' ), self::level_icon( 'none' ), $count['none'] ),
		);
		if ( $this->child_key ) {
			$tiles['missing'] = array( __( 'Child sites not in formexposed', 'formexposed-check-your-forms' ), 'dashicons-plus-alt', $count['missing'] );
		}
		echo '<h2 class="screen-reader-text">' . esc_html__( 'Summary', 'formexposed-check-your-forms' ) . '</h2>';
		echo '<div class="fxm-tiles" role="group" aria-label="' . esc_attr__( 'Summary: filter the table by rating', 'formexposed-check-your-forms' ) . '">';
		foreach ( $tiles as $key => $tile ) {
			if ( 'all' !== $key && in_array( $key, array( 'no_form', 'none', 'missing' ), true ) && 0 === (int) $tile[2] ) {
				continue;
			}
			printf(
				'<button type="button" class="fxm-tile fxm-tone-%1$s" data-fxm-filter="%1$s" aria-pressed="%2$s"><span class="dashicons %3$s" aria-hidden="true"></span><span class="fxm-tile-number">%4$s</span><span class="fxm-tile-label">%5$s</span></button>',
				esc_attr( $key ),
				esc_attr( 'all' === $key ? 'true' : 'false' ),
				esc_attr( $tile[1] ),
				esc_html( number_format_i18n( (int) $tile[2] ) ),
				esc_html( $tile[0] )
			);
		}
		echo '</div>';

		// Share of each rating as one bar; the words are in the label, the colours only repeat them.
		$parts = array();
		$words = array();
		foreach ( array( 'exposed', 'partially_protected', 'protected', 'no_form', 'none', 'missing' ) as $key ) {
			if ( empty( $count[ $key ] ) ) {
				continue;
			}
			$label         = number_format_i18n( (int) $count[ $key ] ) . ' ' . ( isset( $tiles[ $key ] ) ? $tiles[ $key ][0] : self::key_label( $key ) );
			$parts[ $key ] = array( (int) $count[ $key ], $label );
			$words[]       = $label;
		}
		if ( $total > 0 && $parts ) {
			echo '<div class="fxm-bar" role="img" aria-label="' . esc_attr( implode( ', ', $words ) ) . '">';
			foreach ( $parts as $key => $part ) {
				printf( '<span class="fxm-bar-part fxm-tone-%1$s" style="%2$s" title="%3$s"></span>', esc_attr( $key ), esc_attr( 'flex-grow:' . (int) $part[0] ), esc_attr( $part[1] ) );
			}
			echo '</div>';
		}
	}

	/**
	 * Key figures of the portfolio: average risk, problems, blocked bots, checks older than 30 days and, when
	 * formexposed.com says so, sites without monitoring. Counted per domain, not per row: several child sites on
	 * one host share one check.
	 *
	 * @param array $domains Domains of the account.
	 */
	private static function kpis( $domains ) {
		$scores  = array();
		$probs   = 0;
		$bots    = 0;
		$stale   = 0;
		$off     = 0;
		$watched = 0;
		foreach ( self::group_by_host( $domains ) as $list ) {
			$blocked = 0;
			foreach ( $list as $d ) {
				if ( isset( $d['score'] ) && null !== $d['score'] ) {
					$scores[] = min( 100, (int) $d['score'] );
				}
				$probs += isset( $d['problems'] ) ? (int) $d['problems'] : 0;
				// Blocked bots belong to the host: a second entry of the same host repeats the number.
				$blocked = max( $blocked, isset( $d['bots_blocked_30d'] ) ? (int) $d['bots_blocked_30d'] : 0 );
				$time    = self::check_time( $d );
				$stale  += $time > 0 && time() - $time > 30 * DAY_IN_SECONDS ? 1 : 0;
				if ( ! empty( $d['monitoring'] ) ) {
					++$watched;
					$off += 'off' === $d['monitoring'] ? 1 : 0;
				}
			}
			$bots += $blocked;
		}
		$avg  = $scores ? (int) round( array_sum( $scores ) / count( $scores ) ) : null;
		$note = '';
		if ( $scores ) {
			/* translators: %d: number of checked sites */
			$note = sprintf( _n( 'of %d checked site', 'of %d checked sites', count( $scores ), 'formexposed-check-your-forms' ), count( $scores ) );
		}
		$items = array(
			array( 'dashicons-performance', __( 'Average risk', 'formexposed-check-your-forms' ), $avg, '/100', null === $avg ? '' : ( $avg >= 67 ? 'exposed' : ( $avg >= 34 ? 'partially_protected' : 'protected' ) ), $note ),
			array( 'dashicons-warning', __( 'Problems found', 'formexposed-check-your-forms' ), $probs, '', $probs ? 'exposed' : 'protected', '' ),
			array( 'dashicons-shield', __( 'Bots blocked (30 days)', 'formexposed-check-your-forms' ), $bots, '', 'all', '' ),
			array( 'dashicons-clock', __( 'Checks older than 30 days', 'formexposed-check-your-forms' ), $stale, '', $stale ? 'partially_protected' : 'protected', '' ),
		);
		if ( $watched > 0 ) {
			$items[] = array( 'dashicons-visibility', __( 'Sites without monitoring', 'formexposed-check-your-forms' ), $off, '', $off ? 'partially_protected' : 'protected', '' );
		}
		echo '<dl class="fxm-kpis">';
		foreach ( $items as $k ) {
			echo '<div class="' . esc_attr( 'fxm-kpi fxm-tone-' . ( '' !== $k[4] ? $k[4] : 'none' ) ) . '">';
			echo '<dt><span class="' . esc_attr( 'dashicons ' . $k[0] ) . '" aria-hidden="true"></span>' . esc_html( $k[1] ) . '</dt>';
			echo '<dd><span data-fxm-count="' . esc_attr( null === $k[2] ? '' : (string) $k[2] ) . '">' . esc_html( null === $k[2] ? '–' : number_format_i18n( $k[2] ) ) . '</span>';
			if ( '' !== $k[3] && null !== $k[2] ) {
				echo '<small>' . esc_html( $k[3] ) . '</small>';
			}
			if ( '' !== $k[5] ) {
				echo '<span class="fxm-kpi-note">' . esc_html( $k[5] ) . '</span>';
			}
			echo '</dd></div>';
		}
		echo '</dl>';
	}

	/**
	 * Every checked site on one line from low to high risk. A dot names the site and leads to its row; the tip
	 * is plain CSS, so it also works without the script.
	 *
	 * @param array $rows Rows of the table (with 'key').
	 */
	private static function landscape( $rows ) {
		$dots  = array();
		$taken = array();
		foreach ( $rows as $i => $r ) {
			if ( ! $r['d'] || ! isset( $r['d']['score'] ) || null === $r['d']['score'] ) {
				continue;
			}
			$score = min( 100, (int) $r['d']['score'] );
			// Dots closer than 7 points overlap on a phone (16 px dot on a ~300 px line), so such a dot moves
			// one row up. Checked against every placed dot, not against fixed slots: 10 and 11 must not share a row.
			$level = 0;
			while ( $level < 3 && isset( $taken[ $level ] ) && self::near( $taken[ $level ], $score ) ) {
				++$level;
			}
			$taken[ $level ][] = $score;
			$dots[]            = array( $i, $score, $level, $r );
		}
		if ( ! $dots ) {
			return;
		}
		?>
		<section class="fxm-card fxm-land" aria-labelledby="fxm-land-title">
			<h2 id="fxm-land-title"><?php esc_html_e( 'Risk of the sites', 'formexposed-check-your-forms' ); ?></h2>
			<div class="fxm-land-track">
				<span class="fxm-land-zone is-low" aria-hidden="true"></span><span class="fxm-land-zone is-mid" aria-hidden="true"></span><span class="fxm-land-zone is-high" aria-hidden="true"></span>
				<?php foreach ( $dots as $dot ) : ?>
					<?php
					$r = $dot[3];
					/* translators: 1: site name, 2: risk score from 0 to 100, 3: rating such as "Exposed" */
					$text = sprintf( __( '%1$s: risk %2$d/100, %3$s', 'formexposed-check-your-forms' ), $r['name'], $dot[1], self::key_label( $r['key'] ) );
					?>
					<a class="fxm-land-dot fxm-tone-<?php echo esc_attr( $r['key'] . ( $dot[1] > 80 ? ' is-right' : ( $dot[1] < 15 ? ' is-left' : '' ) ) ); ?>" href="<?php echo esc_url( '#fxm-site-' . $dot[0] ); ?>" style="<?php echo esc_attr( 'left:' . $dot[1] . '%;bottom:' . ( 10 + $dot[2] * 18 ) . 'px' ); ?>" aria-label="<?php echo esc_attr( $text ); ?>">
						<span class="fxm-land-tip" aria-hidden="true"><strong><?php echo esc_html( $r['name'] ); ?></strong> <?php echo esc_html( sprintf( /* translators: %d: risk score from 0 to 100 */ __( 'Risk %d/100', 'formexposed-check-your-forms' ), $dot[1] ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>
			<div class="fxm-land-axis" aria-hidden="true"><span><?php echo esc_html( '0 · ' . __( 'low risk', 'formexposed-check-your-forms' ) ); ?></span><span><?php echo esc_html( '50' ); ?></span><span><?php echo esc_html( __( 'high risk', 'formexposed-check-your-forms' ) . ' · 100' ); ?></span></div>
		</section>
		<?php
	}

	/**
	 * Whether a score lies within 7 points of one of the given scores.
	 *
	 * @param int[] $scores Scores already on a row.
	 * @param int   $score  Score to place.
	 * @return bool
	 */
	private static function near( $scores, $score ) {
		foreach ( $scores as $other ) {
			if ( abs( $other - $score ) < 7 ) {
				return true;
			}
		}
		return false;
	}

	/** First steps, shown until a key is saved. */
	private static function onboarding() {
		$steps = array(
			array( 'dashicons-admin-network', __( 'Create a key', 'formexposed-check-your-forms' ), __( 'On formexposed.com under Agency → API (Business plan).', 'formexposed-check-your-forms' ) ),
			array( 'dashicons-lock', __( 'Save it here', 'formexposed-check-your-forms' ), __( 'The key is checked once and then kept in this dashboard only.', 'formexposed-check-your-forms' ) ),
			array( 'dashicons-chart-bar', __( 'See the portfolio', 'formexposed-check-your-forms' ), __( 'Rating, risk score, problems and blocked bots of every site in one table.', 'formexposed-check-your-forms' ) ),
		);
		echo '<div class="fxm-card fxm-welcome"><h2>' . esc_html__( 'Connect formexposed in three steps', 'formexposed-check-your-forms' ) . '</h2><ol class="fxm-steps">';
		foreach ( $steps as $step ) {
			printf( '<li><span class="dashicons %1$s" aria-hidden="true"></span><strong>%2$s</strong><span>%3$s</span></li>', esc_attr( $step[0] ), esc_html( $step[1] ), esc_html( $step[2] ) );
		}
		echo '</ol><p class="fxm-welcome-actions">';
		echo '<a class="button button-primary" href="#fxm-key" data-fxm-focus-key>' . esc_html__( 'Enter the API key', 'formexposed-check-your-forms' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( self::API . '/agency?tab=api' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open Agency → API', 'formexposed-check-your-forms' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'formexposed-check-your-forms' ) . '</span><span class="dashicons dashicons-external" aria-hidden="true"></span></a>';
		echo '</p></div>';
	}

	/** A link to a page of formexposed.com in a new tab, with the words for screen readers. */
	private static function fe_link( $path, $text ) {
		return '<a href="' . esc_url( self::API . $path ) . '" target="_blank" rel="noopener">' . esc_html( $text ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'formexposed-check-your-forms' ) . '</span></a>';
	}

	/** Allowed HTML for the sentences with links, times and code. */
	private static function allowed_html() {
		return array(
			'a'    => array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			),
			'span' => array( 'class' => true ),
			'code' => array(),
			'time' => array(
				'datetime' => true,
				'title'    => true,
			),
		);
	}

	/** A short time such as "3 minutes ago" with the full date in the title. */
	private static function ago( $time ) {
		$time = (int) $time;
		/* translators: %s: time span such as "3 minutes" */
		$ago = sprintf( __( '%s ago', 'formexposed-check-your-forms' ), human_time_diff( min( $time, time() ), time() ) );
		return '<time datetime="' . esc_attr( gmdate( 'c', $time ) ) . '" title="' . esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ) . '">' . esc_html( $ago ) . '</time>';
	}

	/** "List updated 3 minutes ago." */
	private static function updated( $time ) {
		echo wp_kses(
			sprintf(
				/* translators: %s: time such as "3 minutes ago" */
				__( 'List updated %s.', 'formexposed-check-your-forms' ),
				self::ago( $time )
			),
			self::allowed_html()
		);
	}

	public function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			self::deny();
		}
		if ( $this->child_key ) {
			do_action( 'mainwp_pageheader_extensions', FORMEXPOSED_MAINWP_FILE );
		}
		$msg = get_transient( self::msg_key() );
		delete_transient( self::msg_key() );
		$data   = $this->domains();
		$error  = is_wp_error( $data ) ? $data : $data['error'];
		$rows   = is_wp_error( $data ) ? array() : $this->rows( $data['list'], $this->sites() );
		$count  = array_fill_keys( array( 'exposed', 'partially_protected', 'protected', 'no_form', 'none', 'missing' ), 0 );
		$bots   = 0;
		$spaces = array();
		foreach ( $rows as $r ) {
			++$count[ $r['key'] ];
			if ( $r['d'] && isset( $r['d']['bots_blocked_30d'] ) && null !== $r['d']['bots_blocked_30d'] ) {
				$bots = max( $bots, (int) $r['d']['bots_blocked_30d'] );
			}
			if ( $r['d'] && ! empty( $r['d']['workspace'] ) ) {
				$name            = (string) $r['d']['workspace'];
				$spaces[ $name ] = isset( $spaces[ $name ] ) ? $spaces[ $name ] + 1 : 1;
			}
		}
		// With more than one workspace, a row names its workspace unless it is the one most sites are in.
		arsort( $spaces );
		$main_space = count( $spaces ) > 1 ? (string) key( $spaces ) : null;
		$has_key    = '' !== (string) get_option( self::OPT_KEY );
		$saved      = (int) get_option( self::OPT_SAVED );
		$monitoring = self::monitoring_labels();
		?>
		<div class="wrap fxm-wrap" data-fxm-mainwp="<?php echo esc_attr( $this->child_key ? '1' : '0' ); ?>">
			<h1 class="fxm-title"><span class="dashicons dashicons-shield-alt" aria-hidden="true"></span> <?php esc_html_e( 'formexposed portfolio', 'formexposed-check-your-forms' ); ?></h1>
			<p class="description fxm-lead">
				<?php esc_html_e( 'Contact form protection of your sites, from formexposed.com.', 'formexposed-check-your-forms' ); ?>
				<?php if ( ! is_wp_error( $data ) ) : ?>
					<span class="fxm-updated"><?php self::updated( $data['time'] ); ?></span>
				<?php endif; ?>
			</p>
			<?php if ( is_array( $msg ) && isset( $msg[0], $msg[1] ) ) : ?>
				<?php $kind = in_array( $msg[0], array( 'success', 'warning', 'error' ), true ) ? $msg[0] : 'info'; ?>
				<div class="<?php echo esc_attr( 'notice notice-' . $kind . ' is-dismissible fxm-notice' ); ?>" role="<?php echo esc_attr( 'error' === $kind ? 'alert' : 'status' ); ?>"><p><?php echo esc_html( $msg[1] ); ?>
				<?php if ( ! empty( $msg[2] ) && '#fxm-key' === $msg[2] ) : ?>
					<a href="#fxm-key" data-fxm-focus-key><?php esc_html_e( 'Go to the API key', 'formexposed-check-your-forms' ); ?></a>
				<?php endif; ?>
				</p></div>
			<?php endif; ?>

			<?php if ( ! is_wp_error( $data ) ) : ?>
				<?php if ( $error ) : ?>
				<div class="notice notice-warning inline fxm-stale" role="status"><p><span class="dashicons dashicons-warning" aria-hidden="true"></span>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: 1: error message, 2: time such as "2 hours ago" */
							__( '%1$s The list below is from %2$s.', 'formexposed-check-your-forms' ),
							esc_html( $error->get_error_message() ),
							self::ago( $data['time'] )
						),
						self::allowed_html()
					);
					?>
				</p></div>
				<?php endif; ?>
				<?php $this->summary( $count, count( $rows ) ); ?>
				<?php self::kpis( $data['list'] ); ?>
				<?php self::landscape( $rows ); ?>
			<h2 class="fxm-section-title"><?php esc_html_e( 'Sites', 'formexposed-check-your-forms' ); ?></h2>
			<div class="fxm-toolbar">
				<p class="fxm-shown" role="status" data-fxm-shown></p>
				<form class="fxm-refresh-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="formexposed_mainwp_refresh">
					<?php wp_nonce_field( 'formexposed_mainwp_refresh' ); ?>
					<button type="submit" class="button fxm-refresh" data-fxm-refresh><span class="dashicons dashicons-update" aria-hidden="true"></span> <span class="fxm-refresh-text"><?php esc_html_e( 'Refresh now', 'formexposed-check-your-forms' ); ?></span></button>
				</form>
			</div>
			<div class="formexposed-mainwp-scroll">
			<table class="widefat striped fxm-table">
				<caption class="screen-reader-text"><?php esc_html_e( 'Sites with their formexposed rating', 'formexposed-check-your-forms' ); ?></caption>
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Site', 'formexposed-check-your-forms' ); ?></th>
					<th scope="col" data-fxm-sortlabel="<?php esc_attr_e( 'Risk score', 'formexposed-check-your-forms' ); ?>"><?php esc_html_e( 'Rating', 'formexposed-check-your-forms' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Last check', 'formexposed-check-your-forms' ); ?></th>
					<th scope="col" class="fxm-num"><?php esc_html_e( 'Problems', 'formexposed-check-your-forms' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Bots blocked (30 days)', 'formexposed-check-your-forms' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Report', 'formexposed-check-your-forms' ); ?></span></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $i => $r ) : ?>
					<?php
					$d     = $r['d'];
					$space = $d && ! empty( $d['workspace'] ) ? (string) $d['workspace'] : '';
					$time  = self::check_time( $d );
					?>
					<tr id="<?php echo esc_attr( 'fxm-site-' . $i ); ?>" data-fxm-level="<?php echo esc_attr( $r['key'] ); ?>"
						data-fxm-name="<?php echo esc_attr( $r['name'] ); ?>" data-fxm-host="<?php echo esc_attr( $r['host'] ); ?>"
						data-fxm-space="<?php echo esc_attr( $space ); ?>" data-fxm-label="<?php echo esc_attr( self::key_label( $r['key'] ) ); ?>"
						data-fxm-in-mainwp="<?php echo esc_attr( empty( $r['only_fe'] ) && $this->child_key ? '1' : '0' ); ?>"
						data-fxm-monitoring="<?php echo esc_attr( $d && ! empty( $d['monitoring'] ) ? $monitoring[ $d['monitoring'] ] : '' ); ?>"
						data-fxm-score="<?php echo esc_attr( $d && isset( $d['score'] ) && null !== $d['score'] ? (string) min( 100, (int) $d['score'] ) : '' ); ?>"
						data-fxm-time="<?php echo esc_attr( $time > 0 ? (string) $time : '' ); ?>"
						data-fxm-day="<?php echo esc_attr( $time > 0 ? wp_date( 'Y-m-d', $time ) : '' ); ?>"
						data-fxm-problems="<?php echo esc_attr( $d && isset( $d['problems'] ) && null !== $d['problems'] ? (string) (int) $d['problems'] : '' ); ?>"
						data-fxm-bots="<?php echo esc_attr( $d && isset( $d['bots_blocked_30d'] ) && null !== $d['bots_blocked_30d'] ? (string) (int) $d['bots_blocked_30d'] : '' ); ?>">
						<th scope="row" class="fxm-site" data-label="<?php esc_attr_e( 'Site', 'formexposed-check-your-forms' ); ?>">
							<?php if ( $r['id'] > 0 ) : ?>
								<strong><a class="fxm-site-name" href="<?php echo esc_url( admin_url( 'admin.php?page=managesites&dashboard=' . $r['id'] ) ); ?>"><?php echo esc_html( $r['name'] ); ?></a></strong>
							<?php else : ?>
								<strong class="fxm-site-name"><?php echo esc_html( $r['name'] ); ?></strong>
							<?php endif; ?>
							<span class="fxm-sub fxm-host"><?php echo esc_html( $r['host'] ); ?></span>
							<?php if ( null !== $main_space && '' !== $space && $space !== $main_space ) : ?>
								<span class="fxm-sub fxm-space">
								<?php
								/* translators: %s: name of a formexposed workspace */
								echo esc_html( sprintf( __( 'Workspace: %s', 'formexposed-check-your-forms' ), $space ) );
								?>
								</span>
							<?php endif; ?>
							<?php if ( ! empty( $r['only_fe'] ) && $this->child_key ) : ?>
								<span class="fxm-badge"><?php esc_html_e( 'not in MainWP', 'formexposed-check-your-forms' ); ?></span>
							<?php endif; ?>
							<?php if ( $d && false === $d['verified'] ) : ?>
								<span class="fxm-badge" title="<?php esc_attr_e( 'The ownership of this site is not verified on formexposed.com yet.', 'formexposed-check-your-forms' ); ?>"><?php esc_html_e( 'not verified', 'formexposed-check-your-forms' ); ?></span>
							<?php endif; ?>
						</th>
						<?php if ( ! $d ) : ?>
							<td colspan="5" data-label="<?php esc_attr_e( 'Rating', 'formexposed-check-your-forms' ); ?>"><span class="fxm-badge fxm-badge-missing"><span class="dashicons dashicons-plus-alt" aria-hidden="true"></span><?php esc_html_e( 'Not in formexposed yet', 'formexposed-check-your-forms' ); ?></span>
								<span class="fxm-sub">
								<?php
								echo wp_kses(
									sprintf(
										/* translators: 1: link "Agency → Import", 2: command for WP-CLI */
										__( 'Add it on formexposed.com under %1$s, or run %2$s on the site.', 'formexposed-check-your-forms' ),
										self::fe_link( '/agency?tab=import', __( 'Agency → Import', 'formexposed-check-your-forms' ) ),
										'<code>wp formexposed connect fxc_…</code>'
									),
									self::allowed_html()
								);
								?>
								</span></td>
						<?php else : ?>
							<?php $score = isset( $d['score'] ) && null !== $d['score'] ? min( 100, (int) $d['score'] ) : null; ?>
							<td data-label="<?php esc_attr_e( 'Rating', 'formexposed-check-your-forms' ); ?>">
								<span class="<?php echo esc_attr( 'fxm-badge fxm-tone-' . $r['key'] ); ?>"><span class="<?php echo esc_attr( 'dashicons ' . self::level_icon( $r['key'] ) ); ?>" aria-hidden="true"></span><?php echo esc_html( self::key_label( $r['key'] ) ); ?></span>
								<?php if ( null !== $score ) : ?>
									<span class="fxm-score">
										<span class="<?php echo esc_attr( 'fxm-meter fxm-tone-' . $r['key'] ); ?>" aria-hidden="true"><span style="<?php echo esc_attr( 'width:' . $score . '%' ); ?>"></span></span>
										<?php
										/* translators: %d: risk score from 0 to 100 */
										echo esc_html( sprintf( __( 'Risk %d/100', 'formexposed-check-your-forms' ), $score ) );
										?>
									</span>
								<?php endif; ?>
							</td>
							<td data-label="<?php esc_attr_e( 'Last check', 'formexposed-check-your-forms' ); ?>">
								<?php self::last_check_cell( isset( $d['last_check'] ) ? (string) $d['last_check'] : '' ); ?>
								<?php if ( ! empty( $d['monitoring'] ) ) : ?>
									<span class="<?php echo esc_attr( 'off' === $d['monitoring'] ? 'fxm-badge fxm-badge-stale' : 'fxm-sub' ); ?>"><?php echo esc_html( $monitoring[ $d['monitoring'] ] ); ?></span>
								<?php endif; ?>
							</td>
							<td class="fxm-num" data-label="<?php esc_attr_e( 'Problems', 'formexposed-check-your-forms' ); ?>">
								<?php if ( isset( $d['problems'] ) && null !== $d['problems'] ) : ?>
									<span class="<?php echo esc_attr( 'fxm-count ' . ( (int) $d['problems'] > 0 ? 'is-bad' : 'is-good' ) ); ?>"><?php echo esc_html( number_format_i18n( (int) $d['problems'] ) ); ?></span>
								<?php else : ?>
									<span class="fxm-muted">–</span>
								<?php endif; ?>
							</td>
							<td data-label="<?php esc_attr_e( 'Bots blocked (30 days)', 'formexposed-check-your-forms' ); ?>">
								<?php if ( isset( $d['bots_blocked_30d'] ) && null !== $d['bots_blocked_30d'] ) : ?>
									<span class="fxm-bots"><span class="fxm-bots-bar" aria-hidden="true"><span style="<?php echo esc_attr( 'width:' . ( $bots > 0 && (int) $d['bots_blocked_30d'] > 0 ? max( 2, round( 100 * (int) $d['bots_blocked_30d'] / $bots ) ) : 0 ) . '%' ); ?>"></span></span><?php echo esc_html( number_format_i18n( (int) $d['bots_blocked_30d'] ) ); ?></span>
								<?php else : ?>
									<span class="fxm-muted">–</span>
								<?php endif; ?>
							</td>
							<td class="fxm-report">
							<?php if ( ! empty( $d['report_url'] ) && 0 === strpos( (string) $d['report_url'], self::API . '/' ) ) : ?>
								<a class="button button-small" href="<?php echo esc_url( (string) $d['report_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Report', 'formexposed-check-your-forms' ); ?><span class="screen-reader-text"> <?php echo esc_html( $r['host'] ); ?> <?php esc_html_e( '(opens in a new tab)', 'formexposed-check-your-forms' ); ?></span><span class="dashicons dashicons-external" aria-hidden="true"></span></a>
							<?php endif; ?>
							</td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
				<?php if ( ! $rows ) : ?>
					<tr class="fxm-empty"><td colspan="6"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
					<?php
					echo wp_kses(
						sprintf(
							/* translators: %s: link "Agency → Import" */
							__( 'No sites yet. Sites appear here once they are added on formexposed.com (%s) or to MainWP.', 'formexposed-check-your-forms' ),
							self::fe_link( '/agency?tab=import', __( 'Agency → Import', 'formexposed-check-your-forms' ) )
						),
						self::allowed_html()
					);
					?>
					</td></tr>
				<?php endif; ?>
				</tbody>
			</table>
			</div>
			<?php elseif ( $has_key ) : ?>
				<div class="notice notice-error inline fxm-error" role="alert"><p><span class="dashicons dashicons-dismiss" aria-hidden="true"></span> <?php echo esc_html( $error->get_error_message() ); ?>
				<?php if ( self::is_key_error( $error ) ) : ?>
					<a href="#fxm-key" data-fxm-focus-key><?php esc_html_e( 'Go to the API key', 'formexposed-check-your-forms' ); ?></a>
				<?php endif; ?>
				</p></div>
			<?php else : ?>
				<?php self::onboarding(); ?>
			<?php endif; ?>

			<div class="fxm-card fxm-key" id="fxm-key-card">
			<h2><?php esc_html_e( 'API key', 'formexposed-check-your-forms' ); ?>
				<?php if ( $has_key ) : ?>
					<?php
					if ( self::is_key_error( $error ) ) {
						$badge = array( 'fxm-tone-exposed', __( 'Saved, not accepted', 'formexposed-check-your-forms' ) );
					} elseif ( is_wp_error( $data ) ) {
						$badge = array( 'fxm-tone-partially_protected', __( 'Saved, not checked yet', 'formexposed-check-your-forms' ) );
					} else {
						$badge = array( 'fxm-tone-protected', __( 'Saved and connected', 'formexposed-check-your-forms' ) );
					}
					?>
					<span class="<?php echo esc_attr( 'fxm-badge ' . $badge[0] ); ?>"><?php echo esc_html( $badge[1] ); ?></span>
				<?php endif; ?>
			</h2>
			<?php if ( $has_key ) : ?>
				<p class="fxm-key-saved">
				<?php
				$tail = substr( (string) get_option( self::OPT_KEY ), -4 );
				if ( $saved > 0 ) {
					/* translators: 1: last four characters of the key, 2: date */
					echo esc_html( sprintf( __( 'Saved key: fxk_…%1$s, saved on %2$s.', 'formexposed-check-your-forms' ), $tail, wp_date( get_option( 'date_format' ), $saved ) ) );
				} else {
					/* translators: %s: last four characters of the key */
					echo esc_html( sprintf( __( 'Saved key: fxk_…%s.', 'formexposed-check-your-forms' ), $tail ) );
				}
				?>
				</p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-fxm-key-form>
				<input type="hidden" name="action" value="formexposed_mainwp_key">
				<?php wp_nonce_field( 'formexposed_mainwp_key' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="fxm-key"><?php esc_html_e( 'formexposed API key', 'formexposed-check-your-forms' ); ?></label></th>
						<td>
							<span class="fxm-key-field">
								<input id="fxm-key" type="password" name="fxk" class="regular-text code" maxlength="64" autocomplete="off" autocapitalize="off" spellcheck="false" aria-describedby="fxm-key-help fxm-key-format" placeholder="<?php echo esc_attr( $has_key ? __( 'Saved – a new key replaces it', 'formexposed-check-your-forms' ) : 'fxk_...' ); ?>">
							</span>
							<p class="fxm-key-format" id="fxm-key-format" aria-live="polite"></p>
							<p class="description" id="fxm-key-help">
								<?php
								echo wp_kses(
									sprintf(
										/* translators: 1: link "Agency → API", 2: host name of the formexposed API, formexposed.com */
										esc_html__( 'Create a key on formexposed.com under %1$s (Business plan). The key is checked before it is saved; it is sent only to %2$s.', 'formexposed-check-your-forms' ),
										self::fe_link( '/agency?tab=api', __( 'Agency → API', 'formexposed-check-your-forms' ) ),
										esc_html( self::api_host() )
									),
									self::allowed_html()
								);
								?>
							</p>
						</td>
					</tr>
				</table>
				<p class="fxm-key-actions">
					<button type="submit" class="button button-primary" data-fxm-save><?php echo esc_html( $has_key ? __( 'Check and replace the key', 'formexposed-check-your-forms' ) : __( 'Check and save the key', 'formexposed-check-your-forms' ) ); ?></button>
					<?php if ( $has_key ) : ?>
						<button type="submit" class="button fxm-remove" name="remove" value="1" data-fxm-remove><span class="dashicons dashicons-trash" aria-hidden="true"></span> <?php esc_html_e( 'Remove the key', 'formexposed-check-your-forms' ); ?></button>
					<?php endif; ?>
				</p>
			</form>
			</div>
		</div>
		<?php
		if ( $this->child_key ) {
			do_action( 'mainwp_pagefooter_extensions', FORMEXPOSED_MAINWP_FILE );
		}
	}

	/* ----- MainWP: widgets and the Manage Sites column. They read only the stored list. ----- */

	/** Domain of the stored list with the latest check per host name, built once per request. */
	private function stored_by_host() {
		if ( null === $this->by_host ) {
			$this->by_host = array();
			$stored        = self::stored();
			foreach ( self::group_by_host( $stored ? $stored['list'] : array() ) as $h => $list ) {
				$this->by_host[ $h ] = $list[0];
			}
		}
		return $this->by_host;
	}

	/**
	 * Widgets: the portfolio on the MainWP Operations page, the rating of one site on the page of a child site.
	 *
	 * @param array $boxes   Widgets of the page.
	 * @param int   $site_id Child site of the page (0 on the Operations page).
	 */
	public function widgets( $boxes, $site_id = 0 ) {
		if ( ! is_array( $boxes ) || ! $this->child_key || ! current_user_can( 'manage_options' ) ) {
			return $boxes;
		}
		if ( empty( $site_id ) ) {
			$boxes[] = array(
				'id'       => 'formexposed-portfolio',
				'callback' => array( $this, 'widget_portfolio' ),
			);
		} else {
			$this->widget_site_id = absint( $site_id );
			$boxes[]              = array(
				'id'       => 'formexposed-site',
				'callback' => array( $this, 'widget_site' ),
			);
		}
		return $boxes;
	}

	/** The widgets can be switched off in the MainWP page settings. */
	public function widget_options( $options ) {
		if ( ! is_array( $options ) ) {
			return $options;
		}
		$options['advanced-formexposed-portfolio'] = __( 'formexposed portfolio', 'formexposed-check-your-forms' );
		$options['advanced-formexposed-site']      = __( 'formexposed rating (Individual Site Operations page)', 'formexposed-check-your-forms' );
		return $options;
	}

	/** Header of a MainWP widget. */
	private static function widget_header( $title, $sub ) {
		echo '<div class="ui grid mainwp-widget-header"><div class="sixteen wide column"><h2 class="ui header handle-drag">' . esc_html( $title ) . '<div class="sub header">' . esc_html( $sub ) . '</div></h2></div></div>';
	}

	/** Footer of a MainWP widget with a button to the page of the extension and the age of the list. */
	private function widget_footer( $time ) {
		echo '<div class="ui two columns grid mainwp-widget-footer"><div class="left aligned column"><a class="ui mini basic button" href="' . esc_url( $this->page_url() ) . '">' . esc_html__( 'Open the portfolio', 'formexposed-check-your-forms' ) . '</a></div><div class="right aligned column">';
		if ( $time > 0 ) {
			self::updated( $time );
		}
		echo '</div></div>';
	}

	/** A coloured MainWP label for a row key, echoed. */
	private static function widget_label( $key ) {
		$colour = self::key_colour( $key );
		echo '<span class="ui mini basic label" style="' . esc_attr( 'color:' . $colour . ' !important;border-color:' . $colour . ' !important' ) . '">' . esc_html( self::key_label( $key ) ) . '</span>';
	}

	/** Text of a widget without a list: no key yet, or the list was not loaded yet. */
	private function widget_empty() {
		echo '<p>' . esc_html( '' === (string) get_option( self::OPT_KEY ) ? __( 'No API key yet. Enter it on the formexposed page to see the ratings here.', 'formexposed-check-your-forms' ) : __( 'No list yet. Open the formexposed page once to load it.', 'formexposed-check-your-forms' ) ) . '</p>';
	}

	/** Widget on the Operations page: number of child sites per rating, each a link to the filtered table. */
	public function widget_portfolio() {
		self::widget_header( __( 'formexposed portfolio', 'formexposed-check-your-forms' ), __( 'Contact form protection of the child sites', 'formexposed-check-your-forms' ) );
		$stored = self::stored();
		echo '<div class="mainwp-scrolly-overflow">';
		if ( ! $stored ) {
			$this->widget_empty();
		} else {
			$count = array();
			foreach ( $this->rows( $stored['list'], $this->sites() ) as $r ) {
				$count[ $r['key'] ] = isset( $count[ $r['key'] ] ) ? $count[ $r['key'] ] + 1 : 1;
			}
			echo '<table class="ui very basic compact unstackable table"><tbody>';
			foreach ( array( 'exposed', 'partially_protected', 'protected', 'no_form', 'none', 'missing' ) as $key ) {
				if ( empty( $count[ $key ] ) ) {
					continue;
				}
				echo '<tr><td>';
				self::widget_label( $key );
				echo '</td><td class="right aligned"><a href="' . esc_url( $this->page_url() . '#fxm-filter-' . $key ) . '">' . esc_html( number_format_i18n( (int) $count[ $key ] ) ) . '</a></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
		$this->widget_footer( $stored ? $stored['time'] : 0 );
	}

	/** Widget on the page of a child site: the formexposed rating of that site. */
	public function widget_site() {
		self::widget_header( 'formexposed', __( 'Contact form protection of this site', 'formexposed-check-your-forms' ) );
		$stored = self::stored();
		$site   = null;
		foreach ( $this->sites() as $s ) {
			if ( $s['id'] === $this->widget_site_id ) {
				$site = $s;
			}
		}
		$hosts = $this->stored_by_host();
		$host  = $site ? self::host_key( self::host_of( $site['url'] ) ) : '';
		$d     = '' !== $host && isset( $hosts[ $host ] ) ? $hosts[ $host ] : null;
		echo '<div class="mainwp-scrolly-overflow">';
		if ( ! $stored ) {
			$this->widget_empty();
		} elseif ( ! $d ) {
			echo '<p>';
			self::widget_label( 'missing' );
			echo '</p><p>' . esc_html__( 'Add the site on formexposed.com under Agency → Import to see its rating here.', 'formexposed-check-your-forms' ) . '</p>';
		} else {
			echo '<p>';
			self::widget_label( self::classify( $d ) );
			if ( isset( $d['score'] ) && null !== $d['score'] ) {
				/* translators: %d: risk score from 0 to 100 */
				echo ' ' . esc_html( sprintf( __( 'Risk %d/100', 'formexposed-check-your-forms' ), min( 100, (int) $d['score'] ) ) );
			}
			echo '</p><table class="ui very basic compact unstackable table"><tbody>';
			$time = self::check_time( $d );
			echo '<tr><td>' . esc_html__( 'Last check', 'formexposed-check-your-forms' ) . '</td><td class="right aligned">';
			if ( $time > 0 ) {
				echo wp_kses( self::ago( $time ), self::allowed_html() );
			} else {
				echo '–';
			}
			echo '</td></tr>';
			echo '<tr><td>' . esc_html__( 'Problems', 'formexposed-check-your-forms' ) . '</td><td class="right aligned">' . esc_html( isset( $d['problems'] ) && null !== $d['problems'] ? number_format_i18n( (int) $d['problems'] ) : '–' ) . '</td></tr>';
			echo '<tr><td>' . esc_html__( 'Bots blocked (30 days)', 'formexposed-check-your-forms' ) . '</td><td class="right aligned">' . esc_html( isset( $d['bots_blocked_30d'] ) && null !== $d['bots_blocked_30d'] ? number_format_i18n( (int) $d['bots_blocked_30d'] ) : '–' ) . '</td></tr>';
			if ( ! empty( $d['monitoring'] ) ) {
				echo '<tr><td colspan="2">' . esc_html( self::monitoring_labels()[ $d['monitoring'] ] ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( ! empty( $d['report_url'] ) && 0 === strpos( (string) $d['report_url'], self::API . '/' ) ) {
				echo '<p><a class="ui mini basic button" href="' . esc_url( (string) $d['report_url'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Report', 'formexposed-check-your-forms' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'formexposed-check-your-forms' ) . '</span></a></p>';
			}
		}
		echo '</div>';
		$this->widget_footer( $stored ? $stored['time'] : 0 );
	}

	/** Column "formexposed" in MainWP → Sites (can be hidden in the column settings of MainWP). */
	public function site_column( $columns ) {
		if ( is_array( $columns ) && $this->child_key && current_user_can( 'manage_options' ) && self::stored() ) {
			$columns['formexposed'] = 'formexposed';
		}
		return $columns;
	}

	/**
	 * Cell of the column "formexposed" for one child site. MainWP prints the returned HTML; every part of it is
	 * escaped here.
	 *
	 * @param array  $item        Row of the Manage Sites table.
	 * @param string $column_name Column that is rendered.
	 */
	public function site_column_item( $item, $column_name = '' ) {
		if ( ! is_array( $item ) || ( '' !== $column_name && 'formexposed' !== $column_name ) || isset( $item['formexposed'] ) || ! isset( $item['url'] ) ) {
			return $item;
		}
		$hosts = $this->stored_by_host();
		if ( ! $hosts && ! self::stored() ) {
			return $item;
		}
		$host   = self::host_key( self::host_of( (string) $item['url'] ) );
		$d      = isset( $hosts[ $host ] ) ? $hosts[ $host ] : null;
		$key    = self::classify( $d );
		$colour = self::key_colour( $key );
		$html   = '<span class="ui mini basic label" style="' . esc_attr( 'color:' . $colour . ' !important;border-color:' . $colour . ' !important' ) . '">' . esc_html( self::key_label( $key ) ) . '</span>';
		if ( $d && isset( $d['score'] ) && null !== $d['score'] ) {
			/* translators: %d: risk score from 0 to 100 */
			$html .= ' <small>' . esc_html( sprintf( __( 'Risk %d/100', 'formexposed-check-your-forms' ), min( 100, (int) $d['score'] ) ) ) . '</small>';
		}
		$item['formexposed'] = $html;
		return $item;
	}
}

register_deactivation_hook( __FILE__, array( 'Formexposed_MainWP', 'deactivate' ) );

new Formexposed_MainWP();
