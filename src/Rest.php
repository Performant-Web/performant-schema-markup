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
					'status'    => array( 'type' => 'string' ),
					'post_type' => array( 'type' => 'string' ),
					'page'      => array(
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
		$page   = max( 1, (int) $request->get_param( 'page' ) );
		$result = Pages::list(
			array(
				'status'    => $status,
				'post_type' => $type,
				'page'      => $page,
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
}
