<?php
/**
 * The organisation form's field rules, part of the Settings component (SPEC §9, F6).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup;

/**
 * Turns the form's input into the stored organisation details, or refuses it naming the field.
 * Kept apart from `Settings` only to keep each file short; `Settings` is the only caller.
 */
final class OrganizationForm {

	/**
	 * Text fields and their length limits (F6).
	 */
	private const TEXT_FIELDS = array(
		'name'           => 200,
		'telephone'      => 40,
		'street_address' => 200,
		'locality'       => 100,
		'region'         => 100,
		'postal_code'    => 20,
		'price_range'    => 99,
	);

	private const BUSINESS_TYPES = array( '', 'LocalBusiness', 'Store', 'Restaurant' );

	private const ADDRESS_FIELDS = array( 'street_address', 'locality', 'region', 'postal_code', 'country' );

	private const MAX_LINKS = 10;
	private const MAX_LINK  = 300;

	/**
	 * Every stored key, empty.
	 *
	 * @return array<string,mixed>
	 */
	public static function empty_details(): array {
		return array(
			'name'           => '',
			'logo'           => array(),
			'same_as'        => array(),
			'telephone'      => '',
			'email'          => '',
			'street_address' => '',
			'locality'       => '',
			'region'         => '',
			'postal_code'    => '',
			'country'        => '',
			'business_type'  => '',
			'price_range'    => '',
			'opening_hours'  => array(),
		);
	}

	/**
	 * The details a first install starts with: the site title, and the site logo when large enough.
	 *
	 * @return array<string,mixed>
	 */
	public static function first_install_details(): array {
		$details         = self::empty_details();
		$details['name'] = mb_substr( trim( sanitize_text_field( (string) get_bloginfo( 'name' ) ) ), 0, self::TEXT_FIELDS['name'] );
		$logo            = self::logo( (int) get_theme_mod( 'custom_logo' ) );
		$details['logo'] = is_array( $logo ) ? $logo : array();
		return $details;
	}

	/**
	 * The shown values F4 holds: name, telephone, email, the address as one property, and with a type the price range and hours.
	 *
	 * @param array<string,mixed> $details Organisation details.
	 * @return array<string,string>
	 */
	public static function shown_values( array $details ): array {
		$address = array();
		foreach ( self::ADDRESS_FIELDS as $field ) {
			$address[] = (string) ( $details[ $field ] ?? '' );
		}
		$values = array(
			'name'      => (string) ( $details['name'] ?? '' ),
			'telephone' => (string) ( $details['telephone'] ?? '' ),
			'email'     => (string) ( $details['email'] ?? '' ),
			'address'   => '' === implode( '', $address ) ? '' : implode( "\n", $address ),
		);
		if ( '' !== (string) ( $details['business_type'] ?? '' ) ) {
			$hours                               = OpeningHours::specification( (array) ( $details['opening_hours'] ?? array() ) );
			$values['priceRange']                = (string) ( $details['price_range'] ?? '' );
			$values['openingHoursSpecification'] = array() === $hours ? '' : (string) wp_json_encode( $hours );
		}
		return $values;
	}

	/**
	 * Validate and sanitise the form's input.
	 *
	 * @param array<string,mixed> $input The form's fields; a missing field is empty.
	 * @return array<string,mixed>|\WP_Error The details to store, or the first refusal.
	 */
	public static function validate( array $input ) {
		$details = self::empty_details();
		foreach ( self::TEXT_FIELDS as $field => $limit ) {
			$value = self::text( $input[ $field ] ?? '' );
			if ( mb_strlen( $value ) > $limit ) {
				/* translators: 1: field name, 2: most characters allowed. */
				return self::refuse( $field, sprintf( __( 'The %1$s field can be at most %2$d characters.', 'performant-schema-markup' ), $field, $limit ) );
			}
			$details[ $field ] = $value;
		}

		$email = self::text( $input['email'] ?? '' );
		if ( '' !== $email && ! is_email( $email ) ) {
			return self::refuse( 'email', __( 'The email field must be a valid email address.', 'performant-schema-markup' ) );
		}
		$details['email'] = sanitize_email( $email );

		$country = self::text( $input['country'] ?? '' );
		if ( '' !== $country && 1 !== preg_match( '/^[A-Z]{2}$/', $country ) ) {
			return self::refuse( 'country', __( 'The country field must be a two-letter country code.', 'performant-schema-markup' ) );
		}
		$details['country'] = $country;

		$type = self::text( $input['business_type'] ?? '' );
		if ( ! in_array( $type, self::BUSINESS_TYPES, true ) ) {
			return self::refuse( 'business_type', __( 'Choose a business type from the list.', 'performant-schema-markup' ) );
		}
		if ( '' !== $type && '' === $details['street_address'] && '' === $details['postal_code'] ) {
			return self::refuse( 'business_type', __( 'A local business needs an address.', 'performant-schema-markup' ) );
		}
		$details['business_type'] = $type;

		$hours = OpeningHours::validate( $input['opening_hours'] ?? array() );
		if ( is_wp_error( $hours ) ) {
			return $hours;
		}
		$details['opening_hours'] = $hours;

		$links = self::links( $input['same_as'] ?? array() );
		if ( is_wp_error( $links ) ) {
			return $links;
		}
		$details['same_as'] = $links;

		$logo = self::logo( (int) ( $input['logo'] ?? 0 ) );
		if ( is_wp_error( $logo ) ) {
			return $logo;
		}
		$details['logo'] = $logo ?? array();
		return $details;
	}

	/**
	 * The profile links: up to 10, each http or https and 300 characters at most.
	 *
	 * @param mixed $raw The submitted list.
	 * @return array<int,string>|\WP_Error
	 */
	private static function links( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$links = array();
		foreach ( $raw as $link ) {
			$link = trim( is_scalar( $link ) ? (string) $link : '' );
			if ( '' === $link ) {
				continue;
			}
			$scheme = strtolower( (string) wp_parse_url( $link, PHP_URL_SCHEME ) );
			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || strlen( $link ) > self::MAX_LINK || '' === esc_url_raw( $link, array( 'http', 'https' ) ) ) {
				/* translators: %d: most characters allowed. */
				return self::refuse( 'same_as', sprintf( __( 'Each profile link (same_as) must be an http or https address of at most %d characters.', 'performant-schema-markup' ), self::MAX_LINK ) );
			}
			$links[] = esc_url_raw( $link, array( 'http', 'https' ) );
		}
		if ( count( $links ) > self::MAX_LINKS ) {
			/* translators: %d: most profile links allowed. */
			return self::refuse( 'same_as', sprintf( __( 'At most %d profile links (same_as) can be saved.', 'performant-schema-markup' ), self::MAX_LINKS ) );
		}
		return $links;
	}

	/**
	 * The logo's stored form: ID, full-size address, width and height. Null for none.
	 *
	 * @param int $id Attachment ID, 0 for none.
	 * @return array<string,mixed>|null|\WP_Error
	 */
	private static function logo( int $id ) {
		if ( $id <= 0 ) {
			return null;
		}
		$image = wp_get_attachment_image_src( $id, 'full' );
		if ( ! is_array( $image ) || '' === (string) $image[0] ) {
			return self::refuse( 'logo', __( 'The logo must be an image from the media library.', 'performant-schema-markup' ) );
		}
		if ( (int) $image[1] < Settings::MIN_LOGO || (int) $image[2] < Settings::MIN_LOGO ) {
			return self::refuse( 'logo', __( 'The logo must be at least 112 by 112 pixels.', 'performant-schema-markup' ) );
		}
		return array(
			'id'     => $id,
			'url'    => esc_url_raw( (string) $image[0] ),
			'width'  => (int) $image[1],
			'height' => (int) $image[2],
		);
	}

	/**
	 * A trimmed, sanitised text value.
	 *
	 * @param mixed $value Raw value.
	 */
	private static function text( $value ): string {
		return trim( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ) );
	}

	/**
	 * The refusal for a field.
	 *
	 * @param string $field   Field key.
	 * @param string $message Message naming the field.
	 */
	private static function refuse( string $field, string $message ): \WP_Error {
		return new \WP_Error(
			'perfschema_invalid_field',
			$message,
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}
}
