<?php
/**
 * Tools → Schema Markup: the header, the Pages tab and the Settings tab (SPEC §8 F7, F3, F4, F6; §9 Admin\Screen).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Admin;

use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Jobs\CheckJob;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Pages;
use Performant\SchemaMarkup\Plan;
use Performant\SchemaMarkup\Settings;
use Performant\SchemaMarkup\Status;

/**
 * One screen, rendered by the server. A visit makes no HTTP request; the script only calls our routes.
 */
final class Screen {

	public const SLUG  = 'performant-schema-markup';
	public const HOOK  = 'tools_page_performant-schema-markup';
	public const RICH  = 'https://search.google.com/test/rich-results';
	private const JS   = 'perfschema-screen';
	private const ORG  = 'perfschema-organization';
	private const VIEW = __DIR__ . '/views/';

	/**
	 * Hook the menu and the script; nothing runs on other requests.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * The capability the screen needs.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'perfschema_capability', 'manage_options' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName -- Our own prefix.
	}

	/**
	 * Add the one submenu under Tools.
	 */
	public static function menu(): void {
		add_management_page(
			__( 'Schema Markup', 'performant-schema-markup' ),
			__( 'Schema Markup', 'performant-schema-markup' ),
			self::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Our script, on our screen only.
	 *
	 * @param string $hook_suffix The screen's hook suffix.
	 */
	public static function enqueue( $hook_suffix ): void {
		if ( self::HOOK !== $hook_suffix ) {
			return;
		}
		wp_enqueue_script( self::JS, plugins_url( 'assets/js/screen.js', PERFSCHEMA_FILE ), array( 'wp-api-fetch', 'wp-i18n' ), PERFSCHEMA_VERSION, true );
		wp_set_script_translations( self::JS, 'performant-schema-markup' );
		// The organisation form's script: a separate file so screen.js stays under the size limit (AGENTS.md).
		wp_enqueue_script( self::ORG, plugins_url( 'assets/js/organization.js', PERFSCHEMA_FILE ), array( 'wp-api-fetch', 'wp-i18n' ), PERFSCHEMA_VERSION, true );
		wp_set_script_translations( self::ORG, 'performant-schema-markup' );
		wp_enqueue_media();
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-schema-markup' ), 403 );
		}
		self::prepare();
		$perfschema_view = self::view();
		include self::VIEW . 'screen.php';
	}

	/**
	 * Tried on each visit: the table when it is missing, and the rules' date (F7, #29).
	 */
	private static function prepare(): void {
		$state = get_option( 'perfschema_state', array() );
		if ( ! empty( $state['table_error'] ) || false === get_option( 'perfschema_db_version' ) ) {
			Lifecycle::ensure();
		}
		Pages::check_rules_date();
	}

	/**
	 * Everything the templates print, read once.
	 *
	 * @return array<string,mixed>
	 */
	private static function view(): array {
		$filter = self::filters();
		$counts = Pages::counts( $filter['object_type'] );
		$state  = get_option( 'perfschema_state', array() );
		$list   = Pages::list( $filter );
		$ids    = array_filter( array_map( 'intval', array_column( array_filter( $list['rows'], static fn( $r ) => 'term' !== $r['object_type'] ), 'object_id' ) ) );
		if ( $ids ) {
			_prime_post_caches( $ids, false, false );
		}
		return array(
			'header'      => Status::header(),
			'progress'    => CheckJob::progress(),
			'counts'      => $counts,
			'filter'      => $filter,
			'list'        => $list,
			'ran'         => is_array( $state ) && ( ! empty( $state['last_run'] ) || array_sum( $counts ) > 0 ),
			'types'       => self::post_types(),
			'archives'    => Pages::has_term_rows() || 1 === (int) Settings::get()['check_archives'],
			'diagnostics' => Status::diagnostics(),
			'tab'         => self::tab(),
			'settings'    => Settings::get(),
			'plan'        => is_array( $state ) && is_array( $state['plan'] ?? null ) ? $state['plan'] : array(),
		);
	}

	/**
	 * The tab from the address: "settings", or "pages" for anything else.
	 */
	public static function tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		return isset( $_GET['tab'] ) && 'settings' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ? 'settings' : 'pages';
	}

	/**
	 * Whether a kind's switch can be turned on: not while its plan is leave, na or failed (F4).
	 *
	 * @param array<string,mixed> $plan The stored plan.
	 * @param string              $kind Kind slug.
	 */
	public static function can_switch( array $plan, string $kind ): bool {
		return ! in_array( (string) ( $plan[ $kind ]['plan'] ?? 'na' ), array( 'leave', 'na', 'failed' ), true );
	}

	/**
	 * The country list, ISO 3166-1 alpha-2 code => name.
	 *
	 * @return array<string,string>
	 */
	public static function countries(): array {
		return (array) include dirname( __DIR__ ) . '/data/countries.php';
	}

	/**
	 * The filters from the address; an unknown status or post type is ignored.
	 *
	 * @return array{status: string, post_type: string, object_type: string, page: int}
	 */
	public static function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$type   = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
		$page   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		return array(
			'status'      => in_array( $status, Pages::STATUSES, true ) ? $status : '',
			'post_type'   => isset( self::post_types()[ $type ] ) ? $type : '',
			'object_type' => 'term' === $type && ! isset( self::post_types()[ $type ] ) ? 'term' : '', // "Archives" in the post-type select (F12).
			'page'        => $page,
		);
	}

	/**
	 * Viewable post types but attachments: name => label.
	 *
	 * @return array<string,string>
	 */
	public static function post_types(): array {
		$types = array();
		foreach ( get_post_types( array(), 'objects' ) as $name => $object ) {
			if ( 'attachment' !== $name && is_post_type_viewable( $object ) ) {
				$types[ $name ] = (string) $object->labels->name;
			}
		}
		return $types;
	}

	/**
	 * F2's name for a status.
	 *
	 * @param string $status Status slug.
	 */
	public static function status_name( string $status ): string {
		$names = array(
			'failed'  => __( 'Could not check', 'performant-schema-markup' ),
			'error'   => __( 'Has errors', 'performant-schema-markup' ),
			'warning' => __( 'Has warnings', 'performant-schema-markup' ),
			'unknown' => __( 'Not checked', 'performant-schema-markup' ),
			'none'    => __( 'No structured data', 'performant-schema-markup' ),
			'ok'      => __( 'No problems found', 'performant-schema-markup' ),
		);
		return $names[ $status ] ?? $status;
	}

	/**
	 * A row's title: the post's or term's name, or "Home page".
	 *
	 * @param array<string,mixed> $row A Pages row.
	 */
	public static function title( array $row ): string {
		if ( 'home' === $row['object_type'] ) {
			return __( 'Home page', 'performant-schema-markup' );
		}
		if ( 'term' === $row['object_type'] ) {
			$term = get_term( (int) $row['object_id'] );
			return $term instanceof \WP_Term ? wp_strip_all_tags( $term->name ) : (string) $row['url'];
		}
		return wp_strip_all_tags( get_the_title( (int) $row['object_id'] ) );
	}

	/**
	 * The kinds found with their sources, such as "Article (Yoast SEO)".
	 *
	 * @param array<string,mixed> $row A Pages row.
	 * @return string[]
	 */
	public static function kinds( array $row ): array {
		$out = array();
		foreach ( (array) ( $row['detail']['items'] ?? array() ) as $item ) {
			$kind   = (string) ( $item['kind'] ?? '' );
			$name   = Rules::KINDS[ $kind ]['name'] ?? implode( ', ', array_map( 'strval', (array) ( $item['types'] ?? array() ) ) );
			$source = Rules::SOURCES[ (string) ( $item['source'] ?? '' ) ] ?? Rules::SOURCES['other'];
			$out[]  = sprintf( '%1$s (%2$s)', $name, $source );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Why a page could not be checked (#30), or '' for a row that was read.
	 *
	 * @param array<string,mixed> $row A Pages row.
	 */
	public static function failure( array $row ): string {
		$failed = $row['detail']['failed'] ?? null;
		if ( ! is_array( $failed ) ) {
			return '';
		}
		$code = (int) ( $failed['code'] ?? 0 );
		if ( in_array( $code, array( 301, 302, 307, 308 ), true ) ) {
			/* translators: %s: the address the page redirects to. */
			return sprintf( __( 'Redirects to %s', 'performant-schema-markup' ), (string) ( $failed['location'] ?? '' ) );
		}
		if ( $code > 0 ) {
			/* translators: %d: the HTTP status code. */
			return sprintf( __( 'HTTP %d', 'performant-schema-markup' ), $code );
		}
		$sentences = array(
			'timeout' => __( 'The page took longer than 10 seconds to answer.', 'performant-schema-markup' ),
			'dns'     => __( "The server couldn't find the site's own address.", 'performant-schema-markup' ),
			'tls'     => __( "The secure connection to the site's own address failed.", 'performant-schema-markup' ),
			'refused' => __( 'The server refused the connection to its own address.', 'performant-schema-markup' ),
		);
		return $sentences[ (string) ( $failed['error'] ?? '' ) ] ?? __( 'The request to the page failed.', 'performant-schema-markup' );
	}

	/**
	 * A stored note's sentence.
	 *
	 * @param string $note Note slug.
	 */
	public static function note( string $note ): string {
		$notes = array(
			'other_format' => __( 'This page also has Microdata or RDFa. Only JSON-LD is read.', 'performant-schema-markup' ),
			'partial'      => __( 'Only the first 2 MB or the first 50 items of this page were read.', 'performant-schema-markup' ),
			'detail_cut'   => __( 'Some details of this page were too long to keep.', 'performant-schema-markup' ),
		);
		return $notes[ $note ] ?? '';
	}

	/**
	 * The screen's address with filters.
	 *
	 * @param array{0?: string, 1?: string} $filter The status and the post type; empty ones are left out.
	 */
	public static function url( array $filter = array() ): string {
		$args = array(
			'page'      => self::SLUG,
			'status'    => $filter[0] ?? '',
			'post_type' => $filter[1] ?? '',
		);
		return add_query_arg( array_filter( $args ), admin_url( 'tools.php' ) );
	}

	/**
	 * The header line's WordPress notice class (CORE C3).
	 *
	 * @param string $colour red, amber, green or grey.
	 */
	public static function notice_class( string $colour ): string {
		$classes = array(
			'red'   => 'notice-error',
			'amber' => 'notice-warning',
			'green' => 'notice-success',
		);
		return 'notice inline ' . ( $classes[ $colour ] ?? 'notice-info' );
	}
}
