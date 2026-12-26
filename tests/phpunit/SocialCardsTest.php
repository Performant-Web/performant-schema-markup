<?php
/**
 * Tests for the card tag values (SPEC F8).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use Performant\SchemaMarkup\Output\SocialCards;
use WP_UnitTestCase;

/**
 * Covers SocialCards::values().
 */
class SocialCardsTest extends WP_UnitTestCase {

	public function test_post_with_image_gives_ten_tags_in_order(): void {
		$image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$id    = self::factory()->post->create(
			array(
				'post_title'   => 'Hello',
				'post_excerpt' => 'A short text.',
			)
		);
		set_post_thumbnail( $id, $image );
		$tags = SocialCards::values( 'post', get_post( $id ) );
		$this->assertSame( SocialCards::TAGS, array_keys( $tags ) );
		$this->assertSame( 'article', $tags['og:type'] );
		$this->assertSame( 'summary_large_image', $tags['twitter:card'] );
		$this->assertSame( 'A short text.', $tags['twitter:description'] );
		$this->assertSame( get_permalink( $id ), $tags['og:url'] );
	}

	public function test_no_image_gives_summary_and_no_image_tags(): void {
		$tags = SocialCards::values( 'post', get_post( self::factory()->post->create() ) );
		$this->assertArrayNotHasKey( 'og:image', $tags );
		$this->assertArrayNotHasKey( 'twitter:image', $tags );
		$this->assertSame( 'summary', $tags['twitter:card'] );
	}

	public function test_excerpt_is_cut_to_200_characters(): void {
		$id   = self::factory()->post->create( array( 'post_excerpt' => str_repeat( 'a', 250 ) ) );
		$tags = SocialCards::values( 'post', get_post( $id ) );
		$this->assertSame( str_repeat( 'a', 200 ), $tags['og:description'] );
		$this->assertSame( str_repeat( 'a', 200 ), $tags['twitter:description'] );
	}

	public function test_a_multibyte_character_in_the_first_200_is_kept_whole(): void {
		$text = str_repeat( 'a', 199 ) . "\u{00E9}" . str_repeat( 'b', 50 );
		$id   = self::factory()->post->create( array( 'post_excerpt' => $text ) );
		$tags = SocialCards::values( 'post', get_post( $id ) );
		$this->assertSame( str_repeat( 'a', 199 ) . "\u{00E9}", $tags['og:description'] );
	}

	public function test_front_uses_site_title_tagline_and_home_url(): void {
		update_option( 'blogname', 'Acme' );
		update_option( 'blogdescription', 'Just anvils' );
		$tags = SocialCards::values( 'front', null );
		$this->assertSame( 'Acme', $tags['og:title'] );
		$this->assertSame( 'Just anvils', $tags['og:description'] );
		$this->assertSame( home_url( '/' ), $tags['og:url'] );
		$this->assertSame( 'website', $tags['og:type'] );
	}

	public function test_title_has_no_tags(): void {
		$id   = self::factory()->post->create( array( 'post_title' => 'Hi"><script>alert(1)</script>' ) );
		$tags = SocialCards::values( 'post', get_post( $id ) );
		$this->assertStringNotContainsString( '<', $tags['og:title'] );
	}

	public function test_filter_can_drop_a_tag(): void {
		add_filter(
			'perfschema_social_tags',
			static function ( array $tags ): array {
				unset( $tags['og:site_name'] );
				return $tags;
			}
		);
		$tags = SocialCards::values( 'front', null );
		$this->assertArrayNotHasKey( 'og:site_name', $tags );
	}
}
