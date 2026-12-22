<?php
/**
 * Tests for the autocomplete script and the plugin's filters.
 *
 * @package Rekai
 */

namespace Rekai\Tests\Includes;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Rekai\Scripts\RekaiAutocomplete;
use Rekai\Scripts\RekaiMain;
use Rekai\Tests\TestCase;

use function Rekai\generate_data_attributes_raw;

/**
 * Runs every test in its own process, since the script classes are singletons.
 */
#[RunTestsInSeparateProcesses]
final class AutocompleteTest extends TestCase {

	/**
	 * Filter callbacks by hook name, used by the apply_filters stub.
	 *
	 * @var array<string, callable>
	 */
	private array $filters = array();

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
		Functions\when( 'apply_filters' )->alias(
			fn( $tag, $value, ...$args ) => isset( $this->filters[ $tag ] ) ? ( $this->filters[ $tag ] )( $value, ...$args ) : $value
		);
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

	public function test_the_options_filter_can_add_params(): void {
		$this->filters['rekai_autocomplete_options'] = static function ( array $options, string $selector ): array {
			$options['params']['entitytype'] = 'all';
			$options['params']['selector']   = $selector;
			return $options;
		};

		$script = $this->inline_script();

		self::assertStringContainsString( '"entitytype":"all"', $script );
		self::assertStringContainsString( '"selector":"input[name=s]"', $script );
	}

	public function test_a_broken_options_filter_does_not_break_the_page(): void {
		$this->filters['rekai_autocomplete_options'] = static fn() => null;

		self::assertStringContainsString( '{"params":{"nrofhits":10}}', $this->inline_script() );
	}

	public function test_the_should_load_filter_turns_rekai_off(): void {
		$seen                               = null;
		$this->filters['rekai_should_load'] = static function ( bool $load, $script ) use ( &$seen ): bool {
			$seen = $script;
			return false;
		};

		self::assertFalse( RekaiMain::get_instance()->should_load() );
		self::assertInstanceOf( RekaiMain::class, $seen );
		self::assertSame( '', $this->inline_script() );
	}

	public function test_the_should_load_filter_cannot_turn_a_disabled_plugin_on(): void {
		Functions\when( 'get_option' )->justReturn( false );
		$this->filters['rekai_should_load'] = static fn() => true;

		self::assertFalse( RekaiMain::get_instance()->should_load() );
	}

	public function test_the_data_attributes_filter_can_add_params(): void {
		$this->filters['rekai_data_attributes'] = static function ( array $data, array $attributes ): array {
			$data['entitytype'] = 'all';
			$data['blocktype']  = $attributes['blockType'];
			return $data;
		};

		$data = generate_data_attributes_raw( array( 'blockType' => 'recommendations' ) );

		self::assertSame( 'all', $data['entitytype'] );
		self::assertSame( 'recommendations', $data['blocktype'] );
	}
}
