<?php
/**
 * Permalink Cleanup Feature
 *
 * @package multisyde
 */

declare(strict_types=1);

namespace Syde\MultiSyde\Modules\PermalinkCleanup;

use Syde\MultiSyde\LoadableFeature;

/**
 * Feature Class PermalinkCleanup
 */
final class Feature implements LoadableFeature {

	/**
	 * Adds functionality to their respective hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'sanitize_option_permalink_structure', array( __CLASS__, 'remove_blog_prefix' ) );
		add_filter( 'option_permalink_structure', array( __CLASS__, 'remove_blog_prefix' ) );

		self::sync_rewrite();
	}

	/**
	 * Lets the rewrite object use the cleaned permalink structure.
	 *
	 * Modules load on `init`, but WordPress builds `$wp_rewrite` earlier in
	 * wp-settings.php. Without this, WP_Rewrite keeps the structure with
	 * /blog, so rewrite rules expect /blog while get_permalink() and every
	 * link built from it leave it out, and those links end in a 404.
	 *
	 * WP_Rewrite::init() also empties the extra rules, the non-WP rules and
	 * the endpoints, which plugins may have added before this module loaded.
	 * They are kept.
	 *
	 * @return void
	 */
	public static function sync_rewrite(): void {
		global $wp_rewrite;

		if ( ! $wp_rewrite instanceof \WP_Rewrite ) {
			return;
		}

		if ( get_option( 'permalink_structure' ) === $wp_rewrite->permalink_structure ) {
			return;
		}

		$extra_rules  = $wp_rewrite->extra_rules;
		$non_wp_rules = $wp_rewrite->non_wp_rules;
		$endpoints    = $wp_rewrite->endpoints;

		$wp_rewrite->init();

		$wp_rewrite->extra_rules  = $extra_rules;
		$wp_rewrite->non_wp_rules = $non_wp_rules;
		$wp_rewrite->endpoints    = $endpoints;
	}

	/**
	 * Remove /blog prefix from the permalink structure on the main site.
	 *
	 * In WordPress multisite installations, the main site often has /blog
	 * prepended to post permalinks. This function strips that prefix while
	 * leaving other sites untouched.
	 *
	 * @param string $value The permalink structure pattern (e.g., '/blog/%postname%').
	 *
	 * @return string The modified permalink structure with /blog removed,
	 *                or the original value if conditions aren't met.
	 */
	public static function remove_blog_prefix( string $value ): string {
		if ( ! is_multisite() || ! is_main_site() || empty( $value ) ) {
			return $value;
		}

		if ( str_starts_with( $value, '/blog/' ) ) {
			return substr( $value, 5 );
		}

		if ( '/blog' === $value ) {
			return '';
		}

		return $value;
	}
}
