<?php
/**
 * Tests for includes/shortcode.php.
 *
 * @package Rekai
 */

namespace Rekai\Tests\Includes;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Rekai\Tests\TestCase;

use function Rekai\normalize_shortcode_atts;
use function Rekai\prediction;
use function Rekai\qna;

/**
 * Runs every test in its own process, since the RekaiMain singleton (reached via the
 * attribute helpers) is process-lifetime state.
 */
#[RunTestsInSeparateProcesses]
final class ShortcodeTest extends TestCase {

	/**
	 * Loads the shortcode file, which registers its shortcodes on include.
	 */
	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'add_shortcode' )->justReturn( true );
		require_once dirname( __DIR__, 2 ) . '/includes/shortcode.php';

		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'esc_attr' )->alias( static fn( $text ) => htmlspecialchars( (string) $text, ENT_QUOTES ) );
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

	public function test_normalize_shortcode_atts_handles_the_empty_string_wordpress_passes_without_attributes(): void {
		self::assertSame( array(), normalize_shortcode_atts( '' ) );
	}

	public function test_normalize_shortcode_atts_restores_camel_case_and_converts_booleans(): void {
		// WordPress lowercases shortcode attribute names before passing them on.
		$atts = normalize_shortcode_atts(
			array(
				'nrofhits'   => '5',
				'showheader' => 'false',
				'showlangs'  => 'true',
				'subtree'    => '1,2',
				'unknown'    => 'kept',
				0            => 'valueless',
			)
		);

		self::assertSame(
			array(
				'nrOfHits'   => '5',
				'showHeader' => false,
				'showLangs'  => true,
				'subTree'    => '1,2',
				'unknown'    => 'kept',
			),
			$atts
		);
	}

	public function test_prediction_without_attributes_renders_instead_of_crashing(): void {
		$this->stub_options( array() );

		self::assertSame( '<div class="rek-prediction" ></div>', prediction( '' ) );
	}

	public function test_prediction_passes_lowercased_attributes_through(): void {
		$this->stub_options( array() );

		$html = prediction(
			array(
				'nrofhits'    => '5',
				'renderstyle' => 'pills',
			)
		);

		self::assertStringContainsString( 'data-nrofhits="5"', $html );
		self::assertStringContainsString( 'data-renderstyle="pills"', $html );
	}

	public function test_qna_without_attributes_renders_client_side_instead_of_crashing(): void {
		$this->stub_options( array( 'rekai_qna_render_mode' => 'client' ) );

		self::assertStringContainsString( 'data-entitytype="rekai-qna"', qna( '' ) );
	}

	public function test_qna_server_mode_renders_an_empty_block_when_rekai_is_disabled(): void {
		$this->stub_options( array( 'rekai_qna_render_mode' => 'server' ) );
		Functions\when( 'get_the_ID' )->justReturn( 1 );
		Functions\expect( 'wp_remote_get' )->never();

		self::assertSame( '<div class="rek-prediction--ssr"></div>', qna( '' ) );
	}

	public function test_qna_render_mode_can_be_overridden_per_shortcode(): void {
		// The site-wide setting says server, but the shortcode asks for client-side rendering.
		$this->stub_options( array( 'rekai_qna_render_mode' => 'server' ) );
		Functions\expect( 'wp_remote_get' )->never();

		self::assertStringContainsString( 'class="rek-prediction"', qna( array( 'qnarendermode' => 'client' ) ) );
	}
}
