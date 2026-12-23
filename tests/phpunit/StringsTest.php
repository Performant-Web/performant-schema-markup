<?php
/**
 * Tests that the plugin never promises a rich result (SPEC §6 Must never 4, §12 StringsTest).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use WP_UnitTestCase;

/**
 * Greps the plugin's files and the readme.
 */
class StringsTest extends WP_UnitTestCase {

	private const BANNED = '/\b(rank higher|boost|instant)\b/i';

	/**
	 * The whole text of every file we ship, comments included.
	 *
	 * @return array<string,string> Path relative to the plugin, then its text.
	 */
	private static function files(): array {
		$root  = dirname( __DIR__, 2 );
		$paths = array( 'performant-schema-markup.php', 'uninstall.php', 'readme.txt' );
		$it    = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$paths[] = substr( $file->getPathname(), strlen( $root ) + 1 );
			}
		}
		$out = array();
		foreach ( $paths as $path ) {
			$text = file_get_contents( $root . '/' . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( false !== $text ) {
				$out[ $path ] = $text;
			}
		}
		return $out;
	}

	/**
	 * Sentences of a text that break a rule, as "rule: sentence".
	 *
	 * @param string $text Text to read.
	 * @return string[]
	 */
	public static function violations( string $text ): array {
		$bad = array();
		foreach ( preg_split( '/(?<=[.!?])(?:\s+|$)/', $text, -1, PREG_SPLIT_NO_EMPTY ) as $sentence ) {
			$sentence = trim( $sentence );
			if ( preg_match( self::BANNED, $sentence ) ) {
				$bad[] = 'banned word: ' . $sentence;
			}
			if ( preg_match( '/\bguarantee/i', $sentence ) && ! preg_match( '/\b(not|no|none|never)\b/i', $sentence ) ) {
				$bad[] = 'guarantee without a denial: ' . $sentence;
			}
		}
		return $bad;
	}

	/**
	 * The plugin's files and the readme pass.
	 */
	public function test_plugin_files_make_no_promise(): void {
		$files = self::files();
		$this->assertArrayHasKey( 'src/data/rules.php', $files );
		foreach ( $files as $path => $text ) {
			$this->assertSame( array(), self::violations( $text ), $path );
		}
	}

	/**
	 * Sentences with whether each one breaks a rule.
	 *
	 * @return array<string,array{string,bool}>
	 */
	public static function sentences(): array {
		return array(
			'guarantee alone'       => array( 'We guarantee rich results.', true ),
			'guarantee denied'      => array( 'Google does not guarantee rich results.', false ),
			'it is not a guarantee' => array( 'It is not a guarantee.', false ),
			'no guarantee'          => array( 'There is no guarantee.', false ),
			'guaranteed'            => array( 'Guaranteed results!', true ),
			'rank higher'           => array( 'Rank higher today.', true ),
			'Rank Higher'           => array( 'RANK HIGHER now.', true ),
			'boost'                 => array( 'Boost your traffic.', true ),
			'instant'               => array( 'Instant results.', true ),
			'instance'              => array( 'For instance, a post.', false ),
			'boosted'               => array( 'The boosted post.', false ),
			'denial in next'        => array( 'We guarantee it. There is no doubt.', true ),
		);
	}

	/**
	 * The sentence checker fails and passes where the rules say.
	 *
	 * @dataProvider sentences
	 *
	 * @param string $text   Text.
	 * @param bool   $fails  Whether it breaks a rule.
	 */
	public function test_checker( string $text, bool $fails ): void {
		$this->assertSame( $fails, array() !== self::violations( $text ), $text );
	}

	/**
	 * The readme carries each message and the External services section.
	 */
	public function test_readme_has_the_messages(): void {
		$readme = (string) file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertMatchesRegularExpression( '/^== External services ==\R+None\./m', $readme );
		$messages = array(
			'Run a check first.',
			'Your plugins or theme changed since the last check. Check again, then switch on.',
			"A structured data block on this page isn't valid JSON, so search engines can't read it.",
			"This plugin should add {kind} here, but it wasn't found on the page.",
			"That address isn't a published page of this site.",
			"The check isn't moving. Your site's background tasks may be blocked: see Site Health → Status.",
			'The logo must be at least 112 by 112 pixels.',
			'Google decides whether to show a rich result. Meeting its requirements makes a page eligible; it is not a guarantee.',
			'Does it work with Yoast SEO, Rank Math and WooCommerce?',
			"Why isn't something added to my pages?",
			'Why was a property left out?',
			'Why no FAQ markup?',
			'What happens when I delete the plugin?',
			'Filters for developers',
			'== Privacy ==',
		);
		foreach ( $messages as $message ) {
			$this->assertStringContainsString( $message, $readme );
		}
		foreach ( array( 'perfschema_capability', 'perfschema_max_urls', 'perfschema_type_map', 'perfschema_organization', 'perfschema_article', 'perfschema_product_brand', 'perfschema_check_request_args', 'perfschema_check_finished' ) as $hook ) {
			$this->assertStringContainsString( $hook, $readme );
		}
	}
}
