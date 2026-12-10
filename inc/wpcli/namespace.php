<?php
/**
 * Very Basic SEO: WP-CLI commands.
 *
 * The plugin's commands live under the `very-basic-seo` namespace, with a
 * sub-namespace of their own for each plugin a site is moved away from, eg
 * `wp very-basic-seo yoast migrate`. The sub-namespace is what keeps one
 * plugin's knowledge of another in one place: All in One SEO gets its own.
 *
 * Nothing here is loaded outside WP-CLI, see `bootstrap()`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\WPCLI;

use WP_CLI;
use WP_CLI\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Bootstrap the plugin's WP-CLI commands.
 *
 * Called whether or not WP-CLI is running, so the check belongs here rather
 * than at each caller.
 */
function bootstrap() {
	if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
		return;
	}

	require_once __DIR__ . '/yoast/namespace.php';
	require_once __DIR__ . '/yoast/templates.php';
	require_once __DIR__ . '/yoast/settings.php';
	require_once __DIR__ . '/yoast/meta.php';

	Yoast\register_commands();
}

/**
 * Whether a run only reports what it would do.
 *
 * @param array $assoc_args The command's associative arguments.
 * @return bool Whether the run is a dry run.
 */
function is_dry_run( $assoc_args ) {
	return (bool) Utils\get_flag_value( $assoc_args, 'dry-run', false );
}

/**
 * Report what a step did, or would do.
 *
 * @param bool   $dry_run Whether the run is a dry run.
 * @param string $done    Message for a run that made the change, eg `Migrated 3 posts.`.
 * @param string $would   Message for a dry run, eg `3 posts to migrate.`.
 */
function report( $dry_run, $done, $would ) {
	WP_CLI::log( $dry_run ? $would : $done );
}
