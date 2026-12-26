<?php
/**
 * Our options and the organisation form's rules (SPEC §9; F4, F5, F6).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

use Performant\SchemaMarkup\Check\Rules;

/**
 * Stores `perfschema_settings` (autoloaded; compact keys and one-letter article type codes for the §10 budget) and
 * `perfschema_organization` (autoload off). It stores; `Plan` and `Rest` decide when a change is allowed.
 */
final class Settings {

	public const OPTION     = 'perfschema_settings';
	public const ORG_OPTION = 'perfschema_organization';

	public const KINDS         = array( 'article', 'organization', 'product', 'social', 'breadcrumb' );
	public const ARTICLE_TYPES = array( 'Article', 'BlogPosting', 'NewsArticle' );
	public const MARKS         = array( 'found', 'hand', 'held' );
	public const MAX_TYPES     = 20;
	public const MIN_LOGO      = 112;

	/**
	 * Stored codes of the article types; a '1' after the code is the pending mark (F4).
	 */
	private const CODES   = array(
		'Article'     => 'A',
		'BlogPosting' => 'B',
		'NewsArticle' => 'N',
	);
	private const PENDING = '1';

	/**
	 * Post types never offered an article type (F5).
	 */
	private const REFUSED_TYPES = array( 'product', 'attachment' );

	/**
	 * The options' defaults (SPEC §9 Data).
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		$off = array_fill_keys( self::KINDS, 0 );
		return array(
			'enabled'        => 0,
			'kinds'          => $off,
			'ready'          => $off,
			'article_types'  => array( 'post' => 'A' ),
			'org_name'       => 0,
			'left_out'       => array(),
			'cards'          => array(),
			'trail_types'    => array(),
			'home_label'     => '',
			'on_once'        => 0,
			'check_archives' => 0,
		);
	}

	/**
	 * The stored settings merged over the defaults. An autoloaded option: no query.
	 *
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$stored   = get_option( self::OPTION, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = self::defaults();
		$settings = array_replace( $defaults, array_intersect_key( $stored, $defaults ) );
		foreach ( array( 'kinds', 'ready' ) as $key ) {
			$settings[ $key ] = array_replace( $defaults[ $key ], is_array( $settings[ $key ] ) ? $settings[ $key ] : array() );
		}
		$settings['check_archives'] = empty( $settings['check_archives'] ) ? 0 : 1;
		foreach ( array( 'article_types', 'left_out', 'cards', 'trail_types' ) as $key ) {
			$settings[ $key ] = is_array( $settings[ $key ] ) ? $settings[ $key ] : array();
		}
		return $settings;
	}

	/**
	 * The article type of a post type, or null when it has none.
	 *
	 * @param string $post_type Post type name.
	 */
	public static function article_type( string $post_type ): ?string {
		$value = self::get()['article_types'][ $post_type ] ?? null;
		$type  = is_string( $value ) ? array_search( substr( $value, 0, 1 ), self::CODES, true ) : false;
		return false === $type ? null : $type;
	}

	/**
	 * Whether a post type waits for a check before its Article is printed (F4).
	 *
	 * @param string $post_type Post type name.
	 */
	public static function is_pending( string $post_type ): bool {
		$value = self::get()['article_types'][ $post_type ] ?? null;
		return is_string( $value ) && self::PENDING === substr( $value, 1 );
	}

	/**
	 * A kind's left-out list: property => 'found'|'hand'|'held'.
	 *
	 * @param string $kind Kind slug.
	 * @return array<string,string>
	 */
	public static function left_out( string $kind ): array {
		$list = self::get()['left_out'][ $kind ] ?? array();
		return is_array( $list ) ? $list : array();
	}

	/**
	 * The organisation details (autoload off), over empty defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function organization(): array {
		$stored = get_option( self::ORG_OPTION, array() );
		return array_replace( OrganizationForm::empty_details(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Give a post type an article type, or remove it with null. Setting or changing marks it pending (F4).
	 *
	 * @param string      $post_type Post type name.
	 * @param string|null $type      'Article', 'BlogPosting', 'NewsArticle', or null for none.
	 * @return true|\WP_Error
	 */
	public static function set_article_type( string $post_type, ?string $type ) {
		$settings = self::get();
		if ( null === $type ) {
			unset( $settings['article_types'][ $post_type ] );
			return self::save( $settings );
		}
		$error = self::article_type_error( $settings, $post_type, $type );
		if ( null !== $error ) {
			return $error;
		}
		if ( self::article_type( $post_type ) === $type ) {
			return true;
		}
		$settings['article_types'][ $post_type ] = self::CODES[ $type ] . self::PENDING;
		return self::save( $settings );
	}

	/**
	 * Clear a post type's pending mark (a finished check saw its sample page).
	 *
	 * @param string $post_type Post type name.
	 */
	public static function clear_pending( string $post_type ): void {
		$settings = self::get();
		$value    = $settings['article_types'][ $post_type ] ?? null;
		if ( is_string( $value ) ) {
			$settings['article_types'][ $post_type ] = substr( $value, 0, 1 );
			self::save( $settings );
		}
	}

	/**
	 * Set or clear a kind's ready mark.
	 *
	 * @param string $kind  Kind slug.
	 * @param bool   $ready Whether the kind is ready.
	 */
	public static function set_ready( string $kind, bool $ready ): void {
		self::set_flag( 'ready', $kind, $ready );
	}

	/**
	 * Store the card tag numbers, one per group (F8).
	 *
	 * @param array<string,int> $cards Group => number.
	 */
	public static function set_cards( array $cards ): void {
		$settings          = self::get();
		$settings['cards'] = array_map( 'intval', $cards );
		self::save( $settings );
	}

	/**
	 * Store the post types whose trail is ready and the first crumb's name they show (F9).
	 *
	 * @param string[] $types Post type names.
	 * @param string   $label 'home', 'site' or ''.
	 */
	public static function set_trail( array $types, string $label ): void {
		$settings                = self::get();
		$settings['trail_types'] = array_values( array_map( 'strval', $types ) );
		$settings['home_label']  = in_array( $label, array( 'home', 'site' ), true ) ? $label : '';
		self::save( $settings );
	}

	/**
	 * Turn a kind's switch on or off.
	 *
	 * @param string $kind Kind slug.
	 * @param bool   $on   Whether the kind is on.
	 */
	public static function set_kind( string $kind, bool $on ): void {
		self::set_flag( 'kinds', $kind, $on );
	}

	/**
	 * Switch the plugin's output on or off.
	 *
	 * @param bool $on Whether switched on.
	 */
	public static function set_enabled( bool $on ): void {
		$settings            = self::get();
		$settings['enabled'] = $on ? 1 : 0;
		self::save( $settings );
	}

	/**
	 * Include category, tag and other term archive pages in the check (F12).
	 *
	 * @param bool $on Whether they are.
	 */
	public static function set_check_archives( bool $on ): void {
		$settings                   = self::get();
		$settings['check_archives'] = $on ? 1 : 0;
		self::save( $settings );
	}

	/**
	 * Note that the first Switch on has been pressed (kept with "Keep data", so a reinstall resumes).
	 */
	public static function set_on_once(): void {
		$settings            = self::get();
		$settings['on_once'] = 1;
		self::save( $settings );
	}

	/**
	 * Why an article type can't be set (or null), without storing anything.
	 *
	 * @param string      $post_type Post type name.
	 * @param string|null $type      Requested type, or null for none.
	 */
	public static function article_type_problem( string $post_type, ?string $type ): ?\WP_Error {
		return null === $type ? null : self::article_type_error( self::get(), $post_type, $type );
	}

	/**
	 * Put a property on a kind's left-out list with a mark, or remove it with null.
	 *
	 * @param string      $kind     Kind slug.
	 * @param string      $property Property name.
	 * @param string|null $mark     'found', 'hand', 'held', or null to remove.
	 */
	public static function set_left_out( string $kind, string $property, ?string $mark ): void {
		if ( ! in_array( $kind, self::KINDS, true ) || ( null !== $mark && ! in_array( $mark, self::MARKS, true ) ) ) {
			return;
		}
		$settings = self::get();
		$settings = self::with_left_out( $settings, $kind, $property, $mark );
		self::save( $settings );
	}

	/**
	 * Validate and store the organisation details; mark new or changed shown values held (F4, F6).
	 *
	 * @param array<string,mixed> $input The form's fields.
	 * @return true|\WP_Error Nothing is stored on a refusal.
	 */
	public static function save_organization( array $input ) {
		$details = OrganizationForm::validate( $input );
		if ( is_wp_error( $details ) ) {
			return $details;
		}
		$before = self::organization();
		update_option( self::ORG_OPTION, $details, false );

		$settings = self::get();
		$old      = OrganizationForm::shown_values( $before );
		$held_now = false;
		$shown    = OrganizationForm::shown_values( $details ) + array(
			'priceRange'                => '',
			'openingHoursSpecification' => '',
		); // Without a type the two Local business values are empty, so their entries go.
		foreach ( $shown as $property => $value ) {
			$was = $settings['left_out']['organization'][ $property ] ?? null;
			if ( '' === $value ) {
				$settings = 'hand' === $was ? $settings : self::with_left_out( $settings, 'organization', $property, null );
			} elseif ( ( $old[ $property ] ?? '' ) !== $value ) {
				$settings = self::with_left_out( $settings, 'organization', $property, 'held' );
				$held_now = true;
			}
		}
		$settings['org_name'] = self::org_name_flag( $details, $settings );
		if ( $held_now ) {
			self::stamp_hold();
		}
		return self::save( $settings );
	}

	/**
	 * Every activation (F4, §14): no kind ready, every post type with an article type pending;
	 * on a first install, the site title as a held name and the site logo when large enough.
	 */
	public static function on_activate(): void {
		$first    = false === get_option( self::ORG_OPTION );
		$settings = self::get();

		$settings['ready'] = array_fill_keys( self::KINDS, 0 );
		foreach ( $settings['article_types'] as $post_type => $value ) {
			$settings['article_types'][ $post_type ] = substr( (string) $value, 0, 1 ) . self::PENDING;
		}

		if ( $first ) {
			$details = OrganizationForm::first_install_details();
			update_option( self::ORG_OPTION, $details, false );
			if ( '' !== $details['name'] ) {
				$settings = self::with_left_out( $settings, 'organization', 'name', 'held' );
				self::stamp_hold();
			}
			$settings['org_name'] = self::org_name_flag( $details, $settings );
		}
		self::save( $settings );
	}

	/**
	 * Set the organisation flag again from the stored details and the left-out list (a held name is released).
	 */
	public static function refresh_org_name(): void {
		$settings             = self::get();
		$settings['org_name'] = self::org_name_flag( self::organization(), $settings );
		self::save( $settings );
	}

	/**
	 * Note when an organisation value was held, so only a later home check can release it (F4).
	 */
	private static function stamp_hold(): void {
		$state = get_option( 'perfschema_state', array() );
		$state = is_array( $state ) ? $state : array();
		update_option( 'perfschema_state', array_merge( $state, array( 'held_at' => gmdate( 'Y-m-d H:i:s' ) ) ), false );
	}

	/**
	 * Why an article type can't be set, or null when it can.
	 *
	 * @param array<string,mixed> $settings  Current settings.
	 * @param string              $post_type Post type name.
	 * @param string              $type      Requested type.
	 */
	private static function article_type_error( array $settings, string $post_type, string $type ): ?\WP_Error {
		$message = null;
		if ( ! in_array( $type, self::ARTICLE_TYPES, true ) ) {
			$message = __( 'The article type must be Article, BlogPosting or NewsArticle.', 'performant-schema-markup' );
		} elseif ( in_array( $post_type, self::REFUSED_TYPES, true ) || ! post_type_exists( $post_type ) || ! is_post_type_viewable( $post_type ) ) {
			$message = __( 'That post type can\'t have an article type.', 'performant-schema-markup' );
		} elseif ( ! isset( $settings['article_types'][ $post_type ] ) && count( $settings['article_types'] ) >= self::MAX_TYPES ) {
			/* translators: %d: the most post types that can have an article type. */
			$message = sprintf( __( 'At most %d post types can have an article type.', 'performant-schema-markup' ), self::MAX_TYPES );
		}
		return null === $message ? null : new \WP_Error(
			'perfschema_invalid_field',
			$message,
			array(
				'status' => 400,
				'field'  => 'article_types',
			)
		);
	}

	/**
	 * Whether an organisation name is set and not held (the flag F5 reads).
	 *
	 * @param array<string,mixed> $details  Organisation details.
	 * @param array<string,mixed> $settings Settings with the updated left-out list.
	 */
	private static function org_name_flag( array $details, array $settings ): int {
		$held = 'held' === ( $settings['left_out']['organization']['name'] ?? null );
		return ( '' !== (string) $details['name'] && ! $held ) ? 1 : 0;
	}

	/**
	 * Settings with a left-out entry set or removed; an empty kind list is dropped.
	 *
	 * @param array<string,mixed> $settings Current settings.
	 * @param string              $kind     Kind slug.
	 * @param string              $property Property name.
	 * @param string|null         $mark     Mark, or null to remove.
	 * @return array<string,mixed>
	 */
	private static function with_left_out( array $settings, string $kind, string $property, ?string $mark ): array {
		if ( null === $mark ) {
			unset( $settings['left_out'][ $kind ][ $property ] );
		} else {
			$settings['left_out'][ $kind ][ $property ] = $mark;
		}
		if ( empty( $settings['left_out'][ $kind ] ) ) {
			unset( $settings['left_out'][ $kind ] );
		}
		return $settings;
	}

	/**
	 * The kinds the screens and the CLI show: v0.1's order, then any other kind of KINDS in its order (F7).
	 *
	 * @return string[]
	 */
	public static function shown_kinds(): array {
		$first = array( 'organization', 'article', 'product' );
		return array_merge( $first, array_values( array_diff( self::KINDS, $first ) ) );
	}

	/**
	 * The name shown for a kind (F4, F8, F9).
	 *
	 * @param string $kind Kind slug.
	 */
	public static function kind_name( string $kind ): string {
		if ( 'social' === $kind ) {
			return __( 'Social cards', 'performant-schema-markup' );
		}
		if ( 'breadcrumb' === $kind ) {
			return __( 'Breadcrumb trail', 'performant-schema-markup' );
		}
		return Rules::KINDS[ $kind ]['name'] ?? $kind;
	}

	/**
	 * Set a 0|1 flag under 'kinds' or 'ready' for a known kind.
	 *
	 * @param string $key  'kinds' or 'ready'.
	 * @param string $kind Kind slug.
	 * @param bool   $on   Value.
	 */
	private static function set_flag( string $key, string $kind, bool $on ): void {
		if ( ! in_array( $kind, self::KINDS, true ) ) {
			return;
		}
		$settings                  = self::get();
		$settings[ $key ][ $kind ] = $on ? 1 : 0;
		self::save( $settings );
	}

	/**
	 * Store the settings, autoloaded.
	 *
	 * @param array<string,mixed> $settings Settings to store.
	 * @return true
	 */
	private static function save( array $settings ): bool {
		// The trail's two keys are left out while empty: the autoload budget (SPEC §10) is tight.
		foreach ( array( 'trail_types', 'home_label' ) as $key ) {
			if ( empty( $settings[ $key ] ) ) {
				unset( $settings[ $key ] );
			}
		}
		update_option( self::OPTION, $settings, true );
		return true;
	}
}
