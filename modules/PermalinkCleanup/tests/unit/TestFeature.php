<?php
/**
 * PermalinkCleanup Tests
 *
 * @package multisyde-unit-tests
 */

declare( strict_types=1 );

namespace Syde\MultiSyde\Modules\PermalinkCleanup\tests\unit;

use Brain\Monkey\Functions;
use Brain\Monkey\Filters;
use Syde\MultiSyde\Modules\PermalinkCleanup\Feature;
use Syde\MultiSydeUnitTests\UnitTestCase;

/**
 * Test the PermalinkCleanup class.
 */
final class TestFeature extends UnitTestCase {


	/**
	 * Test that init registers the correct filters.
	 *
	 * @covers Feature::init
	 *
	 * @return void
	 */
	public function test_registers_filters(): void {
		Filters\expectAdded( 'sanitize_option_permalink_structure' )
			->with( array( Feature::class, 'remove_blog_prefix' ) )
			->once();
		Filters\expectAdded( 'option_permalink_structure' )
			->with( array( Feature::class, 'remove_blog_prefix' ) )
			->once();

		Feature::init();
	}

	/**
	 * Restores the global rewrite object.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['wp_rewrite'] );

		parent::tearDown();
	}

	/**
	 * A rewrite object as WordPress builds it before the module loads.
	 *
	 * @param string $structure The permalink structure it read.
	 *
	 * @return \Mockery\MockInterface&\WP_Rewrite
	 */
	private function rewrite( string $structure ) {
		$rewrite                      = \Mockery::mock( \WP_Rewrite::class );
		$rewrite->permalink_structure = $structure;
		$rewrite->extra_rules         = array( 'shop/?$' => 'index.php?shop=1' );
		$rewrite->non_wp_rules        = array( 'feed.xml$' => 'feed.php' );
		$rewrite->endpoints           = array( array( 1, 'orders', 'orders' ) );

		return $rewrite;
	}

	/**
	 * Test that the rewrite object picks up the structure without /blog.
	 *
	 * @covers Feature::sync_rewrite
	 *
	 * @return void
	 */
	public function test_sync_rewrite_reinitialises_with_cleaned_structure(): void {
		$rewrite = $this->rewrite( '/blog/%postname%/' );
		$rewrite->shouldReceive( 'init' )->once()->andReturnUsing(
			static function () use ( $rewrite ): void {
				$rewrite->permalink_structure = '/%postname%/';
				$rewrite->extra_rules         = array();
				$rewrite->non_wp_rules        = array();
				$rewrite->endpoints           = array();
			}
		);

		$GLOBALS['wp_rewrite'] = $rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- stands in for the object WordPress builds.
		Functions\when( 'get_option' )->justReturn( '/%postname%/' );

		Feature::sync_rewrite();

		$this->assertSame( '/%postname%/', $rewrite->permalink_structure );
		$this->assertSame( array( 'shop/?$' => 'index.php?shop=1' ), $rewrite->extra_rules );
		$this->assertSame( array( 'feed.xml$' => 'feed.php' ), $rewrite->non_wp_rules );
		$this->assertSame( array( array( 1, 'orders', 'orders' ) ), $rewrite->endpoints );
	}

	/**
	 * Test that nothing happens when the structures already match.
	 *
	 * @covers Feature::sync_rewrite
	 *
	 * @return void
	 */
	public function test_sync_rewrite_skips_matching_structure(): void {
		$rewrite = $this->rewrite( '/%postname%/' );
		$rewrite->shouldNotReceive( 'init' );

		$GLOBALS['wp_rewrite'] = $rewrite; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- stands in for the object WordPress builds.
		Functions\when( 'get_option' )->justReturn( '/%postname%/' );

		Feature::sync_rewrite();

		$this->assertSame( '/%postname%/', $rewrite->permalink_structure );
	}

	/**
	 * Test that nothing happens before WordPress builds the rewrite object.
	 *
	 * @covers Feature::sync_rewrite
	 *
	 * @return void
	 */
	public function test_sync_rewrite_without_rewrite_object(): void {
		unset( $GLOBALS['wp_rewrite'] );
		Functions\expect( 'get_option' )->never();

		Feature::sync_rewrite();

		$this->assertNull( $GLOBALS['wp_rewrite'] ?? null );
	}

	/**
	 * Test that /blog prefix is removed on main site in multisite.
	 *
	 * @covers Feature::remove_blog_prefix
	 *
	 * @return void
	 */
	public function test_removes_blog_prefix_on_main_site(): void {
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'is_main_site' )->justReturn( true );

		$result = Feature::remove_blog_prefix( '/blog/%postname%/' );

		$this->assertSame( '/%postname%/', $result );
	}

	/**
	 * Test that /blog prefix is removed with various permalink structures.
	 *
	 * @covers Feature::remove_blog_prefix
	 * @dataProvider blog_prefix_permalink_provider
	 *
	 * @param string $input    The input permalink structure.
	 * @param string $expected The expected output.
	 *
	 * @return void
	 */
	public function test_removes_blog_prefix_various_structures(
		string $input,
		string $expected
	): void {
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'is_main_site' )->justReturn( true );

		$result = Feature::remove_blog_prefix( $input );

		$this->assertSame( $expected, $result );
	}

	/**
	 * Data provider for various permalink structures with /blog prefix.
	 *
	 * @return array<string, array<string, string>>
	 */
	public function blog_prefix_permalink_provider(): array {
		return array(
			'simple postname'           => array(
				'input'    => '/blog/%postname%/',
				'expected' => '/%postname%/',
			),
			'year month postname'       => array(
				'input'    => '/blog/%year%/%monthnum%/%postname%/',
				'expected' => '/%year%/%monthnum%/%postname%/',
			),
			'category postname'         => array(
				'input'    => '/blog/%category%/%postname%/',
				'expected' => '/%category%/%postname%/',
			),
			'just /blog'                => array(
				'input'    => '/blog',
				'expected' => '',
			),
			'/blog with trailing slash' => array(
				'input'    => '/blog/',
				'expected' => '/',
			),
			'numeric structure'         => array(
				'input'    => '/blog/%year%/%monthnum%/%day%/%postname%/',
				'expected' => '/%year%/%monthnum%/%day%/%postname%/',
			),
		);
	}

	/**
	 * Test that value is unchanged when not on multisite.
	 *
	 * @covers Feature::remove_blog_prefix
	 *
	 * @return void
	 */
	public function test_does_not_remove_prefix_when_not_multisite(): void {
		Functions\when( 'is_multisite' )->justReturn( false );
		Functions\when( 'is_main_site' )->justReturn( true );

		$result = Feature::remove_blog_prefix( '/blog/%postname%/' );

		$this->assertSame( '/blog/%postname%/', $result );
	}

	/**
	 * Test that value is unchanged when not on main site.
	 *
	 * @covers Feature::remove_blog_prefix
	 *
	 * @return void
	 */
	public function test_does_not_remove_prefix_when_not_main_site(): void {
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'is_main_site' )->justReturn( false );

		$result = Feature::remove_blog_prefix( '/blog/%postname%/' );

		$this->assertSame( '/blog/%postname%/', $result );
	}

	/**
	 * Test that value is unchanged when both conditions are false.
	 *
	 * @covers Feature::remove_blog_prefix
	 *
	 * @return void
	 */
	public function test_does_not_remove_prefix_when_neither_condition_met(): void {
		Functions\when( 'is_multisite' )->justReturn( false );
		Functions\when( 'is_main_site' )->justReturn( false );

		$result = Feature::remove_blog_prefix( '/blog/%postname%/' );

		$this->assertSame( '/blog/%postname%/', $result );
	}

	/**
	 * Test that empty string is handled correctly.
	 *
	 * @covers Feature::remove_blog_prefix
	 *
	 * @return void
	 */
	public function test_handles_empty_string(): void {
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'is_main_site' )->justReturn( true );

		$result = Feature::remove_blog_prefix( '' );

		$this->assertSame( '', $result );
	}

	/**
	 * Test that permalink without /blog prefix is unchanged.
	 *
	 * @covers Feature::remove_blog_prefix
	 *
	 * @return void
	 */
	public function test_does_not_modify_permalink_without_blog_prefix(): void {
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'is_main_site' )->justReturn( true );

		$result = Feature::remove_blog_prefix( '/%year%/%monthnum%/%postname%/' );

		$this->assertSame( '/%year%/%monthnum%/%postname%/', $result );
	}

	/**
	 * Test that /blog in the middle of structure is not removed.
	 *
	 * @covers Feature::remove_blog_prefix
	 *
	 * @return void
	 */
	public function test_does_not_remove_blog_from_middle_of_structure(): void {
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'is_main_site' )->justReturn( true );

		$result = Feature::remove_blog_prefix( '/%category%/blog/%postname%/' );

		$this->assertSame( '/%category%/blog/%postname%/', $result );
	}

	/**
	 * Test that similar prefixes are not affected.
	 *
	 * @covers Feature::remove_blog_prefix
	 *
	 * @return void
	 */
	public function test_does_not_remove_similar_prefixes(): void {
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'is_main_site' )->justReturn( true );

		$result = Feature::remove_blog_prefix( '/blogger/%postname%/' );

		$this->assertSame( '/blogger/%postname%/', $result );
	}
}
