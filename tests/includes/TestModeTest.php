<?php
/**
 * Tests for test mode in RekaiBase, and what it adds to pages.
 *
 * @package Rekai
 */

namespace Rekai\Tests\Includes;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Rekai\Scripts\RekaiAutocomplete;
use Rekai\Scripts\RekaiMain;
use Rekai\Tests\TestCase;

use function Rekai\handle_testing_mode;
use function Rekai\stop_autoloading_secret_key;

/**
 * Runs every test in its own process, since RekaiMain is a singleton.
 */
#[RunTestsInSeparateProcesses]
final class TestModeTest extends TestCase {

	/**
	 * Stubs the WordPress functions test mode depends on.
	 */
	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
	}

	/**
	 * Sets up the environment, options and login state for a request.
	 *
	 * @param string $environment The environment type.
	 * @param array  $options     Map of option name to value.
	 * @param bool   $logged_in   Whether the visitor is logged in.
	 */
	private function request( string $environment, array $options, bool $logged_in ): void {
		Functions\when( 'wp_get_environment_type' )->justReturn( $environment );
		Functions\when( 'is_user_logged_in' )->justReturn( $logged_in );
		Functions\when( 'get_option' )->alias(
			static function ( string $name, $default = false ) use ( $options ) {
				return $options[ $name ] ?? $default;
			}
		);
	}

	public static function mode_cases(): array {
		$on = array( 'rekai_test_mode' => '1' );
		return array(
			'local, setting off'                => array( 'local', array(), false, true ),
			'staging, setting off'              => array( 'staging', array(), false, true ),
			'development, setting off'          => array( 'development', array(), false, true ),
			'production, setting off'           => array( 'production', array(), true, false ),
			'staging, setting on, anonymous'    => array( 'staging', $on, false, true ),
			'production, setting on, anonymous' => array( 'production', $on, false, true ),
			'production, setting on, logged in' => array( 'production', $on, true, true ),
		);
	}

	#[DataProvider( 'mode_cases' )]
	public function test_get_test_mode_applies_to_everyone( string $environment, array $options, bool $logged_in, bool $expected ): void {
		$this->request( $environment, $options, $logged_in );

		self::assertSame( $expected, RekaiMain::get_instance()->get_test_mode() );
	}

	public static function credential_cases(): array {
		$credentials = array(
			'rekai_project_id' => '14231580',
			'rekai_secret_key' => 'a-secret',
		);
		$on          = array( 'rekai_test_mode' => '1' ) + $credentials;
		$everyone    = array( 'rekai_credentials_logged_in_only' => '' ) + $on;
		return array(
			'test mode off'                       => array( 'production', $credentials, true, false ),
			'test mode on, logged in'             => array( 'production', $on, true, true ),
			'test mode on, anonymous'             => array( 'production', $on, false, false ),
			'test mode on for everyone, anonymous' => array( 'production', $everyone, false, true ),
			'local, anonymous'                    => array( 'local', $credentials, false, false ),
			'local, logged in'                    => array( 'local', $credentials, true, true ),
			'staging, anonymous'                  => array( 'staging', $credentials, false, false ),
			'staging, logged in'                  => array( 'staging', $credentials, true, true ),
			'staging for everyone, anonymous'     => array( 'staging', array( 'rekai_credentials_logged_in_only' => '' ) + $credentials, false, true ),
			'missing secret key'                  => array( 'production', array( 'rekai_test_mode' => '1', 'rekai_project_id' => '1' ), true, false ),
		);
	}

	#[DataProvider( 'credential_cases' )]
	public function test_should_send_credentials( string $environment, array $options, bool $logged_in, bool $expected ): void {
		$this->request( $environment, $options, $logged_in );

		self::assertSame( $expected, RekaiMain::get_instance()->should_send_credentials() );
	}

	public function test_the_override_filter_still_applies(): void {
		$this->request( 'production', array(), false );
		Functions\when( 'apply_filters' )->alias(
			static fn( $tag, $value ) => 'rekai_override_test_mode' === $tag ? true : $value
		);

		self::assertTrue( RekaiMain::get_instance()->get_test_mode() );
	}

	public function test_anonymous_visitors_do_not_get_the_secret_key_by_default(): void {
		$this->request(
			'production',
			array(
				'rekai_test_mode'  => '1',
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			),
			false
		);

		self::assertSame( array(), handle_testing_mode() );
	}

	public function test_logged_in_users_get_the_credentials_in_test_mode(): void {
		$this->request(
			'production',
			array(
				'rekai_test_mode'  => '1',
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			),
			true
		);

		self::assertSame(
			array(
				'projectid' => '14231580',
				'srek'      => 'a-secret',
			),
			handle_testing_mode()
		);
	}

	public function test_stop_autoloading_secret_key_turns_off_autoload_once(): void {
		Functions\when( 'wp_load_alloptions' )->justReturn( array( 'rekai_secret_key' => 'a-secret' ) );
		Functions\expect( 'wp_set_option_autoload' )->once()->with( 'rekai_secret_key', false );

		stop_autoloading_secret_key();
	}

	public function test_stop_autoloading_secret_key_does_nothing_when_not_autoloaded(): void {
		Functions\when( 'wp_load_alloptions' )->justReturn( array( 'rekai_embed_code' => 'x' ) );
		Functions\expect( 'wp_set_option_autoload' )->never();

		stop_autoloading_secret_key();
	}

	public static function environments(): array {
		return array(
			'local'       => array( 'local' ),
			'development' => array( 'development' ),
			'staging'     => array( 'staging' ),
			'production'  => array( 'production' ),
		);
	}

	#[DataProvider( 'environments' )]
	public function test_test_mode_without_credentials_still_loads_rekai( string $environment ): void {
		// The site may be in Allowed domains in the Rek.ai dashboard, which the plugin can't
		// check, so missing credentials only warn.
		$this->request(
			$environment,
			array(
				'rekai_is_enabled' => '1',
				'rekai_embed_code' => 'https://static.rekai.se/1234abcd.js',
				'rekai_test_mode'  => '1',
			),
			true
		);
		$rekai = RekaiMain::get_instance();

		self::assertTrue( $rekai->get_test_mode() );
		self::assertTrue( $rekai->should_load() );
		self::assertTrue( $rekai->is_incomplete_test_mode() );
	}

	public function test_test_mode_with_credentials_is_complete(): void {
		$this->request(
			'staging',
			array(
				'rekai_test_mode'  => '1',
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			),
			true
		);

		self::assertFalse( RekaiMain::get_instance()->is_incomplete_test_mode() );
	}

	/**
	 * Calls the private RekaiAutocomplete::get_autocomplete_options().
	 */
	private function autocomplete_options(): array {
		require_once dirname( __DIR__, 2 ) . '/classes/scripts/class-rekaiautocomplete.php';
		$method = new \ReflectionMethod( RekaiAutocomplete::class, 'get_autocomplete_options' );
		return $method->invoke( RekaiAutocomplete::get_instance() );
	}

	public function test_autocomplete_leaves_out_missing_credentials(): void {
		$this->request( 'staging', array( 'rekai_test_mode' => '1' ), true );

		$options = $this->autocomplete_options();

		self::assertArrayNotHasKey( 'projectid', $options['params'] );
		self::assertArrayNotHasKey( 'srek', $options['params'] );
	}

	public function test_autocomplete_sends_the_credentials_in_test_mode(): void {
		$this->request(
			'staging',
			array(
				'rekai_test_mode'  => '1',
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			),
			true
		);

		$options = $this->autocomplete_options();

		// The autocomplete addon only sends what is in "params".
		self::assertSame( '14231580', $options['params']['projectid'] );
		self::assertSame( 'a-secret', $options['params']['srek'] );
		self::assertArrayNotHasKey( 'projectid', $options );
		self::assertArrayNotHasKey( 'srek', $options );
		// First, so sites' own workarounds that check for this see the fix.
		self::assertStringContainsString( '"params":{"projectid":"14231580","srek":"a-secret"', json_encode( $options ) );
	}

	public function test_autocomplete_leaves_out_the_credentials_for_anonymous_visitors(): void {
		$this->request(
			'production',
			array(
				'rekai_test_mode'  => '1',
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			),
			false
		);

		self::assertArrayNotHasKey( 'srek', $this->autocomplete_options()['params'] );
	}
}
