<?php
/**
 * Tests for includes/ssr.php.
 *
 * @package Rekai
 */

namespace Rekai\Tests\Includes;

use Brain\Monkey\Functions;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Rekai\Tests\TestCase;

use function Rekai\build_predict_query_args;
use function Rekai\fetch_qna_predictions;
use function Rekai\fetch_qna_ssr_html;
use function Rekai\get_current_page_subtree;
use function Rekai\get_qna_ssr_json_ld;
use function Rekai\get_qna_ssr_css;
use function Rekai\render_qna_ssr_markup;
use function Rekai\resolve_qna_render_mode;

/**
 * Runs every test in its own process: the RekaiMain singleton reached via
 * build_predict_query_args() and fetch_qna_ssr_html() is process-lifetime state that must
 * start fresh per test, not just per Brain Monkey setUp()/tearDown() cycle.
 */
#[RunTestsInSeparateProcesses]
final class SsrTest extends TestCase {

	/**
	 * Stubs get_option() to return values from the given map, falling back to the
	 * caller-supplied $default (mirroring get_option()'s own signature) otherwise.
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

	public function test_resolve_qna_render_mode_returns_explicit_override_without_reading_option(): void {
		// No get_option stub registered at all: if the option were read despite the explicit
		// override, Brain Monkey would fail the test with an unexpected-call error.
		self::assertSame( 'server', resolve_qna_render_mode( 'server' ) );
		self::assertSame( 'client', resolve_qna_render_mode( 'client' ) );
	}

	public function test_resolve_qna_render_mode_falls_back_to_the_global_option(): void {
		$this->stub_options( array( 'rekai_qna_render_mode' => 'client' ) );
		self::assertSame( 'client', resolve_qna_render_mode( 'default' ) );
	}

	public function test_resolve_qna_render_mode_defaults_to_server_when_option_unset(): void {
		$this->stub_options( array() );
		self::assertSame( 'server', resolve_qna_render_mode( 'default' ) );
	}

	public function test_resolve_qna_render_mode_treats_any_non_server_non_client_override_as_default(): void {
		$this->stub_options( array( 'rekai_qna_render_mode' => 'client' ) );
		self::assertSame( 'client', resolve_qna_render_mode( 'bogus' ) );
	}

	public function test_get_current_page_subtree_returns_empty_string_for_missing_post_id(): void {
		self::assertSame( '', get_current_page_subtree( 0 ) );
	}

	public function test_get_current_page_subtree_returns_empty_string_when_permalink_unavailable(): void {
		Functions\when( 'get_permalink' )->justReturn( '' );
		self::assertSame( '', get_current_page_subtree( 42 ) );
	}

	public function test_get_current_page_subtree_builds_an_anchored_exact_match_path(): void {
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/fi/case/case-pakopeli/' );
		self::assertSame( '^/fi/case/case-pakopeli/$', get_current_page_subtree( 42 ) );
	}

	public function test_get_current_page_subtree_handles_a_permalink_without_a_trailing_slash(): void {
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/fi/case/case-pakopeli' );
		self::assertSame( '^/fi/case/case-pakopeli/$', get_current_page_subtree( 42 ) );
	}

	public function test_get_qna_ssr_json_ld_builds_a_valid_faqpage_schema(): void {
		$this->stub_wp_json_encode();

		$html = get_qna_ssr_json_ld(
			array(
				array(
					'question' => 'What is Grand One?',
					'answer'   => 'A competition.',
				),
			)
		);

		self::assertStringStartsWith( '<script type="application/ld+json">', $html );
		self::assertStringEndsWith( '</script>', $html );

		$json = trim( str_replace( array( '<script type="application/ld+json">', '</script>' ), '', $html ) );
		$data = json_decode( $json, true );

		self::assertSame( 'https://schema.org', $data['@context'] );
		self::assertSame( 'FAQPage', $data['@type'] );
		self::assertSame( 'Question', $data['mainEntity'][0]['@type'] );
		self::assertSame( 'What is Grand One?', $data['mainEntity'][0]['name'] );
		self::assertSame( 'Answer', $data['mainEntity'][0]['acceptedAnswer']['@type'] );
		self::assertSame( 'A competition.', $data['mainEntity'][0]['acceptedAnswer']['text'] );
	}

	public function test_get_qna_ssr_json_ld_cannot_break_out_of_the_script_tag(): void {
		$this->stub_wp_json_encode();

		$question = 'Can you inject </script><script>alert(1)</script> here?';
		$answer   = 'Or <!--<script> to stop the tag closing? & more';
		$html     = get_qna_ssr_json_ld(
			array(
				array(
					'question' => $question,
					'answer'   => $answer,
				),
			)
		);

		$json = substr( $html, strlen( '<script type="application/ld+json">' ), -strlen( '</script>' ) );

		// No "<" or ">" at all inside the tag, so neither "</script>" nor "<!--" can appear.
		self::assertStringNotContainsString( '<', $json );
		self::assertStringNotContainsString( '>', $json );

		// The structured data itself is unchanged once decoded.
		$data = json_decode( $json, true );
		self::assertSame( $question, $data['mainEntity'][0]['name'] );
		self::assertSame( $answer, $data['mainEntity'][0]['acceptedAnswer']['text'] );
	}

	public function test_render_qna_ssr_markup_escapes_question_and_answer_text(): void {
		$this->stub_wp_json_encode();
		$this->stub_style_functions();
		Functions\when( 'esc_html' )->alias(
			static fn( $text ) => htmlspecialchars( (string) $text, ENT_QUOTES )
		);

		$html = render_qna_ssr_markup(
			array(
				array(
					'question' => 'Is <b>this</b> safe?',
					'answer'   => 'Yes, <script>alert(1)</script> is escaped.',
				),
			)
		);

		self::assertStringContainsString( 'Is &lt;b&gt;this&lt;/b&gt; safe?', $html );
		self::assertStringContainsString( '&lt;script&gt;alert(1)&lt;/script&gt;', $html );
		self::assertStringNotContainsString( '<script>alert(1)</script>', $html );
	}

	public function test_render_qna_ssr_markup_skips_predictions_missing_a_question_or_answer(): void {
		$this->stub_wp_json_encode();
		$this->stub_style_functions();
		Functions\when( 'esc_html' )->alias( static fn( $text ) => htmlspecialchars( (string) $text, ENT_QUOTES ) );

		$html = render_qna_ssr_markup(
			array(
				array( 'question' => 'Only a question' ),
				array( 'answer' => 'Only an answer' ),
				array(
					'question' => 'A complete one',
					'answer'   => 'With an answer',
				),
			)
		);

		self::assertSame( 1, substr_count( $html, '<details class="rekai-qna-ssr-item">' ) );
		self::assertStringContainsString( 'A complete one', $html );
	}

	public function test_render_qna_ssr_markup_returns_empty_string_when_nothing_survives_filtering(): void {
		self::assertSame( '', render_qna_ssr_markup( array( array( 'question' => 'Only a question' ) ) ) );
		self::assertSame( '', render_qna_ssr_markup( array() ) );
	}

	public function test_render_qna_ssr_markup_enqueues_the_style_instead_of_printing_it_inline(): void {
		$this->stub_wp_json_encode();
		Functions\when( 'esc_html' )->alias( static fn( $text ) => htmlspecialchars( (string) $text, ENT_QUOTES ) );
		Functions\when( 'wp_style_is' )->justReturn( false );
		Functions\expect( 'wp_register_style' )->once()->with( 'rekai-qna-ssr', false, array(), REKAI_PLUGIN_VERSION );
		Functions\expect( 'wp_add_inline_style' )->once()->with( 'rekai-qna-ssr', get_qna_ssr_css() );
		Functions\expect( 'wp_enqueue_style' )->twice()->with( 'rekai-qna-ssr' );

		$predictions = array(
			array(
				'question' => 'Q',
				'answer'   => 'A',
			),
		);
		$first       = render_qna_ssr_markup( $predictions );

		// Once registered, a second render (e.g. after an earlier, discarded render) must
		// enqueue again without re-registering.
		Functions\when( 'wp_style_is' )->justReturn( true );
		$second = render_qna_ssr_markup( $predictions );

		self::assertStringNotContainsString( '<style', $first );
		self::assertSame( $first, $second );
	}

	public function test_build_predict_query_args_uses_p_not_projectid_and_defaults_to_a_page_scoped_subtree(): void {
		// unranked=true always returns zero predictions without a subtree (confirmed against
		// the live API), so the default ("all") pathOption must still fall back to scoping to
		// the current page - it's not optional the way it is client-side.
		$this->stub_options(
			array(
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			)
		);
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/fi/grand-one-2024/' );

		$args = build_predict_query_args( array( 'blockType' => 'qna' ), 1 );

		self::assertSame( '14231580', $args['p'] );
		self::assertSame( 'a-secret', $args['secret'] );
		self::assertArrayNotHasKey( 'projectid', $args );
		self::assertSame( 'true', $args['unranked'] );
		self::assertSame( '^/fi/grand-one-2024/$', $args['subtree'] );
		self::assertSame( 'rekai-qna', $args['entitytype'] );
	}

	public function test_build_predict_query_args_falls_back_to_current_page_when_subtree_option_is_empty(): void {
		// pathOption "subTree" with an empty subTree list is a possible but incomplete config
		// (nothing selected yet) - handle_path_options() sets no subtree param at all in that
		// case, so this must still fall back rather than send unranked=true with nothing.
		$this->stub_options(
			array(
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			)
		);
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/fi/grand-one-2024/' );

		$args = build_predict_query_args(
			array(
				'blockType'  => 'qna',
				'pathOption' => 'subTree',
				'subTree'    => array(),
			),
			1
		);

		self::assertSame( '^/fi/grand-one-2024/$', $args['subtree'] );
	}

	public function test_build_predict_query_args_honors_an_explicit_subtree_override(): void {
		$this->stub_options(
			array(
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			)
		);
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/other-page/' );

		$args = build_predict_query_args(
			array(
				'blockType'  => 'qna',
				'pathOption' => 'subTree',
				'subTree'    => array( 42 ),
			),
			1
		);

		self::assertSame( '^/other-page/', $args['subtree'] );
	}

	public function test_build_predict_query_args_adds_current_page_subtree_for_root_path(): void {
		// userootpath tells the API to compute the root path relative to the current page - the
		// client-side script infers "current page" from the browser's URL, but SSR has nothing
		// equivalent, so the current page must be supplied explicitly via subtree.
		$this->stub_options(
			array(
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			)
		);
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/fi/grand-one-2024/' );

		$args = build_predict_query_args(
			array(
				'blockType'  => 'qna',
				'pathOption' => 'rootPath',
			),
			1
		);

		self::assertSame( 'true', $args['userootpath'] );
		self::assertSame( '^/fi/grand-one-2024/$', $args['subtree'] );
	}

	public function test_build_predict_query_args_adds_current_page_subtree_for_root_path_level(): void {
		$this->stub_options(
			array(
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			)
		);
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/fi/grand-one-2024/' );

		$args = build_predict_query_args(
			array(
				'blockType'     => 'qna',
				'pathOption'    => 'rootPathLevel',
				'rootPathLevel' => 2,
			),
			1
		);

		self::assertSame( 'true', $args['userootpath'] );
		self::assertSame( 2, $args['rootpathlevel'] );
		self::assertSame( '^/fi/grand-one-2024/$', $args['subtree'] );
	}

	public function test_fetch_qna_predictions_returns_null_when_credentials_are_missing(): void {
		$this->stub_options( array() );
		self::assertNull( fetch_qna_predictions( 1, array( 'blockType' => 'qna' ) ) );
	}

	public function test_fetch_qna_predictions_returns_predictions_on_a_successful_response(): void {
		$this->stub_options(
			array(
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			)
		);
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/fi/grand-one-2024/' );
		Functions\when( 'add_query_arg' )->alias(
			static fn( $args, $url ) => $url . '?' . http_build_query( $args )
		);
		$this->stub_wp_json_encode();
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\expect( 'set_transient' )->once();
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->justReturn(
			wp_json_encode( array( 'predictions' => array( array( 'question' => 'Q', 'answer' => 'A' ) ) ) )
		);
		Functions\when( 'wp_remote_get' )->justReturn( array() );

		$predictions = fetch_qna_predictions( 1, array( 'blockType' => 'qna' ) );

		self::assertSame( array( array( 'question' => 'Q', 'answer' => 'A' ) ), $predictions );
	}

	public function test_fetch_qna_predictions_returns_a_cached_result_without_a_new_request(): void {
		$this->stub_options(
			array(
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			)
		);
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/fi/grand-one-2024/' );
		$this->stub_wp_json_encode();
		Functions\when( 'get_transient' )->justReturn( array( array( 'question' => 'Cached', 'answer' => 'A' ) ) );
		Functions\expect( 'wp_remote_get' )->never();

		$predictions = fetch_qna_predictions( 1, array( 'blockType' => 'qna' ) );

		self::assertSame( array( array( 'question' => 'Cached', 'answer' => 'A' ) ), $predictions );
	}

	/**
	 * Returns the transient key fetch_qna_predictions() reads for the given settings.
	 *
	 * @param array  $options   Map of option name to value.
	 * @param string $permalink The page's permalink.
	 */
	private function cache_key_for( array $options, string $permalink ): string {
		$this->stub_options( $options );
		Functions\when( 'get_permalink' )->justReturn( $permalink );

		$key = '';
		Functions\when( 'get_transient' )->alias(
			static function ( $name ) use ( &$key ) {
				$key = $name;
				return array( array( 'question' => 'Q', 'answer' => 'A' ) );
			}
		);
		fetch_qna_predictions( 1, array( 'blockType' => 'qna' ) );

		return $key;
	}

	public function test_fetch_qna_predictions_cache_key_follows_the_request_but_not_the_secret(): void {
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'add_action' )->justReturn( true );
		$this->stub_wp_json_encode();

		$options = array(
			'rekai_project_id' => '14231580',
			'rekai_secret_key' => 'a-secret',
		);
		$page    = 'https://example.com/fi/grand-one-2024/';
		$base    = $this->cache_key_for( $options, $page );

		self::assertStringStartsWith( 'rekai_qna_ssr_1_', $base );
		self::assertNotSame( $base, $this->cache_key_for( array( 'rekai_project_id' => '999' ) + $options, $page ) );
		self::assertNotSame( $base, $this->cache_key_for( $options, 'https://example.com/fi/renamed-page/' ) );
		self::assertSame( $base, $this->cache_key_for( array( 'rekai_secret_key' => 'rotated' ) + $options, $page ) );
	}

	public function test_fetch_qna_predictions_returns_null_and_negative_caches_on_a_network_error(): void {
		$this->stub_options(
			array(
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			)
		);
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/fi/grand-one-2024/' );
		Functions\when( 'add_query_arg' )->alias( static fn( $args, $url ) => $url . '?' . http_build_query( $args ) );
		$this->stub_wp_json_encode();
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'is_wp_error' )->justReturn( true );
		Functions\when( 'wp_remote_get' )->justReturn( array() );
		Functions\expect( 'set_transient' )->once()->with(
			\Mockery::any(),
			array(),
			\Mockery::any()
		);

		self::assertNull( fetch_qna_predictions( 1, array( 'blockType' => 'qna' ) ) );
	}

	public function test_fetch_qna_predictions_uses_a_different_cache_key_when_mock_data_is_toggled(): void {
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/fi/grand-one-2024/' );
		Functions\when( 'add_query_arg' )->alias( static fn( $args, $url ) => $url . '?' . http_build_query( $args ) );
		$this->stub_wp_json_encode();
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->justReturn(
			wp_json_encode( array( 'predictions' => array( array( 'question' => 'Q', 'answer' => 'A' ) ) ) )
		);
		Functions\when( 'wp_remote_get' )->justReturn( array() );

		$seen_keys = array();
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'set_transient' )->alias(
			static function ( $key ) use ( &$seen_keys ) {
				$seen_keys[] = $key;
			}
		);

		$this->stub_options(
			array(
				'rekai_project_id'   => '14231580',
				'rekai_secret_key'   => 'a-secret',
				'rekai_use_mock_data' => '',
			)
		);
		fetch_qna_predictions( 1, array( 'blockType' => 'qna' ) );

		$this->stub_options(
			array(
				'rekai_project_id'   => '14231580',
				'rekai_secret_key'   => 'a-secret',
				'rekai_use_mock_data' => '1',
			)
		);
		fetch_qna_predictions( 1, array( 'blockType' => 'qna' ) );

		self::assertCount( 2, $seen_keys );
		self::assertNotSame( $seen_keys[0], $seen_keys[1] );
	}

	public function test_fetch_qna_ssr_html_returns_null_when_there_are_no_predictions_to_render(): void {
		$this->stub_options( array() );
		self::assertNull( fetch_qna_ssr_html( 1, array( 'blockType' => 'qna' ) ) );
	}

	public function test_fetch_qna_ssr_html_does_not_fetch_when_rekai_is_disabled(): void {
		$this->stub_options(
			array(
				'rekai_is_enabled' => '',
				'rekai_embed_code' => 'https://static.rekai.se/abcd1234.js',
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			)
		);
		Functions\when( 'add_action' )->justReturn( true );
		Functions\expect( 'get_transient' )->never();
		Functions\expect( 'wp_remote_get' )->never();

		self::assertNull( fetch_qna_ssr_html( 1, array( 'blockType' => 'qna' ) ) );
	}

	public function test_fetch_qna_ssr_html_renders_when_rekai_is_enabled(): void {
		$this->stub_options(
			array(
				'rekai_is_enabled' => '1',
				'rekai_embed_code' => 'https://static.rekai.se/abcd1234.js',
				'rekai_project_id' => '14231580',
				'rekai_secret_key' => 'a-secret',
			)
		);
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'wp_get_environment_type' )->justReturn( 'production' );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\when( 'esc_html' )->alias( static fn( $text ) => htmlspecialchars( (string) $text, ENT_QUOTES ) );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.com/fi/grand-one-2024/' );
		$this->stub_wp_json_encode();
		$this->stub_style_functions();
		Functions\when( 'get_transient' )->justReturn(
			array(
				array(
					'question' => 'Q',
					'answer'   => 'A',
				),
			)
		);

		self::assertStringContainsString( 'rekai-qna-ssr-list', (string) fetch_qna_ssr_html( 1, array( 'blockType' => 'qna' ) ) );
	}

	/**
	 * Stubs the WordPress style API used by enqueue_qna_ssr_style().
	 */
	private function stub_style_functions(): void {
		Functions\when( 'wp_style_is' )->justReturn( false );
		Functions\when( 'wp_register_style' )->justReturn( true );
		Functions\when( 'wp_add_inline_style' )->justReturn( true );
		Functions\when( 'wp_enqueue_style' )->justReturn( null );
	}

	/**
	 * Stubs wp_json_encode() to behave like PHP's json_encode(), since the code under test
	 * relies on real default flag behaviour (e.g. slashes staying escaped).
	 */
	private function stub_wp_json_encode(): void {
		Functions\when( 'wp_json_encode' )->alias(
			static fn( $data, $options = 0 ) => json_encode( $data, $options )
		);
	}
}
