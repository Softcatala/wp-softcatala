<?php
/**
 * SC_RestClient stops calling an API after repeated failures, so a dead API
 * cannot hold every php-fpm worker waiting on its timeout.
 *
 * @package Softcatala
 */

require_once( 'sc_tests.php' );

/**
 * Class RestClientTest
 */
class RestClientTest extends SCTests {

	private $calls = array();

	private $response;

	function set_up() {
		parent::set_up();
		$this->calls    = array();
		$this->response = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		parent::tear_down();
	}

	function fake_http( $preempt, $args, $url ) {
		$this->calls[] = array( 'url' => $url, 'timeout' => $args['timeout'] );
		return $this->response;
	}

	private function fail_times( $n, $url ) {
		$client = new SC_RestClient();
		for ( $i = 0; $i < $n; $i++ ) {
			$client->get( $url );
		}
	}

	function test_default_timeout_is_two_seconds() {
		( new SC_RestClient() )->get( 'https://api.example.org/conjugador/v1/x' );
		$this->assertSame( 2, $this->calls[0]['timeout'] );
	}

	function test_timeout_can_be_raised_per_call() {
		( new SC_RestClient() )->get( 'https://api.example.org/memory/projects', false, 5 );
		$this->assertSame( 5, $this->calls[0]['timeout'] );
	}

	function test_api_is_skipped_after_five_failures() {
		$this->fail_times( 5, 'https://api.example.org/conjugador/v1/a' );
		$this->assertCount( 5, $this->calls );

		$result = ( new SC_RestClient() )->get( 'https://api.example.org/conjugador/v1/b' );

		$this->assertCount( 5, $this->calls, 'the sixth call must not reach the network' );
		$this->assertTrue( $result['error'] );
	}

	function test_four_failures_keep_calling() {
		$this->fail_times( 4, 'https://api.example.org/conjugador/v1/a' );
		( new SC_RestClient() )->get( 'https://api.example.org/conjugador/v1/b' );
		$this->assertCount( 5, $this->calls );
	}

	function test_other_apis_on_the_same_host_keep_working() {
		$this->fail_times( 5, 'https://api.example.org/conjugador/v1/a' );
		( new SC_RestClient() )->get( 'https://api.example.org/sinonims/v1/api/b' );
		$this->assertCount( 6, $this->calls );
	}

	function test_server_errors_count_as_failures() {
		$this->response = array(
			'headers'  => array(),
			'body'     => '',
			'response' => array( 'code' => 503, 'message' => 'Service Unavailable' ),
			'cookies'  => array(),
		);
		$this->fail_times( 6, 'https://api.example.org/dict-eng-cat/v1/search/a' );
		$this->assertCount( 5, $this->calls );
	}

	function test_not_found_does_not_count_as_failure() {
		$this->response = array(
			'headers'  => array(),
			'body'     => '',
			'response' => array( 'code' => 404, 'message' => 'Not Found' ),
			'cookies'  => array(),
		);
		$this->fail_times( 6, 'https://api.example.org/dict-eng-cat/v1/search/a' );
		$this->assertCount( 6, $this->calls );
	}

	function test_engcat_renders_an_error_when_the_api_is_unreachable() {
		$result = ( new SC_Diccionari_engcat( new SC_RestClient() ) )->get_paraula( 'litmus', 'eng' );
		$this->assertSame( 500, $result->status );
	}
}
