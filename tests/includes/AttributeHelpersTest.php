<?php
/**
 * Tests for includes/attribute-helpers.php.
 *
 * @package Rekai
 */

namespace Rekai\Tests\Includes;

use Brain\Monkey\Functions;
use Rekai\Tests\TestCase;

use function Rekai\generate_subtree;
use function Rekai\handle_extra_attributes;

/**
 * Tests for the block attribute helpers.
 */
final class AttributeHelpersTest extends TestCase {

	public function test_extra_attributes_are_added_and_names_lowercased(): void {
		$attributes = array();
		handle_extra_attributes( 'data-Foo="bar" aria-label="Related"', $attributes );

		self::assertSame(
			array(
				'data-foo'   => 'bar',
				'aria-label' => 'Related',
			),
			$attributes
		);
	}

	public function test_extra_attributes_skip_event_handlers_resources_and_credentials(): void {
		$attributes = array();
		handle_extra_attributes(
			'onclick="x" OnLoad="x" style="x" HREF="x" src="x" data-srek="x" Data-ProjectId="x"',
			$attributes
		);

		self::assertSame( array(), $attributes );
	}

	public function test_extra_class_is_appended_instead_of_replacing_the_plugin_class(): void {
		$attributes = array( 'class' => 'rek-prediction' );
		handle_extra_attributes( 'class="my-class"', $attributes );

		self::assertSame( 'rek-prediction my-class', $attributes['class'] );
	}

	public function test_extra_subtree_is_appended(): void {
		$attributes = array( 'data-subtree' => '^/news/' );
		handle_extra_attributes( 'data-subtree="^/blog/"', $attributes );

		self::assertSame( '^/news/,^/blog/', $attributes['data-subtree'] );
	}

	public function test_extra_attribute_values_are_left_for_the_caller_to_escape(): void {
		// get_block_wrapper_attributes() escapes values; escaping here too would print
		// "&amp;amp;" for "&".
		$attributes = array();
		handle_extra_attributes( 'data-title="Q&A"', $attributes );

		self::assertSame( 'Q&A', $attributes['data-title'] );
	}

	public function test_generate_subtree_converts_ids_to_anchored_paths(): void {
		Functions\when( 'get_permalink' )->alias(
			static fn( $id ) => 42 === $id ? 'https://example.com/fi/news/' : false
		);

		self::assertSame( '^/fi/news/', generate_subtree( array( 42 ) ) );
		self::assertSame( '^/fi/news/', generate_subtree( ' 42 ' ) );
	}

	public function test_generate_subtree_skips_ids_without_a_permalink(): void {
		Functions\when( 'get_permalink' )->alias(
			static fn( $id ) => 42 === $id ? 'https://example.com/fi/news/' : false
		);

		self::assertSame( '^/fi/news/', generate_subtree( '42,999' ) );
	}

	public function test_generate_subtree_never_uses_the_current_post_for_id_zero(): void {
		Functions\expect( 'get_permalink' )->never();

		self::assertSame( '', generate_subtree( array( 0 ) ) );
	}

	public function test_generate_subtree_passes_archive_paths_through(): void {
		Functions\expect( 'get_permalink' )->never();

		self::assertSame( '/news/', generate_subtree( array( '/news/' ) ) );
	}
}
