<?php
/**
 * Base test case wiring up Brain Monkey's WordPress function stubs.
 *
 * @package Rekai
 */

namespace Rekai\Tests;

use Brain\Monkey;
use PHPUnit\Framework\TestCase as PHPUnitTestCase;

/**
 * Base test case for all unit tests in this suite.
 */
abstract class TestCase extends PHPUnitTestCase {

	/**
	 * Sets up Brain Monkey before each test.
	 */
	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	/**
	 * Tears down Brain Monkey after each test.
	 */
	protected function tearDown(): void {
		// Count Mockery expectations (e.g. expect( 'update_option' )->never()) as assertions,
		// so tests that only check calls aren't reported as risky.
		$this->addToAssertionCount( \Mockery::getContainer()->mockery_getExpectationCount() );
		Monkey\tearDown();
		parent::tearDown();
	}
}
