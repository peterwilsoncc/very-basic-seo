<?php
/**
 * Very Basic SEO: the robots index command.
 *
 * The sitemap queries read the set of hidden objects out of a table of the
 * plugin's own, derived from the post and term meta: see
 * `inc/data-store.php`. It is kept in step on every meta write, so a site
 * should never need this. It is here for the times the meta is written where
 * the hooks cannot see it — a direct SQL import, a restored database, a
 * plugin writing with `$wpdb` — and for proving the two agree.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\WPCLI\Robots;

use PWCC\VeryBasicSEO\DataStore;
use WP_CLI;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Register the robots index commands.
 */
function register_commands() {
	WP_CLI::add_command( 'very-basic-seo robots reindex', __NAMESPACE__ . '\\reindex' );
}

/**
 * Rebuild the robots index from the post and term meta.
 *
 * The meta is the source of truth, so this is always safe to run: the table
 * is emptied and filled again from what the meta holds. Nothing the plugin
 * reads a setting from is touched.
 *
 * ## OPTIONS
 *
 * [--dry-run]
 * : Report what the index holds and what the meta says it should, and change
 *   nothing.
 *
 * ## EXAMPLES
 *
 *     # Rebuild the index.
 *     $ wp very-basic-seo robots reindex
 *     Success: Indexed 412 posts and 38 terms.
 *
 *     # Check the index agrees with the meta.
 *     $ wp very-basic-seo robots reindex --dry-run
 *     Success: The index holds 450 rows; the meta asks for 450.
 *
 * @when after_wp_load
 *
 * @param array $args       Positional arguments, unused.
 * @param array $assoc_args Associative arguments.
 */
function reindex( $args, $assoc_args ) {
	$dry_run = (bool) WP_CLI\Utils\get_flag_value( $assoc_args, 'dry-run', false );

	if ( $dry_run ) {
		$held   = DataStore\count_rows();
		$wanted = DataStore\count_stored_settings();

		WP_CLI::success(
			sprintf(
				/* translators: 1: Rows the index holds. 2: Rows the meta asks for. */
				__( 'The index holds %1$d rows; the meta asks for %2$d.', 'very-basic-seo' ),
				$held,
				$wanted
			)
		);

		if ( $held !== $wanted ) {
			WP_CLI::warning( __( 'They disagree. Run without --dry-run to rebuild the index.', 'very-basic-seo' ) );
		}

		return;
	}

	$written = DataStore\reindex();

	WP_CLI::success(
		sprintf(
			/* translators: 1: Number of posts indexed. 2: Number of terms indexed. */
			__( 'Indexed %1$d posts and %2$d terms.', 'very-basic-seo' ),
			$written['post'],
			$written['term']
		)
	);
}
