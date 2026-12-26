<?php
/**
 * The REST routes for checks, progress and the page list (SPEC §9).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Check\Runner;
use Performant\SchemaMarkup\Jobs\CheckJob;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Routes under performant-schema/v1. Every one needs the capability; the tabs are rendered by the server.
 */
final class Rest {

	public const NAMESPACE = 'performant-schema/v1';

	/**
	 * Hook the routes. Costs nothing off the REST API.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register the check routes.
	 */
	public static function routes(): void {
		$can = array( self::class, 'can' );
		register_rest_route(
			self::NAMESPACE,
			'/check',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'start' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/check/page',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'check_page' ),
				'permission_callback' => $can,
				'args'                => array(
					'url' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'esc_url_raw',
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/check/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'cancel' ),
				'permission_callback' => $can,
			)
		);
		foreach ( array(
			'/enable'       => 'enable',
			'/disable'      => 'disable',
			'/settings'     => 'settings',
			'/organization' => 'organization',
		) as $path => $method ) {
			register_rest_route(
				self::NAMESPACE,
				$path,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, $method ),
					'permission_callback' => $can,
				)
			);
		}
		register_rest_route(
			self::NAMESPACE,
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'status' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/pages',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'pages' ),
				'permission_callback' => $can,
				'args'                => array(
					'status'      => array( 'type' => 'string' ),
					'post_type'   => array( 'type' => 'string' ),
					'object_type' => array( 'type' => 'string' ),
					'page'        => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
				),
			)
		);
	}

	/**
	 * Whether the current user may use the routes. WordPress turns false into 401 or 403.
	 */
	public static function can(): bool {
		/**
		 * The capability the plugin's screens and routes need.
		 *
		 * @param string $capability Default manage_options.
		 */
		return current_user_can( (string) apply_filters( 'perfschema_capability', 'manage_options' ) );
	}

	/**
	 * POST /check.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function start() {
		$started = CheckJob::start();
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		return new WP_REST_Response( CheckJob::progress(), 202 );
	}

	/**
	 * POST /check/page.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function check_page( WP_REST_Request $request ) {
		$row = Runner::single( (string) $request['url'] );
		return is_wp_error( $row ) ? $row : new WP_REST_Response( $row, 200 );
	}

	/**
	 * POST /check/cancel.
	 */
	public static function cancel(): WP_REST_Response {
		CheckJob::cancel();
		return new WP_REST_Response( array( 'running' => false ), 200 );
	}

	/**
	 * GET /status: runs the overdue batch first (F3), then the header and the progress line (F7).
	 */
	public static function status(): WP_REST_Response {
		CheckJob::nudge();
		$progress = CheckJob::progress();
		$state    = get_option( 'perfschema_state', array() );
		$state    = is_array( $state ) ? $state : array();
		return new WP_REST_Response(
			array(
				'progress'      => $progress,
				'progress_line' => Status::progress_line( $progress ),
				'header'        => Status::header(),
				'counts'        => Pages::counts(),
				'last_run'      => isset( $state['last_run'] ) ? (int) $state['last_run'] : null,
				'total'         => (int) ( $state['total'] ?? 0 ),
				'checked'       => (int) ( $state['checked'] ?? 0 ),
			),
			200
		);
	}

	/**
	 * GET /pages.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function pages( WP_REST_Request $request ) {
		$status = (string) $request->get_param( 'status' );
		$type   = (string) $request->get_param( 'post_type' );
		if ( '' !== $status && ! in_array( $status, Pages::STATUSES, true ) ) {
			return new WP_Error( 'perfschema_bad_status', __( 'That is not a page status.', 'performant-schema-markup' ), array( 'status' => 400 ) );
		}
		if ( '' !== $type && ! post_type_exists( $type ) ) {
			return new WP_Error( 'perfschema_bad_post_type', __( 'That is not a post type of this site.', 'performant-schema-markup' ), array( 'status' => 400 ) );
		}
		$kind = (string) $request->get_param( 'object_type' );
		if ( '' !== $kind && ! in_array( $kind, array( 'home', 'post', 'term' ), true ) ) {
			return new WP_Error( 'perfschema_bad_object_type', __( 'That is not a page kind.', 'performant-schema-markup' ), array( 'status' => 400 ) );
		}
		$page   = max( 1, (int) $request->get_param( 'page' ) );
		$result = Pages::list(
			array(
				'status'      => $status,
				'post_type'   => $type,
				'object_type' => $kind,
				'page'        => $page,
			)
		);
		return new WP_REST_Response(
			array(
				'rows'  => $result['rows'],
				'total' => $result['count'],
				'pages' => (int) ceil( $result['count'] / Pages::PER_PAGE ),
			),
			200
		);
	}

	/**
	 * POST /enable: Switch on.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function enable() {
		$done = Plan::switch_on();
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		Pages::mark_site_stale( 'settings' );
		return self::answer();
	}

	/**
	 * POST /disable: Switch everything off.
	 */
	public static function disable(): WP_REST_Response {
		Plan::switch_off();
		Pages::mark_site_stale( 'settings' );
		return self::answer();
	}

	/**
	 * POST /settings: validate everything, then write.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings( WP_REST_Request $request ) {
		$params = $request->get_params();
		$error  = self::settings_error( $params );
		if ( null !== $error ) {
			return $error;
		}
		$changed = false;
		foreach ( (array) ( $params['kinds'] ?? array() ) as $kind => $on ) {
			Settings::set_kind( (string) $kind, self::truthy( $on ) );
			$changed = true;
		}
		foreach ( (array) ( $params['article_types'] ?? array() ) as $type => $value ) {
			Settings::set_article_type( (string) $type, '' === $value ? null : (string) $value );
			$changed = true;
		}
		if ( isset( $params['leave_it_out'] ) ) {
			Plan::leave_out( (string) $params['leave_it_out']['kind'], (string) $params['leave_it_out']['property'] );
			$changed = true;
		}
		if ( isset( $params['add_it_again'] ) ) {
			Plan::add_again( (string) $params['add_it_again']['kind'], (string) $params['add_it_again']['property'] );
			$changed = true;
		}
		if ( isset( $params['stop_adding_ours'] ) ) {
			Settings::set_kind( (string) $params['stop_adding_ours'], false );
			$changed = true;
		}
		if ( isset( $params['check_archives'] ) ) {
			Settings::set_check_archives( self::truthy( $params['check_archives'] ) );
			$changed = true;
		}
		self::write_state_flags( $params );
		if ( $changed ) {
			Pages::mark_site_stale( 'settings' );
		}
		return self::answer();
	}

	/**
	 * Store the settings that change nothing a check would see.
	 *
	 * @param array<string, mixed> $params The request's parameters.
	 */
	private static function write_state_flags( array $params ): void {
		$state = get_option( 'perfschema_state', array() );
		$state = is_array( $state ) ? $state : array();
		if ( isset( $params['keep_off'] ) && self::truthy( $params['keep_off'] ) ) {
			$state['keep_off'] = 1;
		}
		if ( isset( $params['ok'] ) && self::truthy( $params['ok'] ) ) {
			$state['switched_off'] = array();
		}
		update_option( 'perfschema_state', $state, false );
		if ( isset( $params['keep_data'] ) ) {
			update_option( 'perfschema_keep_data', self::truthy( $params['keep_data'] ) ? 1 : 0, false );
		}
	}

	/**
	 * The first 400 or 409 the /settings parameters earn, or null.
	 *
	 * @param array<string, mixed> $params The request's parameters.
	 */
	private static function settings_error( array $params ): ?WP_Error {
		$current = Settings::get();
		if ( isset( $params['kinds'] ) ) {
			if ( ! is_array( $params['kinds'] ) ) {
				return self::invalid( 'kinds' );
			}
			foreach ( $params['kinds'] as $kind => $on ) {
				if ( ! in_array( (string) $kind, Settings::KINDS, true ) ) {
					return self::invalid( 'kinds' );
				}
				if ( self::truthy( $on ) && empty( $current['kinds'][ $kind ] ) ) {
					$allowed = Plan::can_turn_on( (string) $kind );
					if ( is_wp_error( $allowed ) ) {
						return $allowed;
					}
				}
			}
		}
		if ( isset( $params['article_types'] ) ) {
			if ( ! is_array( $params['article_types'] ) ) {
				return self::invalid( 'article_types' );
			}
			foreach ( $params['article_types'] as $type => $value ) {
				$problem = is_string( $value ) ? Settings::article_type_problem( (string) $type, '' === $value ? null : $value ) : self::invalid( 'article_types' );
				if ( null !== $problem ) {
					return $problem;
				}
			}
		}
		foreach ( array( 'leave_it_out', 'add_it_again' ) as $field ) {
			if ( isset( $params[ $field ] ) ) {
				$pair  = $params[ $field ];
				$error = is_array( $pair ) && isset( $pair['kind'], $pair['property'] ) ? Plan::invalid( (string) $pair['kind'], (string) $pair['property'] ) : self::invalid( $field );
				if ( null !== $error ) {
					return $error;
				}
			}
		}
		if ( isset( $params['stop_adding_ours'] ) && ! in_array( $params['stop_adding_ours'], Settings::KINDS, true ) ) {
			return self::invalid( 'stop_adding_ours' );
		}
		if ( isset( $params['check_archives'] ) && ! in_array( $params['check_archives'], array( true, false, 1, 0, '1', '0', 'true', 'false' ), true ) ) {
			return self::invalid( 'check_archives' );
		}
		return null;
	}

	/**
	 * POST /organization: save the details, then recheck the home page.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function organization( WP_REST_Request $request ) {
		$saved = Settings::save_organization( $request->get_params() );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		Pages::mark_site_stale( 'settings' );
		$row = Runner::single( home_url( '/' ) );
		if ( is_wp_error( $row ) ) {
			$message = 'perfschema_busy' === $row->get_error_code()
				? __( 'Saved. The home page was not rechecked because a check is running; the new details are added after the next check.', 'performant-schema-markup' )
				: __( 'Saved. The home page could not be rechecked; the new details are added after the next check.', 'performant-schema-markup' );
		} else {
			$message = __( 'Saved.', 'performant-schema-markup' );
		}
		return new WP_REST_Response(
			array(
				'organization' => Settings::organization(),
				'left_out'     => Settings::left_out( 'organization' ),
				'rechecked'    => ! is_wp_error( $row ),
				'message'      => $message,
			),
			200
		);
	}

	/**
	 * A request value as a bool ("false" and "0" are false).
	 *
	 * @param mixed $value The value.
	 */
	private static function truthy( $value ): bool {
		return rest_sanitize_boolean( is_scalar( $value ) ? (string) $value : '' );
	}

	/**
	 * The answer of the settings routes.
	 */
	private static function answer(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'settings' => Settings::get(),
				'plan'     => Plan::stored(),
				'header'   => Status::header(),
			),
			200
		);
	}

	/**
	 * A 400 naming the field.
	 *
	 * @param string $field Field name.
	 */
	private static function invalid( string $field ): WP_Error {
		return new WP_Error(
			'perfschema_invalid_field',
			__( 'That value is not valid.', 'performant-schema-markup' ),
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}
}
