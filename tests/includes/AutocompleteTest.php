<?php
/**
 * Tests for the autocomplete script.
 *
 * @package Rekai
 */

namespace Rekai\Tests\Includes;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Rekai\Scripts\RekaiAutocomplete;
use Rekai\Tests\TestCase;

/**
 * Runs every test in its own process, since RekaiAutocomplete is a singleton.
 */
#[RunTestsInSeparateProcesses]
final class AutocompleteTest extends TestCase {

	/**
	 * Stubs WordPress for a site with rek.ai and the autocomplete enabled.
	 */
	protected function setUp(): void {
		parent::setUp();
		require_once dirname( __DIR__, 2 ) . '/classes/scripts/class-rekaiautocomplete.php';

		$options = array(
			'rekai_is_enabled'                      => '1',
			'rekai_embed_code'                      => 'https://static.rekai.se/1234abcd.js',
			'rekai_autocomplete_mode'               => 'auto',
			'rekai_autocomplete_automatic_selector' => 'input[name=s]',
			'rekai_autocomplete_navigate_on_click'  => '1',
		);
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'is_user_logged_in' )->justReturn( false );
		Functions\when( 'get_option' )->alias(
			static fn( string $name, $default = false ) => $options[ $name ] ?? $default
		);
		Functions\when( 'esc_js' )->returnArg();
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
	}

	/**
	 * Returns the inline script the autocomplete adds.
	 */
	private function inline_script(): string {
		$script = '';
		Functions\when( 'wp_add_inline_script' )->alias(
			static function ( $handle, $code ) use ( &$script ) {
				$script = $code;
			}
		);
		RekaiAutocomplete::get_instance()->create_inline( 'rekai-autocomplete' );
		return $script;
	}

	public function test_the_inline_script_does_not_rely_on_ready_alone(): void {
		$script = $this->inline_script();

		self::assertStringNotContainsString( '__rekai.ready(function () {', $script );
		self::assertStringContainsString( 'window.__rekai.ready(run)', $script );
		self::assertStringContainsString( 'typeof window.rekai_autocomplete === "function"', $script );
		self::assertStringContainsString( 'rekai_autocomplete(', $script );
		self::assertStringContainsString( 'rekai_autocomplete:selected', $script );
	}
}
