<?php
/**
 * PHPUnit bootstrap file.
 *
 * @package VeryBasicSEO
 */

$_pwcc_tests_directory = getenv( 'WP_TESTS_DIR' );

if ( ! $_pwcc_tests_directory ) {
	$_pwcc_tests_directory = rtrim( sys_get_temp_dir(), '/\\' ) . '/wordpress-tests-lib';
}

// Forward custom PHPUnit Polyfills configuration to PHPUnit bootstrap file.
$_pwcc_tests_phpunit_polyfills_directory = dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
if ( false !== $_pwcc_tests_phpunit_polyfills_directory ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- test suite constant.
	define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', $_pwcc_tests_phpunit_polyfills_directory );
}

if ( ! file_exists( "{$_pwcc_tests_directory}/includes/functions.php" ) ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	echo "Could not find {$_pwcc_tests_directory}/includes/functions.php, have you run bin/install-wp-tests.sh ?" . PHP_EOL;
	exit( 1 );
}

// Give access to tests_add_filter() function.
require_once "{$_pwcc_tests_directory}/includes/functions.php";

/**
 * Manually load the plugin being tested.
 */
function _pwcc_tests_manually_load_plugin() {
	require dirname( __DIR__, 2 ) . '/very-basic-seo.php';
}

tests_add_filter( 'muplugins_loaded', '_pwcc_tests_manually_load_plugin' );

// Start up the WP testing environment.
require "{$_pwcc_tests_directory}/includes/bootstrap.php";

/*
 * Start the run with an empty robots index. Each test class empties it again
 * when it is done, see `PWCC\VeryBasicSEO\Tests\Test_Case`, but a run that
 * ended badly can leave rows behind for this one to inherit.
 */
$GLOBALS['wpdb']->query( 'DELETE FROM ' . PWCC\VeryBasicSEO\DataStore\get_table_name() );

// Base test case.
require_once __DIR__ . '/includes/class-test-case.php';
require_once __DIR__ . '/includes/class-social-test-case.php';
