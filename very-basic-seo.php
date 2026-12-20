<?php
/**
 * Very Basic SEO
 *
 * @package           VeryBasicSEO
 * @author            Peter Wilson
 * @copyright         YYYY Peter Wilson
 * @license           MIT
 *
 * @wordpress-plugin
 * Plugin Name: Very Basic SEO
 * Description: Very Basic SEO
 * Version: 0.1.0
 * Requires at least: 6.8
 * Requires PHP: 8.0
 * Author: Peter Wilson
 * Author URI: https://peterwilson.cc
 * License: MIT
 * Text Domain: very-basic-seo
 */

namespace PWCC\VeryBasicSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

require_once __DIR__ . '/inc/namespace.php';
require_once __DIR__ . '/inc/canonical.php';
require_once __DIR__ . '/inc/rel-navigation.php';
require_once __DIR__ . '/inc/placeholders.php';
require_once __DIR__ . '/inc/meta-description.php';
require_once __DIR__ . '/inc/titles.php';
require_once __DIR__ . '/inc/data-store.php';
require_once __DIR__ . '/inc/robots.php';
require_once __DIR__ . '/inc/terms.php';
require_once __DIR__ . '/inc/social/namespace.php';
require_once __DIR__ . '/inc/social/networks.php';
require_once __DIR__ . '/inc/social/user-accounts.php';
require_once __DIR__ . '/inc/social/accounts.php';
require_once __DIR__ . '/inc/social/images.php';
require_once __DIR__ . '/inc/social/open-graph.php';
require_once __DIR__ . '/inc/social/cards.php';
require_once __DIR__ . '/inc/schema/namespace.php';
require_once __DIR__ . '/inc/schema/post-settings.php';
require_once __DIR__ . '/inc/schema/article.php';
require_once __DIR__ . '/inc/schema/image-object.php';
require_once __DIR__ . '/inc/schema/organization.php';
require_once __DIR__ . '/inc/schema/person.php';
require_once __DIR__ . '/inc/schema/web-page.php';
require_once __DIR__ . '/inc/schema/web-site.php';
require_once __DIR__ . '/inc/sitemaps/namespace.php';
require_once __DIR__ . '/inc/sitemaps/posts.php';
require_once __DIR__ . '/inc/sitemaps/taxonomies.php';
require_once __DIR__ . '/inc/sitemaps/users.php';
require_once __DIR__ . '/inc/settings.php';
require_once __DIR__ . '/inc/editor.php';
require_once __DIR__ . '/inc/fields.php';
require_once __DIR__ . '/inc/rest.php';
require_once __DIR__ . '/inc/redirects/namespace.php';
require_once __DIR__ . '/inc/redirects/out-of-range.php';
require_once __DIR__ . '/inc/redirects/file-not-found-guesses.php';
require_once __DIR__ . '/inc/wpcli/namespace.php';

bootstrap();
