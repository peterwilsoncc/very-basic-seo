<?php
/**
 * Very Basic SEO
 *
 * @package           VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

const PLUGIN_VERSION = '0.1.0';

/**
 * Bootstrap the plugin.
 */
function bootstrap() {
	Canonical\bootstrap();
	RelNavigation\bootstrap();
}
