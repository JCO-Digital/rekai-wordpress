<?php
/**
 * Tests for embed code validation in includes/helpers.php and the settings sanitizer.
 *
 * @package Rekai
 */

namespace Rekai\Tests\Includes;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Rekai\Options\OptionsPage;
use Rekai\Tests\TestCase;

use function Rekai\find_embed_code_url;
use function Rekai\get_rekai_service_url;
use function Rekai\is_embed_code_url;
use function Rekai\migrate_embed_code_domain;

/**
 * Runs every test in its own process, since OptionsPage is a singleton.
 */
#[RunTestsInSeparateProcesses]
final class EmbedCodeTest extends TestCase {

	/**
	 * Passes filters through unchanged unless a test overrides them.
	 */
	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
	}

	/**
	 * Stubs get_option() to return values from the given map.
	 *
	 * @param array $options Map of option name to value.
	 */
	private function stub_options( array $options ): void {
		Functions\when( 'get_option' )->alias(
			static function ( string $name, $default = false ) use ( $options ) {
				return $options[ $name ] ?? $default;
			}
		);
	}

	/**
	 * Loads the options page class and returns an instance.
	 */
	private function options_page(): OptionsPage {
		Functions\when( 'add_action' )->justReturn( true );
		require_once dirname( __DIR__, 2 ) . '/classes/options/class-optionspage.php';
		return OptionsPage::get_instance();
	}

	public static function valid_urls(): array {
		return array(
			'rekai.eu'       => array( 'https://static.rekai.eu/1234abcd.js' ),
			'rekai.se'       => array( 'https://static.rekai.se/1234abcd.js' ),
			'uppercase code' => array( 'https://static.rekai.se/1234ABCD.js' ),
		);
	}

	#[DataProvider( 'valid_urls' )]
	public function test_valid_embed_code_urls_are_accepted( string $url ): void {
		self::assertSame( $url, find_embed_code_url( $url ) );
		self::assertTrue( is_embed_code_url( $url ) );
	}

	public static function invalid_urls(): array {
		return array(
			'other host'              => array( 'https://evil.example/1234abcd.js' ),
			'lookalike subdomain'     => array( 'https://static.rekai.se.evil.example/1234abcd.js' ),
			'userinfo trick'          => array( 'https://static.rekai.se@evil.example/1234abcd.js' ),
			'lookalike domain'        => array( 'https://static.notrekai.se/1234abcd.js' ),
			'http'                    => array( 'http://static.rekai.se/1234abcd.js' ),
			'not static subdomain'    => array( 'https://predict.rekai.se/1234abcd.js' ),
			'non-hex code'            => array( 'https://static.rekai.se/xyz12345.js' ),
			'retired rekai.fi'        => array( 'https://static.rekai.fi/1234abcd.js' ),
			'empty'                   => array( '' ),
		);
	}

	#[DataProvider( 'invalid_urls' )]
	public function test_invalid_embed_code_urls_are_rejected( string $url ): void {
		self::assertNull( find_embed_code_url( $url ) );
		self::assertFalse( is_embed_code_url( $url ) );
	}

	public function test_is_embed_code_url_requires_an_exact_url(): void {
		self::assertFalse( is_embed_code_url( '<script src="https://static.rekai.se/1234abcd.js"></script>' ) );
		self::assertFalse( is_embed_code_url( false ) );
	}

	public function test_find_embed_code_url_extracts_the_url_from_a_script_tag(): void {
		self::assertSame(
			'https://static.rekai.se/1234abcd.js',
			find_embed_code_url( '<script src="https://static.rekai.se/1234abcd.js" defer></script>' )
		);
	}

	public function test_the_allowed_domains_can_be_filtered(): void {
		Functions\when( 'apply_filters' )->alias(
			static fn( $tag, $value ) => 'rekai_allowed_domains' === $tag ? array( 'Example.com' ) : $value
		);

		self::assertTrue( is_embed_code_url( 'https://static.example.com/1234abcd.js' ) );
		self::assertFalse( is_embed_code_url( 'https://static.rekai.se/1234abcd.js' ) );
	}

	public function test_get_rekai_service_url_derives_from_a_valid_embed_code(): void {
		$this->stub_options( array( 'rekai_embed_code' => 'https://static.rekai.eu/1234abcd.js' ) );

		self::assertSame( 'https://predict.rekai.eu', get_rekai_service_url( 'predict', 'https://default' ) );
	}

	public function test_get_rekai_service_url_ignores_an_embed_code_on_another_host(): void {
		// A bad value saved before validation was tightened must not route the predict API,
		// which receives the secret key, to another host.
		$this->stub_options( array( 'rekai_embed_code' => 'https://static.evil.example/1234abcd.js' ) );

		self::assertSame( 'https://default', get_rekai_service_url( 'predict', 'https://default' ) );
	}

	public function test_sanitize_embed_code_expands_a_bare_code(): void {
		self::assertSame( 'https://static.rekai.eu/1234abcd.js', $this->options_page()->sanitize_embed_code( ' 1234abcd ' ) );
	}

	public function test_sanitize_embed_code_accepts_a_script_tag(): void {
		self::assertSame(
			'https://static.rekai.se/1234abcd.js',
			$this->options_page()->sanitize_embed_code( '<script src="https://static.rekai.se/1234abcd.js"></script>' )
		);
	}

	public function test_sanitize_embed_code_clears_the_setting_on_empty_input(): void {
		Functions\expect( 'add_settings_error' )->never();

		self::assertSame( '', $this->options_page()->sanitize_embed_code( '' ) );
		self::assertSame( '', $this->options_page()->sanitize_embed_code( null ) );
	}

	public function test_sanitize_embed_code_rejects_another_host_and_keeps_the_saved_value(): void {
		$this->stub_options( array( 'rekai_embed_code' => 'https://static.rekai.se/1234abcd.js' ) );
		Functions\when( '__' )->returnArg();
		Functions\expect( 'add_settings_error' )->once();

		self::assertSame(
			'https://static.rekai.se/1234abcd.js',
			$this->options_page()->sanitize_embed_code( 'https://evil.example/1234abcd.js' )
		);
	}

	public function test_sanitize_embed_code_moves_a_rekai_fi_url_to_rekai_eu(): void {
		self::assertSame(
			'https://static.rekai.eu/1234abcd.js',
			$this->options_page()->sanitize_embed_code( '<script src="https://static.rekai.fi/1234abcd.js"></script>' )
		);
	}

	public function test_sanitize_embed_code_keeps_rekai_se(): void {
		self::assertSame(
			'https://static.rekai.se/1234abcd.js',
			$this->options_page()->sanitize_embed_code( 'https://static.rekai.se/1234abcd.js' )
		);
	}

	public function test_migration_moves_a_saved_rekai_fi_embed_code_to_rekai_eu(): void {
		$this->stub_options( array( 'rekai_embed_code' => 'https://static.rekai.fi/1234abcd.js' ) );
		Functions\expect( 'update_option' )->once()->with( 'rekai_embed_code', 'https://static.rekai.eu/1234abcd.js' );

		migrate_embed_code_domain();
	}

	public static function untouched_embed_codes(): array {
		return array(
			'rekai.se'  => array( 'https://static.rekai.se/1234abcd.js' ),
			'rekai.eu'  => array( 'https://static.rekai.eu/1234abcd.js' ),
			'lookalike' => array( 'https://static.rekai.fish/1234abcd.js' ),
			'empty'     => array( '' ),
		);
	}

	#[DataProvider( 'untouched_embed_codes' )]
	public function test_migration_leaves_other_embed_codes_alone( string $embed_code ): void {
		$this->stub_options( array( 'rekai_embed_code' => $embed_code ) );
		Functions\expect( 'update_option' )->never();

		migrate_embed_code_domain();
	}

	public function test_sanitize_nrofhits_keeps_the_number_between_1_and_100(): void {
		$page = $this->options_page();

		self::assertSame( 1, $page->sanitize_nrofhits( '0' ) );
		self::assertSame( 1, $page->sanitize_nrofhits( '-5' ) );
		self::assertSame( 25, $page->sanitize_nrofhits( '25' ) );
		self::assertSame( 100, $page->sanitize_nrofhits( '1000' ) );
		self::assertSame( 1, $page->sanitize_nrofhits( 'abc' ) );
	}
}
