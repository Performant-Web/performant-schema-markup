<?php
/**
 * Settings: the two options, article types, pending and held marks, the organisation form (F4, F5, F6).
 *
 * @package Performant\SchemaMarkup
 */

use Performant\SchemaMarkup\Check\Rules;
use Performant\SchemaMarkup\Lifecycle;
use Performant\SchemaMarkup\Settings;

/**
 * Tests the Settings component.
 *
 * @covers \Performant\SchemaMarkup\Settings
 * @covers \Performant\SchemaMarkup\OrganizationForm
 */
class SettingsTest extends WP_UnitTestCase {

	private const OFF = array(
		'article'      => 0,
		'organization' => 0,
		'product'      => 0,
		'social'       => 0,
		'breadcrumb'   => 0,
	);

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
		delete_option( Settings::ORG_OPTION );
	}

	public function tear_down(): void {
		foreach ( array( 'book', 'hidden_type' ) as $type ) {
			unregister_post_type( $type );
		}
		for ( $i = 0; $i < 25; $i++ ) {
			unregister_post_type( 'type_' . $i );
			unregister_post_type( sprintf( 'custom_post_type_%03d', $i ) );
		}
		parent::tear_down();
	}

	/**
	 * An attachment whose full size is $width by $height.
	 *
	 * @param int $width  Width in pixels.
	 * @param int $height Height in pixels.
	 */
	private function image( int $width, int $height ): int {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => 'logo-' . $width . '.png',
				'post_mime_type' => 'image/png',
			)
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'width'  => $width,
				'height' => $height,
				'file'   => 'logo-' . $width . '.png',
			)
		);
		return $id;
	}

	/**
	 * Form input with a name and a telephone.
	 *
	 * @param string $name      Name.
	 * @param string $telephone Telephone.
	 * @return array<string,string>
	 */
	private static function org( string $name, string $telephone ): array {
		return array(
			'name'      => $name,
			'telephone' => $telephone,
		);
	}

	public function test_fresh_install_defaults_and_autoload(): void {
		$this->assertSame(
			array(
				'enabled'        => 0,
				'kinds'          => self::OFF,
				'ready'          => self::OFF,
				'article_types'  => array( 'post' => 'A' ),
				'org_name'       => 0,
				'left_out'       => array(),
				'cards'          => array(),
				'trail_types'    => array(),
				'home_label'     => '',
				'on_once'        => 0,
				'check_archives' => 0,
			),
			Settings::get()
		);
		$this->assertSame( 'Article', Settings::article_type( 'post' ) );
		$this->assertNull( Settings::article_type( 'page' ) );

		Settings::set_enabled( false );
		Settings::save_organization( array( 'name' => 'Acme' ) );
		$all = wp_load_alloptions( true );
		$this->assertArrayHasKey( Settings::OPTION, $all );
		$this->assertArrayNotHasKey( Settings::ORG_OPTION, $all );
	}

	public function test_article_type_marks_pending_whatever_the_switches(): void {
		Settings::set_article_type( 'page', 'Article' );
		$this->assertTrue( Settings::is_pending( 'page' ) );

		Settings::clear_pending( 'page' );
		Settings::set_enabled( true );
		foreach ( Settings::KINDS as $kind ) {
			Settings::set_kind( $kind, true );
		}
		$this->assertFalse( Settings::is_pending( 'page' ) );
		$this->assertTrue( Settings::set_article_type( 'page', 'BlogPosting' ) );
		$this->assertTrue( Settings::is_pending( 'page' ) );
		$this->assertSame( 1, Settings::get()['enabled'] );

		Settings::set_article_type( 'page', null );
		$this->assertNull( Settings::article_type( 'page' ) );
		$this->assertFalse( Settings::is_pending( 'page' ) );
	}

	public function test_refused_post_types_and_types(): void {
		register_post_type( 'product', array( 'public' => true ) );
		register_post_type( 'hidden_type', array( 'public' => false ) );
		foreach ( array( array( 'product', 'Article' ), array( 'attachment', 'Article' ), array( 'hidden_type', 'Article' ), array( 'page', 'Recipe' ) ) as $case ) {
			$result = Settings::set_article_type( $case[0], $case[1] );
			$this->assertWPError( $result, $case[0] );
			$this->assertSame( 'perfschema_invalid_field', $result->get_error_code() );
			$this->assertSame( 400, $result->get_error_data()['status'] );
			$this->assertSame( 'article_types', $result->get_error_data()['field'] );
		}
		unregister_post_type( 'product' );
		$this->assertArrayNotHasKey( 'product', Settings::get()['article_types'] );
	}

	public function test_twenty_first_post_type_refused(): void {
		for ( $i = 0; $i < 20; $i++ ) {
			register_post_type( 'type_' . $i, array( 'public' => true ) );
		}
		for ( $i = 0; $i < 19; $i++ ) {
			$this->assertTrue( Settings::set_article_type( 'type_' . $i, 'Article' ) );
		}
		$result = Settings::set_article_type( 'type_19', 'Article' );
		$this->assertWPError( $result );
		$this->assertSame( 400, $result->get_error_data()['status'] );
		$this->assertCount( 20, Settings::get()['article_types'] );
		// Changing one already set is not a 21st.
		$this->assertTrue( Settings::set_article_type( 'post', 'NewsArticle' ) );
	}

	public function test_small_logo_refused_and_details_unchanged(): void {
		$this->assertTrue( Settings::save_organization( array( 'name' => 'Acme' ) ) );
		$before = get_option( Settings::ORG_OPTION );

		$result = Settings::save_organization(
			array(
				'name' => 'Other',
				'logo' => $this->image( 100, 100 ),
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'The logo must be at least 112 by 112 pixels.', $result->get_error_message() );
		$this->assertSame( 'logo', $result->get_error_data()['field'] );
		$this->assertSame( $before, get_option( Settings::ORG_OPTION ) );
	}

	public function test_profile_links_refused_naming_same_as(): void {
		$links = array();
		for ( $i = 0; $i < 11; $i++ ) {
			$links[] = 'https://example.org/p' . $i;
		}
		foreach ( array( $links, array( 'ftp://example.org/acme' ), array( 'https://example.org/' . str_repeat( 'a', 300 ) ) ) as $same_as ) {
			$result = Settings::save_organization(
				array(
					'name'    => 'Acme',
					'same_as' => $same_as,
				)
			);
			$this->assertWPError( $result );
			$this->assertSame( 400, $result->get_error_data()['status'] );
			$this->assertSame( 'same_as', $result->get_error_data()['field'] );
			$this->assertStringContainsString( 'same_as', $result->get_error_message() );
		}
		$this->assertFalse( get_option( Settings::ORG_OPTION ) );
	}

	public function test_other_field_refusals(): void {
		$cases = array(
			'name'      => str_repeat( 'a', 201 ),
			'telephone' => str_repeat( '1', 41 ),
			'email'     => 'not an email',
			'country'   => 'gb',
		);
		foreach ( $cases as $field => $value ) {
			$result = Settings::save_organization( array( $field => $value ) );
			$this->assertWPError( $result, $field );
			$this->assertSame( $field, $result->get_error_data()['field'] );
			$this->assertStringContainsString( $field, $result->get_error_message() );
		}
	}

	public function test_valid_save_stores_logo_and_fields(): void {
		$logo   = $this->image( 300, 200 );
		$result = Settings::save_organization(
			array(
				'name'      => '  Acme <b>Ltd</b> ',
				'logo'      => $logo,
				'same_as'   => array( 'https://example.org/acme', '' ),
				'telephone' => '+44 20 7946 0000',
				'email'     => 'hello@example.org',
				'country'   => 'GB',
			)
		);
		$this->assertTrue( $result );
		$org = Settings::organization();
		$this->assertSame( 'Acme Ltd', $org['name'] );
		$this->assertSame( $logo, $org['logo']['id'] );
		$this->assertSame( wp_get_attachment_url( $logo ), $org['logo']['url'] );
		$this->assertSame( 300, $org['logo']['width'] );
		$this->assertSame( 200, $org['logo']['height'] );
		$this->assertSame( array( 'https://example.org/acme' ), $org['same_as'] );
		$this->assertSame( 'GB', $org['country'] );
	}

	public function test_held_values_and_org_name_flag(): void {
		Settings::save_organization( self::org( 'Acme', '0100' ) );
		$this->assertSame(
			array(
				'name'      => 'held',
				'telephone' => 'held',
			),
			Settings::left_out( 'organization' )
		);
		$this->assertSame( 0, Settings::get()['org_name'] );

		// A check released them (Plan's job); an unchanged name stays released, a changed telephone is held again.
		Settings::set_left_out( 'organization', 'name', null );
		Settings::set_left_out( 'organization', 'telephone', null );
		Settings::set_left_out( 'organization', 'email', 'hand' );
		Settings::save_organization( self::org( 'Acme', '0200' ) );
		$this->assertSame(
			array(
				'email'     => 'hand',
				'telephone' => 'held',
			),
			Settings::left_out( 'organization' )
		);
		$this->assertSame( 1, Settings::get()['org_name'] );

		// A cleared value leaves the list, unless added by hand; an empty name clears the flag.
		Settings::save_organization( array( 'name' => '' ) );
		$this->assertSame( array( 'email' => 'hand' ), Settings::left_out( 'organization' ) );
		$this->assertSame( 0, Settings::get()['org_name'] );
	}

	public function test_address_is_one_held_property(): void {
		Settings::save_organization( array( 'locality' => 'Leeds' ) );
		$this->assertSame( array( 'address' => 'held' ), Settings::left_out( 'organization' ) );
	}

	public function test_activation_marks_pending_unready_and_holds_site_title(): void {
		update_option( 'blogname', 'Example Site' );
		set_theme_mod( 'custom_logo', $this->image( 50, 50 ) );
		Settings::set_article_type( 'page', 'Article' );
		Settings::clear_pending( 'page' );
		Settings::set_ready( 'article', true );

		Lifecycle::activate();

		$settings = Settings::get();
		$this->assertTrue( Settings::is_pending( 'post' ) );
		$this->assertTrue( Settings::is_pending( 'page' ) );
		$this->assertSame( 'Article', Settings::article_type( 'page' ) );
		$this->assertSame(
			array(
				'post' => 'A1',
				'page' => 'A1',
			),
			$settings['article_types']
		);
		$this->assertSame( self::OFF, $settings['ready'] );
		$org = Settings::organization();
		$this->assertSame( 'Example Site', $org['name'] );
		$this->assertSame( array(), $org['logo'], 'A site logo under 112 pixels is left out.' );
		$this->assertSame( array( 'name' => 'held' ), Settings::left_out( 'organization' ) );
		$this->assertSame( 0, $settings['org_name'] );

		// Reactivation keeps the details the owner saved.
		Settings::save_organization( array( 'name' => 'Acme' ) );
		Lifecycle::activate();
		$this->assertSame( 'Acme', Settings::organization()['name'] );
		remove_theme_mod( 'custom_logo' );
	}

	public function test_first_install_takes_a_large_site_logo(): void {
		$logo = $this->image( 512, 512 );
		set_theme_mod( 'custom_logo', $logo );
		Settings::on_activate();
		$this->assertSame( $logo, Settings::organization()['logo']['id'] );
		remove_theme_mod( 'custom_logo' );
	}

	public function test_autoload_budget(): void {
		Settings::set_article_type( 'post', null );
		for ( $i = 0; $i < 20; $i++ ) {
			$type = sprintf( 'custom_post_type_%03d', $i ); // 20 characters, the longest name WordPress allows.
			register_post_type( $type, array( 'public' => true ) );
			$this->assertTrue( Settings::set_article_type( $type, 'NewsArticle' ) );
			$this->assertTrue( Settings::is_pending( $type ) );
		}
		Settings::set_enabled( true );
		foreach ( Settings::KINDS as $kind ) {
			Settings::set_kind( $kind, true );
			Settings::set_ready( $kind, true );
			foreach ( Rules::SHOWN[ $kind ] as $property ) {
				Settings::set_left_out( $kind, $property, 'found' );
			}
		}
		Settings::set_left_out( 'article', 'author', 'hand' );
		$cards = array(
			'front'   => 1023,
			'product' => 1023,
		);
		foreach ( array_keys( Settings::get()['article_types'] ) as $type ) {
			$cards[ $type ] = 1023;
		}
		Settings::set_cards( $cards );
		$trail = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$trail[] = sprintf( 'custom_post_type_%03d', $i );
		}
		Settings::set_trail( $trail, 'site' );
		update_option( 'perfschema_db_version', Lifecycle::DB_VERSION, true );
		$this->assertCount( 20, Settings::get()['article_types'] );
		$this->assertCount( 20, Settings::get()['trail_types'] );
		$this->assertSame( 'site', Settings::get()['home_label'] );

		$bytes = strlen( serialize( get_option( Settings::OPTION ) ) ) + strlen( serialize( get_option( 'perfschema_db_version' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Measuring the stored size.
		$this->assertLessThan( 3200, $bytes );
	}

	public function test_check_archives_defaults_off_and_is_zero_or_one(): void {
		delete_option( Settings::OPTION );
		$this->assertSame( 0, Settings::get()['check_archives'] );
		Settings::set_check_archives( true );
		$this->assertSame( 1, Settings::get()['check_archives'] );
		Settings::set_check_archives( false );
		$this->assertSame( 0, Settings::get()['check_archives'] );
	}

	public function test_business_type_needs_an_address_and_details_stay_unchanged(): void {
		$this->assertTrue( Settings::save_organization( array( 'name' => 'Acme' ) ) );
		$before = get_option( Settings::ORG_OPTION );
		$result = Settings::save_organization(
			array(
				'name'          => 'Other',
				'business_type' => 'Restaurant',
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'A local business needs an address.', $result->get_error_message() );
		$this->assertSame( 'business_type', $result->get_error_data()['field'] );
		$this->assertSame( $before, get_option( Settings::ORG_OPTION ) );
	}

	public function test_business_details_are_stored(): void {
		$result = Settings::save_organization(
			array(
				'name'           => 'Acme',
				'business_type'  => 'Store',
				'street_address' => '1 High St',
				'price_range'    => '$$',
				'opening_hours'  => array(
					array(
						'days'   => array( 'Friday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday' ),
						'opens'  => '09:00',
						'closes' => '17:00',
					),
				),
			)
		);
		$this->assertTrue( $result );
		$org = Settings::organization();
		$this->assertSame( 'Store', $org['business_type'] );
		$this->assertSame( '$$', $org['price_range'] );
		$this->assertSame( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ), $org['opening_hours'][0]['days'] );
	}

	public function test_long_price_range_and_unknown_type_are_refused(): void {
		$long = Settings::save_organization( array( 'price_range' => str_repeat( '$', 100 ) ) );
		$this->assertWPError( $long );
		$this->assertSame( 'price_range', $long->get_error_data()['field'] );
		$type = Settings::save_organization(
			array(
				'business_type'  => 'Bank',
				'street_address' => '1 High St',
			)
		);
		$this->assertWPError( $type );
		$this->assertSame( 'Choose a business type from the list.', $type->get_error_message() );
	}

	public function test_v01_input_gives_v01_keys_plus_three_empty_ones(): void {
		$details = \Performant\SchemaMarkup\OrganizationForm::validate( array( 'name' => 'Acme' ) );
		$this->assertSame( '', $details['business_type'] );
		$this->assertSame( '', $details['price_range'] );
		$this->assertSame( array(), $details['opening_hours'] );
		$this->assertSame( 'Acme', $details['name'] );
	}

	public function test_hours_and_price_are_held_with_a_type_only(): void {
		$base = self::org( 'Acme', '0100' ) + array(
			'street_address' => '1 Main St',
			'business_type'  => 'Store',
			'price_range'    => '$$',
			'opening_hours'  => array(
				array(
					'days'   => array( 'Monday' ),
					'opens'  => '09:00',
					'closes' => '17:00',
				),
			),
		);
		$this->assertTrue( Settings::save_organization( $base ) );
		$list = Settings::left_out( 'organization' );
		$this->assertSame( 'held', $list['priceRange'] );
		$this->assertSame( 'held', $list['openingHoursSpecification'] );

		$base['opening_hours'] = array();
		$base['price_range']   = '';
		Settings::save_organization( $base );
		$this->assertArrayNotHasKey( 'openingHoursSpecification', Settings::left_out( 'organization' ) );
		$this->assertArrayNotHasKey( 'priceRange', Settings::left_out( 'organization' ) );
	}
}
