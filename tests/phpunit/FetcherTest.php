<?php
/**
 * Tests for the check's one request and its token (SPEC F1).
 *
 * @package Performant\SchemaMarkup
 */

namespace Performant\SchemaMarkup\Tests;

use InvalidArgumentException;
use Performant\SchemaMarkup\Check\Fetcher;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers Fetcher.
 */
class FetcherTest extends WP_UnitTestCase {

	/**
	 * Requests seen by the filter.
	 *
	 * @var array<int, array{url: string, args: array<string, mixed>, time: float}>
	 */
	private array $requests = array();

	/**
	 * What the filter answers.
	 *
	 * @var mixed
	 */
	private $answer;

	public function set_up(): void {
		parent::set_up();
		$this->requests = array();
		$this->answer   = array(
			'response' => array( 'code' => 200 ),
			'headers'  => array(),
			'body'     => '<html></html>',
		);
		Fetcher::set_last( 0.0 );
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->requests[] = array(
					'url'  => $url,
					'args' => $args,
					'time' => microtime( true ),
				);
				return $this->answer;
			},
			10,
			3
		);
	}

	public function test_one_request_with_the_rules(): void {
		Fetcher::fetch( home_url( '/a/' ), 'tok123' );
		$this->assertCount( 1, $this->requests );
		$r = $this->requests[0];
		$this->assertSame( wp_parse_url( home_url() )['host'], wp_parse_url( $r['url'], PHP_URL_HOST ) );
		$this->assertStringContainsString( 'perfschema_check=tok123', $r['url'] );
		$this->assertSame( 'PerformantSchemaMarkup/0.1.0', $r['args']['user-agent'] );
		$this->assertSame( 0, $r['args']['redirection'] );
		$this->assertSame( 10, $r['args']['timeout'] );
		$this->assertSame( 2097152, $r['args']['limit_response_size'] );
		$this->assertSame( array(), $r['args']['cookies'] );
	}

	public function test_args_filter_reaches_request(): void {
		add_filter(
			'perfschema_check_request_args',
			static function ( $args ) {
				$args['timeout'] = 3;
				return $args;
			}
		);
		Fetcher::fetch( home_url( '/' ), 't' );
		$this->assertSame( 3, $this->requests[0]['args']['timeout'] );
	}

	public function test_two_fetches_are_a_second_apart(): void {
		Fetcher::fetch( home_url( '/' ), 't' );
		Fetcher::fetch( home_url( '/' ), 't' );
		$this->assertGreaterThanOrEqual( 1.0, $this->requests[1]['time'] - $this->requests[0]['time'] );
	}

	public function test_redirect_and_404(): void {
		$this->answer = array(
			'response' => array( 'code' => 301 ),
			'headers'  => array( 'location' => 'https://example.org/x' ),
			'body'     => '',
		);
		$out          = Fetcher::fetch( home_url( '/' ), 't' );
		$this->assertSame( 301, $out['code'] );
		$this->assertSame( 'https://example.org/x', $out['location'] );

		$this->answer = array(
			'response' => array( 'code' => 404 ),
			'headers'  => array( 'location' => 'https://example.org/y' ),
			'body'     => 'no',
		);
		$out          = Fetcher::fetch( home_url( '/' ), 't' );
		$this->assertSame( 404, $out['code'] );
		$this->assertSame( '', $out['location'] );
		$this->assertSame( '', $out['error'] );
	}

	public function test_error_classes(): void {
		$map = array(
			28 => 'timeout',
			6  => 'dns',
			60 => 'tls',
			7  => 'refused',
			99 => 'other',
		);
		foreach ( $map as $number => $class ) {
			$this->answer = new WP_Error( 'http_request_failed', "cURL error $number: x" );
			$out          = Fetcher::fetch( home_url( '/' ), 't' );
			$this->assertSame( 0, $out['code'] );
			$this->assertSame( $class, $out['error'] );
		}
	}

	public function test_truncated(): void {
		$this->answer['body'] = str_repeat( 'a', 2097152 );
		$this->assertTrue( Fetcher::fetch( home_url( '/' ), 't' )['truncated'] );
		$this->answer['body'] = 'short';
		$this->assertFalse( Fetcher::fetch( home_url( '/' ), 't' )['truncated'] );
	}

	public function test_other_host_throws_without_request(): void {
		try {
			Fetcher::fetch( 'https://other.invalid/', 't' );
			$this->fail( 'Expected exception.' );
		} catch ( InvalidArgumentException $e ) {
			$this->assertCount( 0, $this->requests );
		}
	}

	public function test_token(): void {
		$a = Fetcher::new_token();
		$b = Fetcher::new_token();
		$this->assertMatchesRegularExpression( '/^[A-Za-z0-9]{32}$/', $a );
		$this->assertNotSame( $a, $b );
		$this->assertSame( $b, get_transient( 'perfschema_check_token' ) );
		$this->assertTrue( Fetcher::token_matches( $b ) );
		$this->assertFalse( Fetcher::token_matches( $a ) );
		$this->assertFalse( Fetcher::token_matches( '' ) );
		Fetcher::extend_token();
		$this->assertSame( $b, get_transient( 'perfschema_check_token' ) );
		delete_transient( 'perfschema_check_token' );
		$this->assertFalse( Fetcher::token_matches( $b ) );
	}
}
