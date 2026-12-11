<?php
/**
 * Very Basic SEO: Settings page.
 *
 * The plugin's settings are stored in a single option, an array keyed by
 * setting name.
 *
 * The settings page covers the plugin's planned features as well as the ones
 * it implements: a setting of a feature that is not implemented is saved, and
 * noted on the settings page, but nothing reads it yet.
 *
 * The page is rendered one of two ways. Where WordPress ships the boot
 * package, from WordPress 7.0, it is an application built from routes/ by
 * `@wordpress/build`, which reads and saves the setting through the REST API.
 * Everywhere else, and in a checkout that has not been built, it is the form
 * rendered by this file.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Settings;

use PWCC\VeryBasicSEO\Editor;
use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Placeholders;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Social;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Slug of the settings page.
 *
 * @var string
 */
const PAGE_SLUG = 'very-basic-seo';

/**
 * Id of the settings page built by `@wordpress/build`.
 *
 * The id the page is given in `wpPlugin.pages` of package.json.
 *
 * @var string
 */
const BOOT_PAGE_ID = 'very-basic-seo';

/**
 * Slug of the settings page built by `@wordpress/build`.
 *
 * The build names a page shown inside the admin after its id, and enqueues
 * the page's assets for requests of that slug alone.
 *
 * @var string
 */
const BOOT_PAGE_SLUG = BOOT_PAGE_ID . '-wp-admin';

/**
 * Id of the script module rendering the settings page.
 *
 * @var string
 */
const BOOT_CONTENT_MODULE = 'very-basic-seo/routes/settings/content';

/**
 * Handle of the script carrying the data of the settings page.
 *
 * @var string
 */
const BOOT_DATA_HANDLE = 'very-basic-seo-settings-data';

/**
 * Capability required to access the settings page.
 *
 * Declared a second time, as `wpPlugin.pages[0].capability` in package.json:
 * `@wordpress/build` bakes the capability into the page it generates at build
 * time, so it can not be read from here. The two are held in step by
 * `Test_Settings::test_capability_matches_the_built_page()`, which is what
 * the build's own documentation asks for.
 *
 * @var string
 */
const CAPABILITY = 'manage_options';

/**
 * Name of the option storing the settings.
 *
 * @var string
 */
const OPTION_NAME = 'very_basic_seo';

/**
 * Settings group of the option, used by the settings form.
 *
 * @var string
 */
const OPTION_GROUP = 'very_basic_seo';

/**
 * Handle of the settings page's script and styles.
 *
 * @var string
 */
const ASSET_HANDLE = 'very-basic-seo-settings';

/**
 * Name of the settings form's script, as it is built from src/settings.js.
 *
 * @var string
 */
const ASSET_NAME = 'settings';

/**
 * Bootstrap the settings page functionality.
 */
function bootstrap() {
	// Registered on init so the setting is available to the REST API.
	add_action( 'init', __NAMESPACE__ . '\\register_settings' );
	add_action( 'admin_init', __NAMESPACE__ . '\\register_settings_fields' );
	add_action( 'admin_menu', __NAMESPACE__ . '\\register_settings_page' );
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_settings_assets' );

	// Fired by the page `@wordpress/build` generates, after it registers its routes.
	add_action( BOOT_PAGE_SLUG . '_init', __NAMESPACE__ . '\\enqueue_boot_page_assets', 20 );
	add_filter( 'pwcc_very_basic_seo_wp_admin_preload_paths', __NAMESPACE__ . '\\preload_boot_page_settings' );

	// A represented user who is deleted is replaced by whoever takes their posts.
	add_action( 'deleted_user', __NAMESPACE__ . '\\reassign_represented_user', 10, 2 );
	add_action( 'remove_user_from_blog', __NAMESPACE__ . '\\reassign_removed_represented_user', 10, 3 );
}

/**
 * Get the default settings.
 *
 * @return array Default settings, keyed by setting name.
 */
function get_default_settings() {
	return array(
		'title_separator'                    => '-',
		'home_title'                         => '',
		'home_description'                   => '',
		'home_og_title'                      => '',
		'home_og_description'                => '',
		'home_share_image'                   => 0,
		'site_represents'                    => 'organization',
		'person_user_id'                     => 0,
		'person_image'                       => 0,
		'organization_name'                  => '',
		'organization_logo'                  => 0,
		'noindex_post_types'                 => array(),
		'post_type_titles'                   => array(),
		'post_type_descriptions'             => array(),
		'post_type_schema_types'             => array(),
		'post_type_share_images'             => array(),
		'noindex_taxonomies'                 => array(),
		'taxonomy_titles'                    => array(),
		'taxonomy_descriptions'              => array(),
		'noindex_paged_archives'             => false,
		'noindex_date_archives'              => false,
		'noindex_author_archives'            => false,
		'noindex_post_format_archives'       => false,
		'archive_titles'                     => array(),
		'archive_descriptions'               => array(),
		'noindex_post_type_archives'         => array(),
		'post_type_archive_titles'           => array(),
		'post_type_archive_descriptions'     => array(),
		'post_type_archive_share_images'     => array(),
		'remove_single_author_users_sitemap' => false,
		'opengraph'                          => false,
		'twitter_cards'                      => false,
		'twitter_card_type'                  => 'summary',
		'default_share_image'                => 0,
		'social_profiles'                    => array(),
	);
}

/**
 * Get the names of the settings stored as a boolean.
 *
 * Unchecked checkboxes are not submitted, so a missing setting is false.
 *
 * @return string[] Setting names.
 */
function get_boolean_settings() {
	return array(
		'noindex_paged_archives',
		'noindex_date_archives',
		'noindex_author_archives',
		'noindex_post_format_archives',
		'remove_single_author_users_sitemap',
		'opengraph',
		'twitter_cards',
	);
}

/**
 * Get the default title template of a post type archive.
 *
 * The post type's plural name, titled as every other archive is: see
 * `get_archive_title_template()`.
 *
 * @return string The template.
 */
function get_default_post_type_archive_title() {
	return get_archive_title_template( 'pt_plural' );
}

/**
 * Get the default description template of a post type archive.
 *
 * The description the post type was registered with, which is the only
 * description WordPress holds for an archive of them.
 *
 * @return string The template.
 */
function get_default_post_type_archive_description() {
	return Placeholders\get_token( 'pt_description' );
}

/**
 * Get the title separators that can be chosen.
 *
 * @return string[] Separators.
 */
function get_title_separators() {
	return array( '-', '–', '—', ':', '·', '•', '*', '⋆', '|', '~', '«', '»', '<', '>' );
}

/**
 * Get what a site can represent.
 *
 * A site is an organisation or a person. The person is a user of the site, so
 * their name, their picture and their social profiles are the ones already
 * stored against their account.
 *
 * @return string[] Labels, keyed by setting value.
 */
function get_site_representations() {
	return array(
		'organization' => __( 'An organisation', 'very-basic-seo' ),
		'person'       => __( 'A person', 'very-basic-seo' ),
	);
}

/**
 * Get the user the site represents.
 *
 * @return \WP_User|false The user, false when the site represents an
 *                        organisation, no user is chosen, or the chosen user
 *                        no longer exists.
 */
function get_represented_user() {
	if ( 'person' !== get_setting( 'site_represents' ) ) {
		return false;
	}

	$user_id = (int) get_setting( 'person_user_id' );

	return $user_id ? get_userdata( $user_id ) : false;
}

/**
 * Replace the represented user when they are deleted.
 *
 * WordPress offers the posts of a deleted user to another user, and whoever
 * takes them is the best answer to who now represents the site. Where the
 * posts are deleted instead, no user is left to represent it.
 *
 * @param int      $user_id  ID of the user who was deleted.
 * @param int|null $reassign ID of the user their posts were given to, null if
 *                           the posts were deleted.
 */
function reassign_represented_user( $user_id, $reassign ) {
	replace_represented_user( (int) $user_id, (int) $reassign );
}

/**
 * Replace the represented user when they are removed from the site.
 *
 * Multisite deletes a user from the network and removes them from one site of
 * it. Core switches to the site before the action runs, so the settings read
 * here are the ones of the site they are leaving.
 *
 * @param int $user_id  ID of the user being removed.
 * @param int $blog_id  ID of the site they are removed from. Unused.
 * @param int $reassign ID of the user their posts are given to, 0 for none.
 */
function reassign_removed_represented_user( $user_id, $blog_id, $reassign ) {
	replace_represented_user( (int) $user_id, (int) $reassign );
}

/**
 * Replace the user the site represents.
 *
 * The setting is left alone unless it names the user who is going.
 *
 * @param int $user_id  ID of the user who is going.
 * @param int $reassign ID of the user replacing them, 0 for none.
 */
function replace_represented_user( $user_id, $reassign ) {
	if ( ! $user_id || (int) get_setting( 'person_user_id' ) !== $user_id ) {
		return;
	}

	$settings = get_option( OPTION_NAME, array() );

	if ( ! is_array( $settings ) ) {
		$settings = array();
	}

	$settings['person_user_id'] = $reassign;

	update_option( OPTION_NAME, $settings );
}

/**
 * Get the card types a post can be shared as.
 *
 * @return string[] Labels, keyed by setting value.
 */
function get_twitter_card_types() {
	return array(
		'summary'             => __( 'Summary', 'very-basic-seo' ),
		'summary_large_image' => __( 'Summary with large image', 'very-basic-seo' ),
	);
}

/**
 * Get the archive indexing settings.
 *
 * @return array[] {
 *     Archive settings, keyed by setting name.
 *
 *     @type string $key     Key the archive's other settings are stored under.
 *     @type string $context Placeholder context of the archive's templates.
 *     @type string $title   Title of the setting's section.
 *     @type string $label   Label of the setting's checkbox.
 * }
 */
function get_archive_settings() {
	return array(
		'noindex_date_archives'        => array(
			'key'     => 'date',
			'context' => 'date',
			'title'   => __( 'Date archives', 'very-basic-seo' ),
			'label'   => __( 'Hide date archives from search engines', 'very-basic-seo' ),
		),
		'noindex_author_archives'      => array(
			'key'     => 'author',
			'context' => 'author',
			'title'   => __( 'Author archives', 'very-basic-seo' ),
			'label'   => __( 'Hide author archives from search engines', 'very-basic-seo' ),
		),
		'noindex_post_format_archives' => array(
			'key'     => 'post_format',
			'context' => 'post_format',
			'title'   => __( 'Post format archives', 'very-basic-seo' ),
			'label'   => __( 'Hide post format archives from search engines', 'very-basic-seo' ),
		),
	);
}

/**
 * Get the keys the archives' titles and descriptions are stored under.
 *
 * @return string[] Archive keys.
 */
function get_archive_keys() {
	return array_column( get_archive_settings(), 'key' );
}

/**
 * Get the taxonomies the settings page covers.
 *
 * Post formats are left out: they have their own section on the archives tab.
 *
 * @return string[] Taxonomy names.
 */
function get_supported_taxonomies() {
	$taxonomies = get_taxonomies( array( 'public' => true ), 'names' );

	$taxonomies = array_filter(
		$taxonomies,
		static function ( $taxonomy ) {
			return 'post_format' !== $taxonomy && is_taxonomy_viewable( $taxonomy );
		}
	);

	return array_values( $taxonomies );
}

/**
 * Get the settings.
 *
 * @return array Settings, keyed by setting name. Missing settings use their default.
 */
function get_all_settings() {
	$settings = get_option( OPTION_NAME, array() );

	if ( ! is_array( $settings ) ) {
		$settings = array();
	}

	return array_merge( get_default_settings(), array_intersect_key( $settings, get_default_settings() ) );
}

/**
 * Get a setting.
 *
 * @param string $name Setting name.
 * @return mixed The setting's value, null if the setting does not exist.
 */
function get_setting( $name ) {
	$settings = get_all_settings();

	return array_key_exists( $name, $settings ) ? $settings[ $name ] : null;
}

/**
 * Get the title the front page has when it has none of its own.
 *
 * The site's title, the page of the front page being viewed, and the site's
 * tagline, each kept apart by the title separator. The page is only there
 * after the first: %%page%% is empty on it.
 *
 * @return string The default title template.
 */
function get_default_home_title() {
	return implode(
		' ',
		array(
			Placeholders\get_token( 'sitename' ),
			Placeholders\get_token( 'sep' ),
			Placeholders\get_token( 'page' ),
			Placeholders\get_token( 'sep' ),
			Placeholders\get_token( 'sitedesc' ),
		)
	);
}

/**
 * Get the front page's title template.
 *
 * The setting is used whichever page the front page displays, the latest
 * posts or a static page: the front page is the front page.
 *
 * @return string The title template.
 */
function get_home_title() {
	$template = get_setting( 'home_title' );
	$template = is_string( $template ) ? trim( $template ) : '';

	return '' === $template ? get_default_home_title() : $template;
}

/**
 * Get the title a post type's posts have when it has none of its own.
 *
 * The parts are the post's title, the page it is on, and the site's title,
 * each kept apart by the title separator. The page is only there when the
 * post has more than one: %%page%% is empty otherwise.
 *
 * @return string The default title template.
 */
function get_default_post_type_title() {
	return implode(
		' ',
		array(
			Placeholders\get_token( 'title' ),
			Placeholders\get_token( 'sep' ),
			Placeholders\get_token( 'page' ),
			Placeholders\get_token( 'sep' ),
			Placeholders\get_token( 'sitename' ),
		)
	);
}

/**
 * Get the description a post type's posts have when it has none of its own.
 *
 * The post's excerpt, which is the post's own excerpt where it has one and a
 * description made from its content where it does not.
 *
 * @return string The default description template.
 */
function get_default_post_type_description() {
	return Placeholders\get_token( 'excerpt' );
}

/**
 * Get the title a taxonomy's terms have when it has none of its own.
 *
 * The term's own title, the page of the archive being viewed, and the site's
 * title, each kept apart by the title separator. The page is only there after
 * the first: %%page%% is empty on it.
 *
 * @return string The default title template.
 */
function get_default_taxonomy_title() {
	return implode(
		' ',
		array(
			Placeholders\get_token( 'term_title' ),
			Placeholders\get_token( 'sep' ),
			Placeholders\get_token( 'page' ),
			Placeholders\get_token( 'sep' ),
			Placeholders\get_token( 'sitename' ),
		)
	);
}

/**
 * Get the description a taxonomy's terms have when it has none of its own.
 *
 * @return string The default description template.
 */
function get_default_taxonomy_description() {
	return Placeholders\get_token( 'term_description' );
}

/**
 * Get the title an archive has when it has none of its own.
 *
 * What the archive is of, the page being viewed, and the site's title, each
 * kept apart by the title separator. The archive's subject is the date of a
 * date archive, the author's name of an author archive, and the format's name
 * in the plural of a post format archive.
 *
 * @param string $key Archive key: date, author or post_format.
 * @return string The default title template, an empty string for an archive
 *                that has none.
 */
function get_default_archive_title( $key ) {
	$subjects = array(
		'date'        => 'date',
		'author'      => 'author',
		'post_format' => 'pf_plural',
	);

	if ( ! isset( $subjects[ $key ] ) ) {
		return '';
	}

	return get_archive_title_template( $subjects[ $key ] );
}

/**
 * Build the default title template of an archive.
 *
 * Every archive is titled the same way: what it is an archive of, the word
 * `Archives`, then the page and the site title. The word is translated, as it
 * is the only part of a default template that is not a placeholder.
 *
 * @param string $subject Name of the placeholder the archive is of, eg date.
 * @return string The template.
 */
function get_archive_title_template( $subject ) {
	return implode(
		' ',
		array(
			sprintf(
				/* translators: %s: The placeholder an archive is of, replaced by its subject, eg the date or the post type. */
				__( '%s Archives', 'very-basic-seo' ),
				Placeholders\get_token( $subject )
			),
			Placeholders\get_token( 'sep' ),
			Placeholders\get_token( 'page' ),
			Placeholders\get_token( 'sep' ),
			Placeholders\get_token( 'sitename' ),
		)
	);
}

/**
 * Get the description an archive has when it has none of its own.
 *
 * The author's biography and the format's description. A date archive has no
 * text of its own, so it is described by the date it is of.
 *
 * @param string $key Archive key: date, author or post_format.
 * @return string The default description template, an empty string for an
 *                archive that has none.
 */
function get_default_archive_description( $key ) {
	if ( 'date' === $key ) {
		return sprintf(
			/* translators: %s: The date variable, which is replaced by the date the archive is of. */
			__( 'Posts from %s', 'very-basic-seo' ),
			Placeholders\get_token( 'date' )
		);
	}

	$subjects = array(
		'author'      => 'author_bio',
		'post_format' => 'term_description',
	);

	return isset( $subjects[ $key ] ) ? Placeholders\get_token( $subjects[ $key ] ) : '';
}

/**
 * Get the settings whose field shows the value in force.
 *
 * A setting recording only what was chosen, so that a key left alone follows
 * the default, is shown as the value that applies to the key rather than as
 * the nothing that is stored for it.
 *
 * @return array Callbacks returning the value of a key, keyed by setting name.
 */
function get_resolved_settings() {
	return array(
		'post_type_schema_types' => __NAMESPACE__ . '\\get_post_type_schema_type',
	);
}

/**
 * Get the settings that have a default template.
 *
 * @return array Callbacks returning the default, keyed by setting name.
 */
function get_template_settings() {
	return array(
		'post_type_titles'               => __NAMESPACE__ . '\\get_default_post_type_title',
		'post_type_descriptions'         => __NAMESPACE__ . '\\get_default_post_type_description',
		'taxonomy_titles'                => __NAMESPACE__ . '\\get_default_taxonomy_title',
		'taxonomy_descriptions'          => __NAMESPACE__ . '\\get_default_taxonomy_description',
		'archive_titles'                 => __NAMESPACE__ . '\\get_default_archive_title',
		'archive_descriptions'           => __NAMESPACE__ . '\\get_default_archive_description',

		'post_type_archive_titles'       => __NAMESPACE__ . '\\get_default_post_type_archive_title',
		'post_type_archive_descriptions' => __NAMESPACE__ . '\\get_default_post_type_archive_description',
	);
}

/**
 * Get the default template of a setting.
 *
 * Each archive has a default of its own, so the key is passed to every
 * setting's callback. The callbacks of the settings whose default is the same
 * whatever the key take no parameter: PHP ignores the extra argument.
 *
 * @param string $setting Setting name.
 * @param string $key     Post type, taxonomy or archive name.
 * @return string The default template, an empty string for a setting or key
 *                that has none.
 */
function get_default_template( $setting, $key ) {
	$defaults = get_template_settings();

	return isset( $defaults[ $setting ] ) ? call_user_func( $defaults[ $setting ], $key ) : '';
}

/**
 * Get a post type's, taxonomy's or archive's template.
 *
 * One with no template of its own, or one that is only whitespace, has the
 * setting's default.
 *
 * @param string $setting Setting name.
 * @param string $key     Post type, taxonomy or archive name.
 * @return string The template.
 */
function get_template( $setting, $key ) {
	$templates = get_setting( $setting );
	$template  = is_array( $templates ) && isset( $templates[ $key ] ) && is_string( $templates[ $key ] )
		? trim( $templates[ $key ] )
		: '';

	return '' === $template ? get_default_template( $setting, $key ) : $template;
}

/**
 * Get a post type's title template.
 *
 * @param string $post_type Post type name.
 * @return string The title template.
 */
function get_post_type_title( $post_type ) {
	return get_template( 'post_type_titles', $post_type );
}

/**
 * Get a post type's description template.
 *
 * @param string $post_type Post type name.
 * @return string The description template.
 */
function get_post_type_description( $post_type ) {
	return get_template( 'post_type_descriptions', $post_type );
}

/**
 * Get a post type archive's title template.
 *
 * @param string $post_type Post type name.
 * @return string The title template.
 */
function get_post_type_archive_title( $post_type ) {
	return get_template( 'post_type_archive_titles', $post_type );
}

/**
 * Get a post type archive's description template.
 *
 * @param string $post_type Post type name.
 * @return string The description template.
 */
function get_post_type_archive_description( $post_type ) {
	return get_template( 'post_type_archive_descriptions', $post_type );
}

/**
 * Get the post types with an archive of their own.
 *
 * A post type has one when it was registered with `has_archive`, which is
 * either true, for an archive at the post type's own slug, or the slug to
 * use instead. Posts are left out by that test: their archive is the posts
 * page, which is a page and is titled as one.
 *
 * The archive is only requestable while the post type is publicly queryable,
 * so one that is not has no archive to describe.
 *
 * @return string[] Post type names.
 */
function get_archive_post_types() {
	$post_types = get_post_types(
		array(
			'publicly_queryable' => true,
		),
		'objects'
	);

	$post_types = array_filter(
		$post_types,
		static function ( $post_type ) {
			return (bool) $post_type->has_archive;
		}
	);

	return array_values( wp_list_pluck( $post_types, 'name' ) );
}

/**
 * Get the Schema.org types a post can be described as.
 *
 * `WebPage` describes a post as a page of the site and nothing more: the
 * structured data carries no article node for it at all.
 *
 * The three article types are the ones a search engine reads for an article:
 * any other type is a word a consumer is free to ignore, so one is added by a
 * site that knows what reads it rather than offered to every site that does
 * not. `SocialMediaPosting` suits a post type of notes, `TechArticle` one of
 * documentation.
 *
 * @return string[] Labels, keyed by type.
 */
function get_schema_types() {
	$types = array(
		'BlogPosting' => __( 'Blog entry', 'very-basic-seo' ),
		'Article'     => __( 'Article', 'very-basic-seo' ),
		'NewsArticle' => __( 'News article', 'very-basic-seo' ),
		'WebPage'     => __( 'Web page', 'very-basic-seo' ),
	);

	/**
	 * Filters the Schema.org types a post can be described as.
	 *
	 * The types are offered for each post type in the settings, and for each
	 * post in the editor. `WebPage` is the one that describes a post as no
	 * article at all, so a list without it offers no way back.
	 *
	 * @param string[] $types Labels, keyed by type.
	 */
	$types = apply_filters( 'very_basic_seo_schema_types', $types );

	return is_array( $types ) ? array_filter( $types, 'is_string' ) : array();
}

/**
 * Get the type a post type is described as by default.
 *
 * A hierarchical post type is a page of the site: pages sit in a structure
 * rather than being published on a date, so one is described as a web page. A
 * post type the plugin does not otherwise manage, an attachment for one, is
 * described the same way: it is not the plugin's to claim as an article.
 * Everything else is a blog entry.
 *
 * @param string $post_type Post type name.
 * @return string The type.
 */
function get_default_post_type_schema_type( $post_type ) {
	if ( ! in_array( $post_type, Robots\get_supported_post_types(), true ) ) {
		return 'WebPage';
	}

	return is_post_type_hierarchical( $post_type ) ? 'WebPage' : 'BlogPosting';
}

/**
 * Get the type a post type is described as.
 *
 * @param string $post_type Post type name.
 * @return string The type.
 */
function get_post_type_schema_type( $post_type ) {
	$types = get_setting( 'post_type_schema_types' );
	$type  = is_array( $types ) && isset( $types[ $post_type ] ) ? $types[ $post_type ] : '';

	return isset( get_schema_types()[ $type ] ) ? $type : get_default_post_type_schema_type( $post_type );
}

/**
 * Sanitize the types post types are described as.
 *
 * Supported post types and types alone, and a post type described as it would
 * be anyway is not recorded: the setting keeps what was chosen rather than
 * what was shown.
 *
 * @param mixed $value Value to sanitize.
 * @return string[] The types, keyed by post type.
 */
function sanitize_schema_types( $value ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	$sanitized = array();

	foreach ( Robots\get_supported_post_types() as $post_type ) {
		if ( ! isset( $value[ $post_type ] ) || ! is_string( $value[ $post_type ] ) ) {
			continue;
		}

		$type = $value[ $post_type ];

		if ( isset( get_schema_types()[ $type ] ) && get_default_post_type_schema_type( $post_type ) !== $type ) {
			$sanitized[ $post_type ] = $type;
		}
	}

	return $sanitized;
}

/**
 * Get the image a post type's posts are shared with by default.
 *
 * The default of the post type alone: the image a post is shared with also
 * depends on the post and the settings, see `Social\Images\get_post_image_id()`.
 *
 * @param string $post_type Post type name.
 * @return int Attachment ID of the image, 0 if the post type has none.
 */
function get_post_type_share_image( $post_type ) {
	$images = get_setting( 'post_type_share_images' );

	return is_array( $images ) && isset( $images[ $post_type ] ) ? (int) $images[ $post_type ] : 0;
}

/**
 * Get the image a post type's archive is shared with.
 *
 * The archive's own image alone: the image the archive is shared with also
 * depends on the post type and the settings, see
 * `Social\Images\get_post_type_archive_image_id()`.
 *
 * @param string $post_type Post type name.
 * @return int Attachment ID of the image, 0 if the archive has none.
 */
function get_post_type_archive_share_image( $post_type ) {
	$images = get_setting( 'post_type_archive_share_images' );

	return is_array( $images ) && isset( $images[ $post_type ] ) ? (int) $images[ $post_type ] : 0;
}

/**
 * Sanitize the images post types are shared with.
 *
 * The given post types alone, and a post type without an image is not
 * recorded.
 *
 * @param mixed         $value      Value to sanitize.
 * @param string[]|null $post_types Optional. Post types to keep. Default the supported post types.
 * @return int[] Attachment IDs, keyed by post type.
 */
function sanitize_share_images( $value, $post_types = null ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	if ( null === $post_types ) {
		$post_types = Robots\get_supported_post_types();
	}

	$sanitized = array();

	foreach ( $post_types as $post_type ) {
		if ( ! isset( $value[ $post_type ] ) || ! is_scalar( $value[ $post_type ] ) ) {
			continue;
		}

		$image_id = absint( $value[ $post_type ] );

		if ( $image_id ) {
			$sanitized[ $post_type ] = $image_id;
		}
	}

	return $sanitized;
}

/**
 * Get a taxonomy's title template.
 *
 * @param string $taxonomy Taxonomy name.
 * @return string The title template.
 */
function get_taxonomy_title( $taxonomy ) {
	return get_template( 'taxonomy_titles', $taxonomy );
}

/**
 * Get a taxonomy's description template.
 *
 * @param string $taxonomy Taxonomy name.
 * @return string The description template.
 */
function get_taxonomy_description( $taxonomy ) {
	return get_template( 'taxonomy_descriptions', $taxonomy );
}

/**
 * Get an archive's title template.
 *
 * @param string $key Archive key: date, author or post_format.
 * @return string The title template.
 */
function get_archive_title( $key ) {
	return get_template( 'archive_titles', $key );
}

/**
 * Get an archive's description template.
 *
 * @param string $key Archive key: date, author or post_format.
 * @return string The description template.
 */
function get_archive_description( $key ) {
	return get_template( 'archive_descriptions', $key );
}

/**
 * Remove the templates of a setting that are the default.
 *
 * The default is what a post type, taxonomy or archive without a template of
 * its own already has, so saving it would store a setting that changes
 * nothing. Each archive has a default of its own, so the default is looked up
 * for each key.
 *
 * @param string $setting   Setting name.
 * @param array  $templates Templates, keyed by post type, taxonomy or archive.
 * @return array The templates that differ from the default.
 */
function remove_default_templates( $setting, $templates ) {
	return array_filter(
		$templates,
		static function ( $template, $key ) use ( $setting ) {
			return trim( $template ) !== get_default_template( $setting, $key );
		},
		ARRAY_FILTER_USE_BOTH
	);
}

/**
 * Register the setting.
 */
function register_settings() {
	register_setting(
		OPTION_GROUP,
		OPTION_NAME,
		array(
			'type'              => 'object',
			'description'       => __( 'Very Basic SEO settings.', 'very-basic-seo' ),
			'sanitize_callback' => __NAMESPACE__ . '\\sanitize_settings',
			'default'           => get_default_settings(),
			'show_in_rest'      => array(
				'schema' => array(
					'type'                 => 'object',
					'properties'           => get_rest_schema_properties(),
					'additionalProperties' => false,
				),
			),
		)
	);
}

/**
 * Get the settings' REST API schema.
 *
 * @return array[] Schema of each setting, keyed by setting name.
 */
function get_rest_schema_properties() {
	$string   = array( 'type' => 'string' );
	$boolean  = array( 'type' => 'boolean' );
	$integer  = array( 'type' => 'integer' );
	$names    = array(
		'type'  => 'array',
		'items' => array( 'type' => 'string' ),
	);
	$text_map = array(
		'type'                 => 'object',
		'additionalProperties' => array( 'type' => 'string' ),
	);

	return array(
		'title_separator'                    => array(
			'type' => 'string',
			'enum' => get_title_separators(),
		),
		'home_title'                         => $string,
		'home_description'                   => $string,
		'home_og_title'                      => $string,
		'home_og_description'                => $string,
		'home_share_image'                   => $integer,
		'site_represents'                    => array(
			'type' => 'string',
			'enum' => array_keys( get_site_representations() ),
		),
		'person_user_id'                     => $integer,
		'person_image'                       => $integer,
		'organization_name'                  => $string,
		'organization_logo'                  => $integer,
		'noindex_post_types'                 => $names,
		'post_type_titles'                   => $text_map,
		'post_type_descriptions'             => $text_map,
		'post_type_schema_types'             => array(
			'type'                 => 'object',
			'additionalProperties' => array(
				'type' => 'string',
				'enum' => array_keys( get_schema_types() ),
			),
		),
		'post_type_share_images'             => array(
			'type'                 => 'object',
			'additionalProperties' => $integer,
		),
		'noindex_taxonomies'                 => $names,
		'taxonomy_titles'                    => $text_map,
		'taxonomy_descriptions'              => $text_map,
		'noindex_paged_archives'             => $boolean,
		'noindex_date_archives'              => $boolean,
		'noindex_author_archives'            => $boolean,
		'noindex_post_format_archives'       => $boolean,
		'archive_titles'                     => $text_map,
		'archive_descriptions'               => $text_map,
		'noindex_post_type_archives'         => $names,
		'post_type_archive_titles'           => $text_map,
		'post_type_archive_descriptions'     => $text_map,
		'post_type_archive_share_images'     => array(
			'type'                 => 'object',
			'additionalProperties' => $integer,
		),
		'remove_single_author_users_sitemap' => $boolean,
		'opengraph'                          => $boolean,
		'twitter_cards'                      => $boolean,
		'twitter_card_type'                  => array(
			'type' => 'string',
			'enum' => array_keys( get_twitter_card_types() ),
		),
		'default_share_image'                => $integer,
		'social_profiles'                    => $text_map,
	);
}

/**
 * Sanitize the settings.
 *
 * Unknown settings are removed and missing settings use their default.
 *
 * @param mixed $settings Settings to sanitize.
 * @return array Sanitized settings.
 */
function sanitize_settings( $settings ) {
	$sanitized = get_default_settings();

	if ( ! is_array( $settings ) ) {
		return $sanitized;
	}

	if ( isset( $settings['home_title'] ) ) {
		$sanitized['home_title'] = sanitize_title_template( $settings['home_title'] );

		// The default is what the front page has without a title of its own.
		if ( get_default_home_title() === $sanitized['home_title'] ) {
			$sanitized['home_title'] = '';
		}
	}

	if ( isset( $settings['home_description'] ) ) {
		$sanitized['home_description'] = sanitize_description_template( $settings['home_description'] );
	}

	// The front page's own sharing values, which have no default to remove.
	if ( isset( $settings['home_og_title'] ) ) {
		$sanitized['home_og_title'] = sanitize_description_template( $settings['home_og_title'] );
	}

	if ( isset( $settings['home_og_description'] ) ) {
		$sanitized['home_og_description'] = sanitize_description_template( $settings['home_og_description'] );
	}

	if ( isset( $settings['organization_name'] ) && is_string( $settings['organization_name'] ) ) {
		$sanitized['organization_name'] = sanitize_text_field( $settings['organization_name'] );
	}

	if ( isset( $settings['site_represents'] ) && is_string( $settings['site_represents'] ) && isset( get_site_representations()[ $settings['site_represents'] ] ) ) {
		$sanitized['site_represents'] = $settings['site_represents'];
	}

	if ( isset( $settings['title_separator'] ) && in_array( $settings['title_separator'], get_title_separators(), true ) ) {
		$sanitized['title_separator'] = $settings['title_separator'];
	}

	if ( isset( $settings['twitter_card_type'] ) && is_string( $settings['twitter_card_type'] ) && isset( get_twitter_card_types()[ $settings['twitter_card_type'] ] ) ) {
		$sanitized['twitter_card_type'] = $settings['twitter_card_type'];
	}

	foreach ( array( 'organization_logo', 'person_image', 'default_share_image', 'home_share_image', 'person_user_id' ) as $name ) {
		if ( isset( $settings[ $name ] ) && is_scalar( $settings[ $name ] ) ) {
			$sanitized[ $name ] = absint( $settings[ $name ] );
		}
	}

	foreach ( get_boolean_settings() as $name ) {
		$sanitized[ $name ] = isset( $settings[ $name ] ) && rest_sanitize_boolean( $settings[ $name ] );
	}

	// Supported post types and taxonomies only, in the order they are registered.
	$sanitized['noindex_post_types'] = sanitize_name_list( $settings['noindex_post_types'] ?? null, Robots\get_supported_post_types() );
	$sanitized['noindex_taxonomies'] = sanitize_name_list( $settings['noindex_taxonomies'] ?? null, get_supported_taxonomies() );

	// Post types with an archive of their own, which is a smaller list again.
	$sanitized['noindex_post_type_archives'] = sanitize_name_list( $settings['noindex_post_type_archives'] ?? null, get_archive_post_types() );

	$title       = __NAMESPACE__ . '\\sanitize_title_template';
	$description = __NAMESPACE__ . '\\sanitize_description_template';

	$text_maps = array(
		'post_type_titles'               => array( Robots\get_supported_post_types(), $title ),
		'post_type_descriptions'         => array( Robots\get_supported_post_types(), $description ),
		'taxonomy_titles'                => array( get_supported_taxonomies(), $title ),
		'taxonomy_descriptions'          => array( get_supported_taxonomies(), $description ),
		'archive_titles'                 => array( get_archive_keys(), $title ),
		'archive_descriptions'           => array( get_archive_keys(), $description ),

		/*
		 * Post type archives are keyed by post type, in settings of their own:
		 * `archive_titles` is keyed by the archives WordPress has no post type
		 * for, and a post type is free to be named `date`.
		 */
		'post_type_archive_titles'       => array( get_archive_post_types(), $title ),
		'post_type_archive_descriptions' => array( get_archive_post_types(), $description ),
		'social_profiles'                => array( Social\Networks\get_profile_names(), 'sanitize_url' ),
	);

	foreach ( $text_maps as $name => $map ) {
		list( $keys, $callback ) = $map;

		$sanitized[ $name ] = sanitize_text_map( $settings[ $name ] ?? null, $keys, $callback );
	}

	foreach ( array_keys( get_template_settings() ) as $name ) {
		$sanitized[ $name ] = remove_default_templates( $name, $sanitized[ $name ] );
	}

	$sanitized['post_type_schema_types']         = sanitize_schema_types( $settings['post_type_schema_types'] ?? null );
	$sanitized['post_type_share_images']         = sanitize_share_images( $settings['post_type_share_images'] ?? null );
	$sanitized['post_type_archive_share_images'] = sanitize_share_images( $settings['post_type_archive_share_images'] ?? null, get_archive_post_types() );

	return $sanitized;
}

/**
 * Sanitize a title template.
 *
 * Titles are a single line.
 *
 * @param mixed $value Value to sanitize.
 * @return string The sanitized template.
 */
function sanitize_title_template( $value ) {
	return sanitize_template( $value, false );
}

/**
 * Sanitize a description template.
 *
 * @param mixed $value Value to sanitize.
 * @return string The sanitized template.
 */
function sanitize_description_template( $value ) {
	return sanitize_template( $value, true );
}

/**
 * Sanitize a template.
 *
 * Removes HTML and collapses whitespace, keeping the `%%placeholder%%` tokens
 * intact. `sanitize_text_field()` is not used: it removes percent encoded
 * characters, which takes a bite out of tokens such as `%%date%%`.
 *
 * @param mixed $value     Value to sanitize.
 * @param bool  $multiline Whether to keep line breaks.
 * @return string The sanitized template.
 */
function sanitize_template( $value, $multiline ) {
	if ( ! is_string( $value ) ) {
		return '';
	}

	$value = wp_check_invalid_utf8( $value );
	$value = wp_strip_all_tags( $value );

	if ( $multiline ) {
		$value = str_replace( "\r\n", "\n", $value );
		$value = (string) preg_replace( '/[^\S\n]+/u', ' ', $value );
	} else {
		$value = (string) preg_replace( '/\s+/u', ' ', $value );
	}

	return trim( $value );
}

/**
 * Sanitize a list of post type or taxonomy names.
 *
 * @param mixed    $value   Value to sanitize.
 * @param string[] $allowed Names that can be stored.
 * @return string[] Allowed names, in the order they are registered.
 */
function sanitize_name_list( $value, $allowed ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	return array_values( array_intersect( $allowed, array_filter( $value, 'is_string' ) ) );
}

/**
 * Sanitize a setting storing text keyed by post type, taxonomy or archive.
 *
 * Empty values are left out, so the option only stores the text that has been
 * entered.
 *
 * @param mixed    $value    Value to sanitize.
 * @param string[] $allowed  Keys that can be stored.
 * @param callable $callback Sanitization callback for each value.
 * @return string[] Sanitized text, keyed by the allowed keys.
 */
function sanitize_text_map( $value, $allowed, $callback ) {
	if ( ! is_array( $value ) ) {
		return array();
	}

	$sanitized = array();

	foreach ( $allowed as $key ) {
		if ( ! isset( $value[ $key ] ) || ! is_string( $value[ $key ] ) ) {
			continue;
		}

		$text = call_user_func( $callback, $value[ $key ] );

		if ( '' !== trim( $text ) ) {
			$sanitized[ $key ] = $text;
		}
	}

	return $sanitized;
}

/**
 * Get the settings page's tabs.
 *
 * The first tab is the one shown when the page is opened without a tab in the
 * URL fragment.
 *
 * @return string[] Tab labels, keyed by tab slug.
 */
function get_tabs() {
	return array(
		'general'      => __( 'General', 'very-basic-seo' ),
		'content-type' => __( 'Content type', 'very-basic-seo' ),
		'taxonomies'   => __( 'Taxonomies', 'very-basic-seo' ),
		'archives'     => __( 'Archives', 'very-basic-seo' ),
		'social'       => __( 'Social', 'very-basic-seo' ),
	);
}

/**
 * Get the settings page slug used by a tab's sections.
 *
 * Each tab registers its sections on its own page slug so the tab's panel can
 * render them with `do_settings_sections()`. All the panels are rendered in a
 * single form, so every tab is saved by the one submit button.
 *
 * @param string $tab Tab slug.
 * @return string Page slug of the tab.
 */
function get_tab_page_slug( $tab ) {
	return PAGE_SLUG . '-' . $tab;
}

/**
 * Get the HTML ID of a tab's link.
 *
 * @param string $tab Tab slug.
 * @return string HTML ID of the tab's link.
 */
function get_tab_link_id( $tab ) {
	return 'very-basic-seo-tab-' . $tab;
}

/**
 * Get the HTML ID of a tab's panel.
 *
 * @param string $tab Tab slug.
 * @return string HTML ID of the tab's panel.
 */
function get_tab_panel_id( $tab ) {
	return 'very-basic-seo-panel-' . $tab;
}

/**
 * Get the sections of features that have no settings yet.
 *
 * The sections have no fields: they render a note in place of their settings.
 *
 * @return array[] {
 *     Sections, keyed by section ID.
 *
 *     @type string $tab   Tab slug of the section.
 *     @type string $title Title of the section.
 *     @type string $note  Note describing what is not implemented.
 * }
 */
function get_unimplemented_sections() {
	return array(
		'very_basic_seo_verification' => array(
			'tab'   => 'general',
			'title' => __( 'Search engine verification', 'very-basic-seo' ),
			'note'  => __( 'Verification tags for search engine webmaster tools are not implemented. They are planned as a filter or a constant rather than a setting.', 'very-basic-seo' ),
		),
	);
}

/**
 * Mark a field's arguments as a feature that is not implemented.
 *
 * The field is saved like any other: the note and the styling of its row say
 * that nothing reads it yet.
 *
 * @param array $args Field arguments.
 * @return array Field arguments, marked as not implemented.
 */
function unimplemented( $args ) {
	$args['class']         = 'very-basic-seo-not-implemented-row';
	$args['unimplemented'] = true;

	return $args;
}

/**
 * Register the settings page's sections and fields.
 *
 * The sections are registered in the order they appear in their tab.
 */
function register_settings_fields() {
	register_general_fields();
	register_post_types_fields();
	register_taxonomies_fields();
	register_archives_fields();
	register_social_fields();
}

/**
 * Mark a field as belonging to one site representation.
 *
 * The settings page's script shows the fields of the representation that is
 * chosen and hides the rest. Without the script every field is shown, and a
 * hidden field is still submitted, so nothing is lost either way.
 *
 * @param array  $args           Field arguments.
 * @param string $representation Representation the field belongs to, a key of
 *                               `get_site_representations()`.
 * @return array The field arguments, with the class the script reads.
 */
function represents( $args, $representation ) {
	$classes = isset( $args['class'] ) ? $args['class'] . ' ' : '';

	$args['class'] = $classes . 'very-basic-seo-represents-' . $representation;

	return $args;
}

/**
 * Register a section describing a feature that has no settings yet.
 *
 * @param string $section_id ID of the section, a key of `get_unimplemented_sections()`.
 */
function register_unimplemented_section( $section_id ) {
	$sections = get_unimplemented_sections();

	if ( ! isset( $sections[ $section_id ] ) ) {
		return;
	}

	add_settings_section(
		$section_id,
		$sections[ $section_id ]['title'],
		__NAMESPACE__ . '\\render_unimplemented_section',
		get_tab_page_slug( $sections[ $section_id ]['tab'] )
	);
}

/**
 * Register the general tab's sections and fields.
 */
function register_general_fields() {
	$page = get_tab_page_slug( 'general' );

	add_settings_section(
		'very_basic_seo_titles',
		__( 'Titles', 'very-basic-seo' ),
		'__return_null',
		$page
	);

	add_settings_field(
		'very_basic_seo_title_separator',
		__( 'Title separator', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_radio_field',
		$page,
		'very_basic_seo_titles',
		array(
			'setting'     => 'title_separator',
			'options'     => array_combine( get_title_separators(), get_title_separators() ),
			'legend'      => __( 'Title separator', 'very-basic-seo' ),
			'description' => __( 'The symbol the %%sep%% variable is replaced with.', 'very-basic-seo' ),
		)
	);

	add_settings_field(
		'very_basic_seo_home_title',
		__( 'Home page title', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_text_field',
		$page,
		'very_basic_seo_titles',
		array(
			'label_for'    => 'very_basic_seo_home_title',
			'setting'      => 'home_title',
			'placeholders' => 'home',
			'description'  => __( 'The title of the front page, whether it displays the latest posts or a static page.', 'very-basic-seo' ),
		)
	);

	add_settings_section(
		'very_basic_seo_meta_descriptions',
		__( 'Meta descriptions', 'very-basic-seo' ),
		'__return_null',
		$page
	);

	add_settings_field(
		'very_basic_seo_home_description',
		__( 'Home page description', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_textarea_field',
		$page,
		'very_basic_seo_meta_descriptions',
		array(
			'label_for'    => 'very_basic_seo_home_description',
			'setting'      => 'home_description',
			'placeholders' => 'home',
			'description'  => __( 'The meta description of the front page. When empty, the site tagline is used if the front page displays the latest posts, or the page excerpt if it displays a static page.', 'very-basic-seo' ),
		)
	);

	add_settings_section(
		'very_basic_seo_home_sharing',
		__( 'Home page sharing', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_home_sharing_section',
		$page
	);

	add_settings_field(
		'very_basic_seo_home_og_title',
		__( 'Share title', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_text_field',
		$page,
		'very_basic_seo_home_sharing',
		array(
			'label_for'    => 'very_basic_seo_home_og_title',
			'setting'      => 'home_og_title',
			'placeholders' => 'home',
			'description'  => __( 'The title the front page is shared with. When empty, its SEO title is used.', 'very-basic-seo' ),
		)
	);

	add_settings_field(
		'very_basic_seo_home_og_description',
		__( 'Share description', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_textarea_field',
		$page,
		'very_basic_seo_home_sharing',
		array(
			'label_for'    => 'very_basic_seo_home_og_description',
			'setting'      => 'home_og_description',
			'placeholders' => 'home',
			'description'  => __( 'The description the front page is shared with. When empty, its meta description is used.', 'very-basic-seo' ),
		)
	);

	add_settings_field(
		'very_basic_seo_home_share_image',
		__( 'Share image', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_media_field',
		$page,
		'very_basic_seo_home_sharing',
		array(
			'label_for'   => 'very_basic_seo_home_share_image',
			'setting'     => 'home_share_image',
			'description' => __( 'The image the front page is shared with. When empty, the default image of the social settings is used.', 'very-basic-seo' ),
		)
	);

	add_settings_section(
		'very_basic_seo_knowledge_graph',
		__( 'Knowledge Graph and Schema.org', 'very-basic-seo' ),
		'__return_null',
		$page
	);

	add_settings_field(
		'very_basic_seo_site_represents',
		__( 'This site represents', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_radio_field',
		$page,
		'very_basic_seo_knowledge_graph',
		array(
			'setting'     => 'site_represents',
			'options'     => get_site_representations(),
			'legend'      => __( 'This site represents', 'very-basic-seo' ),
			'description' => __( 'Whether the structured data describes an organisation or a person. A person is a user of this site, so their name, their biography and their social profiles are the ones on their user profile screen.', 'very-basic-seo' ),
		)
	);

	add_settings_field(
		'very_basic_seo_person_user_id',
		__( 'The person', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_user_field',
		$page,
		'very_basic_seo_knowledge_graph',
		represents(
			array(
				'label_for'   => 'very_basic_seo_person_user_id',
				'setting'     => 'person_user_id',
				'description' => __( 'The user the site represents. Should the user be deleted, whoever takes their posts represents the site instead.', 'very-basic-seo' ),
			),
			'person'
		)
	);

	add_settings_field(
		'very_basic_seo_person_image',
		__( 'The person\'s picture', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_media_field',
		$page,
		'very_basic_seo_knowledge_graph',
		represents(
			array(
				'label_for'   => 'very_basic_seo_person_image',
				'setting'     => 'person_image',
				'description' => __( 'A picture of the person the site represents. When empty, their avatar is used.', 'very-basic-seo' ),
			),
			'person'
		)
	);

	add_settings_field(
		'very_basic_seo_organization_name',
		__( 'Organisation name', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_text_field',
		$page,
		'very_basic_seo_knowledge_graph',
		represents(
			array(
				'label_for'   => 'very_basic_seo_organization_name',
				'setting'     => 'organization_name',
				'description' => __( 'The name of the organisation the site represents. When empty, the site title is used.', 'very-basic-seo' ),
			),
			'organization'
		)
	);

	add_settings_field(
		'very_basic_seo_organization_logo',
		__( 'Organisation logo', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_media_field',
		$page,
		'very_basic_seo_knowledge_graph',
		represents(
			array(
				'label_for' => 'very_basic_seo_organization_logo',
				'setting'   => 'organization_logo',
			),
			'organization'
		)
	);

	register_unimplemented_section( 'very_basic_seo_verification' );
}

/**
 * Register the content type tab's sections and fields.
 *
 * Each supported post type has its own section.
 */
function register_post_types_fields() {
	$page = get_tab_page_slug( 'content-type' );

	add_settings_section(
		'very_basic_seo_post_types',
		__( 'Post types', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_post_types_section',
		$page
	);

	foreach ( Robots\get_supported_post_types() as $post_type ) {
		$post_type_object = get_post_type_object( $post_type );
		$section          = "very_basic_seo_post_type_{$post_type}";

		add_settings_section(
			$section,
			$post_type_object->labels->name,
			'__return_null',
			$page
		);

		add_settings_field(
			"very_basic_seo_noindex_post_types_{$post_type}",
			__( 'Search results', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_name_checkbox_field',
			$page,
			$section,
			array(
				'label_for' => "very_basic_seo_noindex_post_types_{$post_type}",
				'setting'   => 'noindex_post_types',
				'value'     => $post_type,
				/* translators: %s: Post type name, plural. */
				'label'     => sprintf( __( 'Hide %s from search engines', 'very-basic-seo' ), $post_type_object->labels->name ),
			)
		);

		add_settings_field(
			"very_basic_seo_post_type_titles_{$post_type}",
			__( 'SEO title', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_text_field',
			$page,
			$section,
			array(
				'label_for'    => "very_basic_seo_post_type_titles_{$post_type}",
				'setting'      => 'post_type_titles',
				'key'          => $post_type,
				'placeholders' => 'post',
			)
		);

		add_settings_field(
			"very_basic_seo_post_type_schema_types_{$post_type}",
			__( 'Structured data', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_select_field',
			$page,
			$section,
			array(
				'label_for'   => "very_basic_seo_post_type_schema_types_{$post_type}",
				'setting'     => 'post_type_schema_types',
				'key'         => $post_type,
				'options'     => get_schema_types(),
				/* translators: %s: Post type name, plural. */
				'description' => sprintf( __( 'How %s are described in the structured data of the pages they are read on.', 'very-basic-seo' ), $post_type_object->labels->name ),
			)
		);

		add_settings_field(
			"very_basic_seo_post_type_descriptions_{$post_type}",
			__( 'Meta description', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_textarea_field',
			$page,
			$section,
			array(
				'label_for'    => "very_basic_seo_post_type_descriptions_{$post_type}",
				'setting'      => 'post_type_descriptions',
				'key'          => $post_type,
				'placeholders' => 'post',
				'description'  => __( 'The description of posts of this type. The excerpt is the post\'s own, or a description made from its content.', 'very-basic-seo' ),
			)
		);

		add_settings_field(
			"very_basic_seo_post_type_share_images_{$post_type}",
			__( 'Share image', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_media_field',
			$page,
			$section,
			array(
				'label_for'   => "very_basic_seo_post_type_share_images_{$post_type}",
				'setting'     => 'post_type_share_images',
				'key'         => $post_type,
				'description' => sprintf(
					/* translators: %s: Post type name, plural. */
					__( 'The image %s are shared with when they have no image or featured image of their own. When empty, the default image of the social settings is used.', 'very-basic-seo' ),
					$post_type_object->labels->name
				),
			)
		);
	}
}

/**
 * Register the taxonomies tab's sections and fields.
 *
 * Each supported taxonomy has its own section.
 */
function register_taxonomies_fields() {
	$page = get_tab_page_slug( 'taxonomies' );

	add_settings_section(
		'very_basic_seo_taxonomies',
		__( 'Taxonomies', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_taxonomies_section',
		$page
	);

	foreach ( get_supported_taxonomies() as $taxonomy ) {
		$taxonomy_object = get_taxonomy( $taxonomy );
		$section         = "very_basic_seo_taxonomy_{$taxonomy}";

		add_settings_section(
			$section,
			$taxonomy_object->labels->name,
			'__return_null',
			$page
		);

		add_settings_field(
			"very_basic_seo_noindex_taxonomies_{$taxonomy}",
			__( 'Search results', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_name_checkbox_field',
			$page,
			$section,
			array(
				'label_for' => "very_basic_seo_noindex_taxonomies_{$taxonomy}",
				'setting'   => 'noindex_taxonomies',
				'value'     => $taxonomy,
				/* translators: %s: Taxonomy name, plural. */
				'label'     => sprintf( __( 'Hide %s archives from search engines', 'very-basic-seo' ), $taxonomy_object->labels->name ),
			)
		);

		add_settings_field(
			"very_basic_seo_taxonomy_titles_{$taxonomy}",
			__( 'SEO title', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_text_field',
			$page,
			$section,
			array(
				'label_for'    => "very_basic_seo_taxonomy_titles_{$taxonomy}",
				'setting'      => 'taxonomy_titles',
				'key'          => $taxonomy,
				'placeholders' => 'taxonomy',
			)
		);

		add_settings_field(
			"very_basic_seo_taxonomy_descriptions_{$taxonomy}",
			__( 'Meta description', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_textarea_field',
			$page,
			$section,
			array(
				'label_for'    => "very_basic_seo_taxonomy_descriptions_{$taxonomy}",
				'setting'      => 'taxonomy_descriptions',
				'key'          => $taxonomy,
				'placeholders' => 'taxonomy',
				'description'  => __( 'The description of terms of this taxonomy. The term description is the term\'s own.', 'very-basic-seo' ),
			)
		);
	}
}

/**
 * Register the archives tab's sections and fields.
 */
function register_archives_fields() {
	$page = get_tab_page_slug( 'archives' );

	add_settings_section(
		'very_basic_seo_archives',
		__( 'Archives', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_archives_section',
		$page
	);

	add_settings_field(
		'very_basic_seo_noindex_paged_archives',
		__( 'Paged archives', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_checkbox_field',
		$page,
		'very_basic_seo_archives',
		array(
			'label_for'   => 'very_basic_seo_noindex_paged_archives',
			'setting'     => 'noindex_paged_archives',
			'label'       => __( 'Hide every page after the first from search engines', 'very-basic-seo' ),
			'description' => __( 'Applies to every archive, including the posts page: only the first page of an archive is offered to search engines. Individual archives have no setting of their own.', 'very-basic-seo' ),
		)
	);

	foreach ( get_archive_settings() as $name => $archive_setting ) {
		$section = "very_basic_seo_{$name}";
		$key     = $archive_setting['key'];

		add_settings_section(
			$section,
			$archive_setting['title'],
			'__return_null',
			$page
		);

		add_settings_field(
			"very_basic_seo_{$name}",
			__( 'Search results', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_checkbox_field',
			$page,
			$section,
			array(
				'label_for' => "very_basic_seo_{$name}",
				'setting'   => $name,
				'label'     => $archive_setting['label'],
			)
		);

		add_settings_field(
			"very_basic_seo_archive_titles_{$key}",
			__( 'SEO title', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_text_field',
			$page,
			$section,
			array(
				'label_for'    => "very_basic_seo_archive_titles_{$key}",
				'setting'      => 'archive_titles',
				'key'          => $key,
				'placeholders' => $archive_setting['context'],
			)
		);

		add_settings_field(
			"very_basic_seo_archive_descriptions_{$key}",
			__( 'Meta description', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_textarea_field',
			$page,
			$section,
			array(
				'label_for'    => "very_basic_seo_archive_descriptions_{$key}",
				'setting'      => 'archive_descriptions',
				'key'          => $key,
				'placeholders' => $archive_setting['context'],
			)
		);
	}

	foreach ( get_archive_post_types() as $post_type ) {
		$post_type_object = get_post_type_object( $post_type );
		$section          = "very_basic_seo_post_type_archive_{$post_type}";

		add_settings_section(
			$section,
			/* translators: %s: Post type name, plural. */
			sprintf( __( '%s archive', 'very-basic-seo' ), $post_type_object->labels->name ),
			'__return_null',
			$page
		);

		add_settings_field(
			"very_basic_seo_noindex_post_type_archives_{$post_type}",
			__( 'Search results', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_name_checkbox_field',
			$page,
			$section,
			array(
				'label_for' => "very_basic_seo_noindex_post_type_archives_{$post_type}",
				'setting'   => 'noindex_post_type_archives',
				'value'     => $post_type,
				/* translators: %s: Post type name, plural. */
				'label'     => sprintf( __( 'Hide the %s archive from search engines', 'very-basic-seo' ), $post_type_object->labels->name ),
			)
		);

		add_settings_field(
			"very_basic_seo_post_type_archive_titles_{$post_type}",
			__( 'SEO title', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_text_field',
			$page,
			$section,
			array(
				'label_for'    => "very_basic_seo_post_type_archive_titles_{$post_type}",
				'setting'      => 'post_type_archive_titles',
				'key'          => $post_type,
				'placeholders' => 'post_type_archive',
			)
		);

		add_settings_field(
			"very_basic_seo_post_type_archive_descriptions_{$post_type}",
			__( 'Meta description', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_textarea_field',
			$page,
			$section,
			array(
				'label_for'    => "very_basic_seo_post_type_archive_descriptions_{$post_type}",
				'setting'      => 'post_type_archive_descriptions',
				'key'          => $post_type,
				'placeholders' => 'post_type_archive',
			)
		);

		add_settings_field(
			"very_basic_seo_post_type_archive_share_images_{$post_type}",
			__( 'Share image', 'very-basic-seo' ),
			__NAMESPACE__ . '\\render_media_field',
			$page,
			$section,
			array(
				'label_for'   => "very_basic_seo_post_type_archive_share_images_{$post_type}",
				'setting'     => 'post_type_archive_share_images',
				'key'         => $post_type,
				'description' => sprintf(
					/* translators: %s: Post type name, plural. */
					__( 'The image the %s archive is shared with. When empty, the share image of the post type is used, then the default image of the social settings.', 'very-basic-seo' ),
					$post_type_object->labels->name
				),
			)
		);
	}

	add_settings_section(
		'very_basic_seo_users_sitemap',
		__( 'Users sitemap', 'very-basic-seo' ),
		'__return_null',
		$page
	);

	add_settings_field(
		'very_basic_seo_remove_single_author_users_sitemap',
		__( 'Single author sites', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_checkbox_field',
		$page,
		'very_basic_seo_users_sitemap',
		array(
			'label_for'   => 'very_basic_seo_remove_single_author_users_sitemap',
			'setting'     => 'remove_single_author_users_sitemap',
			'label'       => __( 'Leave the users sitemap out on sites with one author', 'very-basic-seo' ),
			'description' => __( 'The users sitemap repeats the home page on a site with a single author. It is already left out when author archives are hidden from search engines.', 'very-basic-seo' ),
		)
	);
}

/**
 * Register the social tab's sections and fields.
 */
function register_social_fields() {
	$page = get_tab_page_slug( 'social' );

	add_settings_section(
		'very_basic_seo_open_graph',
		__( 'Open Graph', 'very-basic-seo' ),
		'__return_null',
		$page
	);

	add_settings_field(
		'very_basic_seo_opengraph',
		__( 'Open Graph tags', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_checkbox_field',
		$page,
		'very_basic_seo_open_graph',
		array(
			'label_for'   => 'very_basic_seo_opengraph',
			'setting'     => 'opengraph',
			'label'       => __( 'Output Open Graph tags', 'very-basic-seo' ),
			'description' => __( 'The title, description, URL, type and site name of the page being viewed.', 'very-basic-seo' ),
		)
	);

	add_settings_field(
		'very_basic_seo_default_share_image',
		__( 'Default image', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_media_field',
		$page,
		'very_basic_seo_open_graph',
		array(
			'label_for'   => 'very_basic_seo_default_share_image',
			'setting'     => 'default_share_image',
			'description' => sprintf(
				/* translators: 1: Width of the share image size in pixels, eg 1200. 2: Height of the share image size in pixels, eg 630. */
				__( 'The image shared for pages without a featured image. When empty, the site icon is used. Share images are cropped to %1$d by %2$d pixels.', 'very-basic-seo' ),
				Social\IMAGE_WIDTH,
				Social\IMAGE_HEIGHT
			),
		)
	);

	add_settings_section(
		'very_basic_seo_cards',
		__( 'Cards', 'very-basic-seo' ),
		'__return_null',
		$page
	);

	add_settings_field(
		'very_basic_seo_twitter_cards',
		__( 'Card tags', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_checkbox_field',
		$page,
		'very_basic_seo_cards',
		array(
			'label_for' => 'very_basic_seo_twitter_cards',
			'setting'   => 'twitter_cards',
			'label'     => __( 'Output card tags', 'very-basic-seo' ),
		)
	);

	add_settings_field(
		'very_basic_seo_twitter_card_type',
		__( 'Card type', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_select_field',
		$page,
		'very_basic_seo_cards',
		array(
			'label_for' => 'very_basic_seo_twitter_card_type',
			'setting'   => 'twitter_card_type',
			'options'   => get_twitter_card_types(),
		)
	);

	add_settings_section(
		'very_basic_seo_social_profiles',
		__( 'Social profiles', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_social_profiles_section',
		$page
	);

	foreach ( Social\Networks\get_profile_labels() as $profile => $label ) {
		add_settings_field(
			"very_basic_seo_social_profiles_{$profile}",
			$label,
			__NAMESPACE__ . '\\render_text_field',
			$page,
			'very_basic_seo_social_profiles',
			array(
				'label_for' => "very_basic_seo_social_profiles_{$profile}",
				'setting'   => 'social_profiles',
				'key'       => $profile,
				'type'      => 'url',
			)
		);
	}
}

/**
 * Get the name a field is submitted under.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string $setting Setting name.
 *     @type string $key     Optional. Key of the setting the field stores.
 * }
 * @return string Name of the field.
 */
function get_field_name( $args ) {
	$name = OPTION_NAME . '[' . $args['setting'] . ']';

	if ( isset( $args['key'] ) ) {
		$name .= '[' . $args['key'] . ']';
	}

	return $name;
}

/**
 * Get the value of a field.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string $setting Setting name.
 *     @type string $key     Optional. Key of the setting the field stores.
 * }
 * @return mixed The field's value, an empty string when it has none.
 */
function get_field_value( $args ) {
	if ( isset( $args['key'] ) && isset( get_template_settings()[ $args['setting'] ] ) ) {
		return get_template( $args['setting'], $args['key'] );
	}

	$resolvers = get_resolved_settings();

	if ( isset( $args['key'] ) && isset( $resolvers[ $args['setting'] ] ) ) {
		return call_user_func( $resolvers[ $args['setting'] ], $args['key'] );
	}

	$value = get_setting( $args['setting'] );

	if ( isset( $args['key'] ) ) {
		$value = is_array( $value ) && isset( $value[ $args['key'] ] ) ? $value[ $args['key'] ] : '';
	}

	return $value;
}

/**
 * Render a text field.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string $label_for ID of the input.
 *     @type string $setting   Setting name.
 *     @type string $key       Optional. Key of the setting the field stores.
 *     @type string $type      Optional. Type of the input. Default text.
 * }
 */
function render_text_field( $args ) {
	$type = isset( $args['type'] ) ? $args['type'] : 'text';
	?>
	<input
		type="<?php echo esc_attr( $type ); ?>"
		id="<?php echo esc_attr( $args['label_for'] ); ?>"
		name="<?php echo esc_attr( get_field_name( $args ) ); ?>"
		value="<?php echo esc_attr( get_field_value( $args ) ); ?>"
		class="regular-text"
	/>
	<?php
	render_placeholder_picker( $args );
	render_field_description( $args );
}

/**
 * Render a textarea field.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string $label_for ID of the textarea.
 *     @type string $setting   Setting name.
 *     @type string $key       Optional. Key of the setting the field stores.
 * }
 */
function render_textarea_field( $args ) {
	?>
	<textarea
		id="<?php echo esc_attr( $args['label_for'] ); ?>"
		name="<?php echo esc_attr( get_field_name( $args ) ); ?>"
		class="large-text"
		rows="3"
	><?php echo esc_textarea( get_field_value( $args ) ); ?></textarea>
	<?php
	render_placeholder_picker( $args );
	render_field_description( $args );
}

/**
 * Render a checkbox field.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string $label_for ID of the checkbox.
 *     @type string $setting   Setting name.
 *     @type string $label     Label of the checkbox.
 * }
 */
function render_checkbox_field( $args ) {
	?>
	<label for="<?php echo esc_attr( $args['label_for'] ); ?>">
		<input
			type="checkbox"
			id="<?php echo esc_attr( $args['label_for'] ); ?>"
			name="<?php echo esc_attr( get_field_name( $args ) ); ?>"
			value="1"
			<?php checked( (bool) get_field_value( $args ) ); ?>
		/>
		<?php echo esc_html( $args['label'] ); ?>
	</label>
	<?php
	render_field_description( $args );
}

/**
 * Render a checkbox of a setting storing a list of names.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string $label_for ID of the checkbox.
 *     @type string $setting   Setting name.
 *     @type string $value     Value of the checkbox, a post type or taxonomy name.
 *     @type string $label     Label of the checkbox.
 * }
 */
function render_name_checkbox_field( $args ) {
	$names = get_setting( $args['setting'] );
	$names = is_array( $names ) ? $names : array();
	?>
	<label for="<?php echo esc_attr( $args['label_for'] ); ?>">
		<input
			type="checkbox"
			id="<?php echo esc_attr( $args['label_for'] ); ?>"
			name="<?php echo esc_attr( OPTION_NAME . '[' . $args['setting'] . '][]' ); ?>"
			value="<?php echo esc_attr( $args['value'] ); ?>"
			<?php checked( in_array( $args['value'], $names, true ) ); ?>
		/>
		<?php echo esc_html( $args['label'] ); ?>
	</label>
	<?php
	render_field_description( $args );
}

/**
 * Render a field of radio buttons.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string   $setting Setting name.
 *     @type string[] $options Labels, keyed by value.
 *     @type string   $legend  Legend of the field.
 * }
 */
function render_radio_field( $args ) {
	$value = get_field_value( $args );
	$index = 0;
	?>
	<fieldset>
		<legend class="screen-reader-text"><?php echo esc_html( $args['legend'] ); ?></legend>
		<?php foreach ( $args['options'] as $option => $label ) : ?>
			<?php $id = "very_basic_seo_{$args['setting']}_" . ( $index++ ); ?>
			<label class="very-basic-seo-radio" for="<?php echo esc_attr( $id ); ?>">
				<input
					type="radio"
					id="<?php echo esc_attr( $id ); ?>"
					name="<?php echo esc_attr( get_field_name( $args ) ); ?>"
					value="<?php echo esc_attr( $option ); ?>"
					<?php checked( $option, $value ); ?>
				/>
				<?php echo esc_html( $label ); ?>
			</label>
		<?php endforeach; ?>
	</fieldset>
	<?php
	render_field_description( $args );
}

/**
 * Render a select field.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string   $label_for ID of the select.
 *     @type string   $setting   Setting name.
 *     @type string[] $options   Labels, keyed by value.
 * }
 */
function render_select_field( $args ) {
	$value = get_field_value( $args );
	?>
	<select
		id="<?php echo esc_attr( $args['label_for'] ); ?>"
		name="<?php echo esc_attr( get_field_name( $args ) ); ?>"
	>
		<?php foreach ( $args['options'] as $option => $label ) : ?>
			<option value="<?php echo esc_attr( $option ); ?>" <?php selected( $option, $value ); ?>>
				<?php echo esc_html( $label ); ?>
			</option>
		<?php endforeach; ?>
	</select>
	<?php
	render_field_description( $args );
}

/**
 * Render a field choosing a user.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string $label_for   ID of the field.
 *     @type string $setting     Setting name.
 *     @type string $description Optional. Description of the field.
 * }
 */
function render_user_field( $args ) {
	wp_dropdown_users(
		array(
			'id'                => $args['label_for'],
			'name'              => get_field_name( $args ),
			'selected'          => (int) get_field_value( $args ),

			// A user the dropdown would not list is still the one chosen.
			'include_selected'  => true,
			'show_option_none'  => __( 'No user chosen', 'very-basic-seo' ),
			'option_none_value' => 0,
		)
	);

	render_field_description( $args );
}

/**
 * Render a field storing an image from the media library.
 *
 * The image is chosen by the settings page's script. Without it the field
 * keeps the image that is stored.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string $label_for ID of the input storing the attachment ID.
 *     @type string $setting   Setting name.
 * }
 */
function render_media_field( $args ) {
	$attachment_id = (int) get_field_value( $args );
	$image         = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'medium' ) : '';
	?>
	<div class="very-basic-seo-media">
		<input
			type="hidden"
			id="<?php echo esc_attr( $args['label_for'] ); ?>"
			name="<?php echo esc_attr( get_field_name( $args ) ); ?>"
			value="<?php echo esc_attr( (string) $attachment_id ); ?>"
		/>
		<img
			class="very-basic-seo-media-preview"
			src="<?php echo esc_url( $image ); ?>"
			alt=""
			<?php echo esc_attr( $image ? '' : 'hidden' ); ?>
		/>
		<p>
			<button type="button" class="button very-basic-seo-media-choose">
				<?php esc_html_e( 'Choose image', 'very-basic-seo' ); ?>
			</button>
			<button type="button" class="button-link very-basic-seo-media-remove" <?php echo esc_attr( $image ? '' : 'hidden' ); ?>>
				<?php esc_html_e( 'Remove image', 'very-basic-seo' ); ?>
			</button>
		</p>
	</div>
	<?php
	render_field_description( $args );
}

/**
 * Render a field's placeholder picker.
 *
 * The placeholders of the field's context are listed, each a button that the
 * settings page's script inserts into the field. Without the script the list
 * is shown and the placeholders are typed.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string $label_for    ID of the field's control.
 *     @type string $placeholders Optional. Placeholder context of the field.
 * }
 */
function render_placeholder_picker( $args ) {
	if ( empty( $args['placeholders'] ) ) {
		return;
	}

	$placeholders = Placeholders\get_context_placeholders( $args['placeholders'] );

	if ( ! $placeholders ) {
		return;
	}

	$list_id = $args['label_for'] . '_variables';
	?>
	<div class="very-basic-seo-variables">
		<button
			type="button"
			class="button very-basic-seo-variables-toggle"
			aria-expanded="true"
			aria-controls="<?php echo esc_attr( $list_id ); ?>"
			data-very-basic-seo-field="<?php echo esc_attr( $args['label_for'] ); ?>"
			hidden
		>
			<?php esc_html_e( 'Insert variable', 'very-basic-seo' ); ?>
		</button>
		<ul class="very-basic-seo-variables-list" id="<?php echo esc_attr( $list_id ); ?>">
			<?php foreach ( $placeholders as $name => $placeholder ) : ?>
				<li>
					<button
						type="button"
						class="button-link very-basic-seo-variable"
						data-very-basic-seo-variable="<?php echo esc_attr( Placeholders\get_token( $name ) ); ?>"
					>
						<code><?php echo esc_html( Placeholders\get_token( $name ) ); ?></code>
						<span class="very-basic-seo-variable-label"><?php echo esc_html( $placeholder['label'] ); ?></span>
					</button>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
}

/**
 * Render a field's description.
 *
 * @param array $args {
 *     Field arguments.
 *
 *     @type string $description Optional. Description of the field.
 * }
 */
function render_field_description( $args ) {
	if ( empty( $args['description'] ) ) {
		return;
	}
	?>
	<p class="description"><?php echo esc_html( $args['description'] ); ?></p>
	<?php
}

/**
 * Render the note of a section describing a feature that has no settings yet.
 *
 * @param array $section {
 *     The section, as passed by `do_settings_sections()`.
 *
 *     @type string $id ID of the section.
 * }
 */
function render_unimplemented_section( $section ) {
	$sections = get_unimplemented_sections();

	if ( ! isset( $sections[ $section['id'] ] ) ) {
		return;
	}

	render_unimplemented_note( $sections[ $section['id'] ]['note'] );
}

/**
 * Render a note about a feature that is not implemented.
 *
 * @param string $note The note.
 */
function render_unimplemented_note( $note ) {
	?>
	<p class="very-basic-seo-not-implemented"><?php echo esc_html( $note ); ?></p>
	<?php
}

/**
 * Render the description of the post types section.
 */
function render_post_types_section() {
	?>
	<p><?php esc_html_e( 'Posts of hidden post types are output with a noindex robots meta tag and left out of the sitemaps. Individual posts can override their post type\'s setting in the block editor.', 'very-basic-seo' ); ?></p>
	<?php
}

/**
 * Render the description of the home page sharing section.
 */
function render_home_sharing_section() {
	?>
	<p><?php esc_html_e( 'What the front page is shared with on social networks. These settings are used whether the front page displays the latest posts or a static page, and take the place of a static page\'s own sharing settings.', 'very-basic-seo' ); ?></p>
	<?php
}

/**
 * Render the description of the taxonomies section.
 */
function render_taxonomies_section() {
	?>
	<p><?php esc_html_e( 'Post formats are on the archives tab.', 'very-basic-seo' ); ?></p>
	<?php
}

/**
 * Render the description of the archives section.
 */
function render_archives_section() {
	?>
	<p><?php esc_html_e( 'Hidden archives are output with a noindex robots meta tag. Individual posts can be hidden from search engines in the block editor.', 'very-basic-seo' ); ?></p>
	<?php
}

/**
 * Render the description of the social profiles section.
 */
function render_social_profiles_section() {
	?>
	<p><?php esc_html_e( 'The profiles of the organisation or person the site represents. They are linked from the front page, the Facebook page is named as the publisher of a post, the X account is named on a card, and the Mastodon account is credited as the author of a post.', 'very-basic-seo' ); ?></p>
	<p><?php esc_html_e( 'The X and Mastodon accounts credit the author of a post, so a user with profiles of their own is credited on theirs instead. Those are on the user\'s profile screen.', 'very-basic-seo' ); ?></p>
	<p><?php esc_html_e( 'Mastodon only shows the credit once the account has allowed this site\'s domain, under Profile, then Verification, then Author attribution.', 'very-basic-seo' ); ?></p>
	<?php
	render_represented_person_notice();
}

/**
 * Render the notes about the user a site represents.
 *
 * The profiles of the Social tab always name the site on a shared page. They
 * describe who the site is as well, until the site is set to represent one of
 * its users: that user's own profiles describe them instead.
 *
 * Both notes are always rendered, and the settings page's script chooses
 * between them as the representation and the chosen user change, so the Social
 * tab describes what is on the General tab before the settings are saved.
 * Each is rendered hidden unless the settings, as saved, call for it, which is
 * how they are left without the script.
 *
 * The link to the user is built rather than taken from `get_edit_user_link()`,
 * so the script can rebuild it for another user from one template:
 * `user-edit.php` serves a user their own profile as readily as anyone's.
 */
function render_represented_person_notice() {
	$is_person = 'person' === get_setting( 'site_represents' );
	$user_id   = (int) get_setting( 'person_user_id' );
	$user      = $user_id ? get_userdata( $user_id ) : false;

	// The note each is, rendered hidden unless the saved settings call for it.
	$named   = $is_person && $user ? '' : 'hidden';
	$unnamed = $is_person && ! $user ? '' : 'hidden';
	?>
	<div
		class="notice notice-warning inline very-basic-seo-no-person-notice"
		<?php echo esc_attr( $unnamed ); ?>
	>
		<p><?php esc_html_e( 'This site represents a person, but no user is chosen for it. Choose one under Knowledge Graph and Schema.org, on the General tab.', 'very-basic-seo' ); ?></p>
	</div>

	<div
		class="notice notice-info inline very-basic-seo-person-notice"
		data-user-link="<?php echo esc_url( admin_url( 'user-edit.php' ) ); ?>"
		<?php echo esc_attr( $named ); ?>
	>
		<p>
			<?php
			printf(
				/* translators: %s: Link to the represented user's profile, with their display name as the text. */
				esc_html__( 'This site represents %s, so their own social profiles are used wherever the site names an account. The profiles here answer for each one they have left empty.', 'very-basic-seo' ),
				sprintf(
					'<a class="very-basic-seo-person-link" href="%1$s">%2$s</a>',
					esc_url( get_represented_user_link( $user_id ) ),
					esc_html( $user ? $user->display_name : '' )
				)
			);
			?>
		</p>
	</div>
	<?php
}

/**
 * Get the link to a user's profile screen.
 *
 * @param int $user_id ID of the user.
 * @return string The link, an empty string when there is no user.
 */
function get_represented_user_link( $user_id ) {
	return $user_id ? add_query_arg( 'user_id', $user_id, admin_url( 'user-edit.php' ) ) : '';
}

/**
 * Get the files `@wordpress/build` generates for the settings page.
 *
 * The routes and the page shown inside the admin. The build generates a
 * second page as well, which takes over the whole screen for any request of
 * the page's id. That one is left out: the id is the slug of the form this
 * file renders, see PAGE_SLUG.
 *
 * @return string[] Paths of the files.
 */
function get_boot_page_files() {
	return array(
		Editor\get_build_dir() . 'routes.php',
		Editor\get_build_dir() . 'pages/' . BOOT_PAGE_ID . '/page-wp-admin.php',
	);
}

/**
 * Get the asset file of the script module rendering the settings page.
 *
 * @return array|false {
 *     The asset data, false if the page has not been built.
 *
 *     @type string[] $dependencies Handles of the scripts the module reads from.
 *     @type string   $version      Hash of the module.
 * }
 */
function get_boot_page_asset() {
	$asset_file = Editor\get_build_dir() . 'routes/settings/content.min.asset.php';

	return file_exists( $asset_file ) ? require $asset_file : false;
}

/**
 * Whether the settings page built by `@wordpress/build` can be shown.
 *
 * It can when the page has been built and WordPress provides what it runs
 * on: script modules, the boot package and every script the page reads from.
 * What WordPress provides is tested for rather than read off its version.
 *
 * @return bool Whether the page can be shown.
 */
function is_boot_page_available() {
	$asset = get_boot_page_asset();

	$available = $asset
		&& function_exists( 'wp_register_script_module' )
		&& file_exists( ABSPATH . WPINC . '/js/dist/script-modules/boot/index.min.asset.php' )
		&& ! array_filter(
			array_merge(
				array_map(
					static function ( $file ) {
						return ! file_exists( $file );
					},
					get_boot_page_files()
				),
				array_map(
					static function ( $handle ) {
						return ! wp_script_is( $handle, 'registered' );
					},
					$asset['dependencies']
				)
			)
		);

	/**
	 * Filters whether the settings page is the one built on the boot package.
	 *
	 * The page can only be turned off: where it is not available, the form
	 * is shown whatever the filter returns.
	 *
	 * @param bool $use_boot_page Whether to show the page. Default true.
	 */
	return $available && apply_filters( 'very_basic_seo_use_boot_settings_page', true );
}

/**
 * Get the slug of the settings page.
 *
 * @return string The slug.
 */
function get_page_slug() {
	return is_boot_page_available() ? BOOT_PAGE_SLUG : PAGE_SLUG;
}

/**
 * Register the settings page under the Settings menu.
 *
 * @return string|false The page's hook suffix, false if the user lacks the capability.
 */
function register_settings_page() {
	if ( ! is_boot_page_available() ) {
		return add_options_page(
			__( 'Very Basic SEO', 'very-basic-seo' ),
			__( 'Very Basic SEO', 'very-basic-seo' ),
			CAPABILITY,
			PAGE_SLUG,
			__NAMESPACE__ . '\\render_settings_page'
		);
	}

	foreach ( get_boot_page_files() as $file ) {
		require_once $file;
	}

	return add_options_page(
		__( 'Very Basic SEO', 'very-basic-seo' ),
		__( 'Very Basic SEO', 'very-basic-seo' ),
		CAPABILITY,
		BOOT_PAGE_SLUG,
		'pwcc_very_basic_seo_wp_admin_render_page'
	);
}

/**
 * Get the hook suffix of the settings page.
 *
 * The suffix `add_options_page()` returns, without requiring the page to have
 * been registered.
 *
 * @return string Hook suffix of the settings page.
 */
function get_settings_page_hook_suffix() {
	return get_plugin_page_hookname( get_page_slug(), 'options-general.php' );
}

/**
 * Preload what the settings page built by `@wordpress/build` requests.
 *
 * The page reads the setting as soon as it starts, and then the images the
 * setting names, so the responses are printed with the page rather than
 * requested by it.
 *
 * @param array $paths REST API paths the page preloads.
 * @return array The paths, with the ones of the settings page.
 */
function preload_boot_page_settings( $paths ) {
	$paths[] = '/wp/v2/settings';

	// An image is an attachment, and the post types are read to look one up.
	$paths[] = '/wp/v2/types?context=view';

	$image_ids = array_merge(
		array(
			get_setting( 'person_image' ),
			get_setting( 'organization_logo' ),
			get_setting( 'default_share_image' ),
		),
		array_values( (array) get_setting( 'post_type_share_images' ) ),
		array_values( (array) get_setting( 'post_type_archive_share_images' ) )
	);

	foreach ( array_unique( array_filter( array_map( 'absint', $image_ids ) ) ) as $image_id ) {
		$paths[] = "/wp/v2/media/{$image_id}?context=edit";
	}

	return $paths;
}

/**
 * Enqueue what the settings page built by `@wordpress/build` needs.
 *
 * A script module can not depend on a script, and the build only loads the
 * scripts of the boot package. The ones the page reads from are loaded by a
 * script with no file of its own, which also carries the page's data: it is
 * available to the module as `veryBasicSeoSettings`.
 */
function enqueue_boot_page_assets() {
	$asset = get_boot_page_asset();

	if ( ! $asset ) {
		return;
	}

	// The images are chosen from the media library.
	wp_enqueue_media();

	wp_register_script( BOOT_DATA_HANDLE, false, $asset['dependencies'], $asset['version'], true );

	wp_add_inline_script(
		BOOT_DATA_HANDLE,
		'var veryBasicSeoSettings = ' . wp_json_encode( get_boot_page_data(), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES ) . ';'
	);

	wp_enqueue_script( BOOT_DATA_HANDLE );

	if ( function_exists( 'wp_set_script_module_translations' ) ) {
		wp_set_script_module_translations( BOOT_CONTENT_MODULE, 'very-basic-seo' );
	}
}

/**
 * Get the placeholders of a context, as the settings page offers them.
 *
 * @param string $context Placeholder context.
 * @return array[] {
 *     The placeholders, in the order they are offered.
 *
 *     @type string $token Token of the placeholder, eg `%%title%%`.
 *     @type string $label Label of the placeholder, eg `Title`.
 * }
 */
function get_boot_page_placeholders( $context ) {
	$placeholders = array();

	foreach ( Placeholders\get_context_placeholders( $context ) as $name => $placeholder ) {
		$placeholders[] = array(
			'token' => Placeholders\get_token( $name ),
			'label' => $placeholder['label'],
		);
	}

	return $placeholders;
}

/**
 * Get a list of options, as the settings page offers them.
 *
 * @param string[] $labels Labels, keyed by value.
 * @return array[] {
 *     The options.
 *
 *     @type string $value Value of the option.
 *     @type string $label Label of the option.
 * }
 */
function get_boot_page_options( $labels ) {
	$options = array();

	foreach ( $labels as $value => $label ) {
		$options[] = array(
			'value' => (string) $value,
			'label' => $label,
		);
	}

	return $options;
}

/**
 * Get what a preview of the settings page is a preview of.
 *
 * The settings page shows what a title and a description come to as a search
 * result. Templates come to nothing without a page to be the templates of,
 * so each preview is of one page of the site: the values of its placeholders
 * are the ones that page is rendered with.
 *
 * @param string   $context        Placeholder context of the page.
 * @param mixed    $queried_object The queried object of the page: a post, term, user or post type.
 * @param string   $label          Name of the page, eg the title of the post.
 * @param string   $url            URL of the page.
 * @param string[] $values         Optional. Values to use in place of the context's, keyed by token.
 * @return array {
 *     The page.
 *
 *     @type string   $label  Name of the page.
 *     @type string   $url    URL of the page.
 *     @type string[] $values Value of every placeholder of the context, keyed by token.
 * }
 */
function get_boot_page_preview( $context, $queried_object, $label, $url, $values = array() ) {
	return array(
		'label'  => (string) $label,
		'url'    => is_string( $url ) ? $url : home_url( '/' ),
		'values' => array_merge( Placeholders\get_context_values( $context, $queried_object ), $values ),
	);
}

/**
 * Get the post a post type is previewed with.
 *
 * @param string $post_type Post type name.
 * @return array|null The page, see `get_boot_page_preview()`. Null when the
 *                    post type has no published post.
 */
function get_boot_page_post_preview( $post_type ) {
	$posts = get_posts(
		array(
			'post_type'        => $post_type,
			'post_status'      => 'publish',
			'numberposts'      => 1,
			'suppress_filters' => false,
		)
	);

	if ( ! $posts ) {
		return null;
	}

	return get_boot_page_preview( 'post', $posts[0], get_the_title( $posts[0] ), get_permalink( $posts[0] ) );
}

/**
 * Get the term a taxonomy is previewed with.
 *
 * The term with the most posts, as the one most likely to be recognised.
 *
 * @param string $taxonomy Taxonomy name.
 * @param string $context  Placeholder context of the taxonomy's archives.
 * @return array|null The page, see `get_boot_page_preview()`. Null when the
 *                    taxonomy has no terms.
 */
function get_boot_page_term_preview( $taxonomy, $context ) {
	$terms = get_terms(
		array(
			'taxonomy'   => $taxonomy,
			'number'     => 1,
			'orderby'    => 'count',
			'order'      => 'DESC',
			'hide_empty' => false,
		)
	);

	if ( ! is_array( $terms ) || ! $terms ) {
		return null;
	}

	return get_boot_page_preview( $context, $terms[0], $terms[0]->name, get_term_link( $terms[0] ) );
}

/**
 * Get the page an archive is previewed with.
 *
 * The archive of this month, of the user looking at the settings, and of the
 * post format with the most posts. A site that has used no post format has
 * no archive of one to preview.
 *
 * @param string $key Archive key: date, author or post_format.
 * @return array|null The page, see `get_boot_page_preview()`. Null when the
 *                    archive has no page to preview.
 */
function get_boot_page_archive_preview( $key ) {
	if ( 'post_format' === $key ) {
		return get_boot_page_term_preview( 'post_format', 'post_format' );
	}

	if ( 'author' === $key ) {
		$user = wp_get_current_user();

		return get_boot_page_preview( 'author', $user, $user->display_name, get_author_posts_url( $user->ID ) );
	}

	if ( 'date' === $key ) {
		/* translators: Month archive date format. See https://www.php.net/manual/datetime.format.php */
		$month = wp_date( __( 'F Y', 'very-basic-seo' ) );

		return get_boot_page_preview(
			'date',
			null,
			$month,
			get_month_link( (int) wp_date( 'Y' ), (int) wp_date( 'n' ) ),
			// The date is read from the request, and this is not one for an archive.
			array( Placeholders\get_token( 'date' ) => $month )
		);
	}

	return null;
}

/**
 * Get the description the front page has when the setting gives it none.
 *
 * The site's tagline when the front page displays the latest posts, and the
 * description of the page when it displays a static one. See
 * `MetaDescription\get_meta_description()`.
 *
 * @return string The description.
 */
function get_default_home_description() {
	$page = 'page' === get_option( 'show_on_front' ) ? get_post( (int) get_option( 'page_on_front' ) ) : null;

	return $page
		? MetaDescription\get_post_description( $page )
		: MetaDescription\clean_description( get_option( 'blogdescription' ) );
}

/**
 * Get the data passed to the settings page built by `@wordpress/build`.
 *
 * What the page can not read from the setting: what there is to configure,
 * and what each setting falls back to while it is empty.
 *
 * @return array {
 *     Settings page data.
 *
 *     @type array    $site             Name, icon and URL of the site, as a search result shows them.
 *     @type array    $homePreview      What the front page is previewed with, and the description it falls back to.
 *     @type string   $homeTitleDefault Title template the front page falls back to.
 *     @type string[] $separators       Title separators that can be chosen.
 *     @type array[]  $representations  Value and label of what a site can represent.
 *     @type array[]  $users            ID and name of each user the site can represent.
 *     @type string   $userEditUrl      URL of the screen a user is edited on.
 *     @type array[]  $schemaTypes      Value and label of each Schema.org type.
 *     @type array[]  $postTypes        Name, label, defaults and preview of each supported post type.
 *     @type array[]  $taxonomies       Name, label, defaults and preview of each supported taxonomy.
 *     @type array[]  $archives         Setting, key, context, labels, defaults and preview of each archive.
 *     @type array[]  $postTypeArchives Name, label, defaults and preview of each post type with an archive.
 *     @type array[]  $cardTypes        Value and label of each card type.
 *     @type array[]  $profiles         Name and label of each social profile.
 *     @type array[]  $placeholders     Token and label of each placeholder, keyed by context.
 *     @type int[]    $imageSize        Width and height share images are cropped to.
 *     @type array[]  $notes            Title and note of each feature that has no settings yet.
 * }
 */
function get_boot_page_data() {
	$post_types = array();

	foreach ( Robots\get_supported_post_types() as $post_type ) {
		$post_types[] = array(
			'name'     => $post_type,
			'label'    => get_post_type_object( $post_type )->labels->name,
			'defaults' => array(
				'title'       => get_default_template( 'post_type_titles', $post_type ),
				'description' => get_default_template( 'post_type_descriptions', $post_type ),
				'schemaType'  => get_default_post_type_schema_type( $post_type ),
			),
			'preview'  => get_boot_page_post_preview( $post_type ),
		);
	}

	$taxonomies = array();

	foreach ( get_supported_taxonomies() as $taxonomy ) {
		$taxonomies[] = array(
			'name'     => $taxonomy,
			'label'    => get_taxonomy( $taxonomy )->labels->name,
			'defaults' => array(
				'title'       => get_default_template( 'taxonomy_titles', $taxonomy ),
				'description' => get_default_template( 'taxonomy_descriptions', $taxonomy ),
			),
			'preview'  => get_boot_page_term_preview( $taxonomy, 'taxonomy' ),
		);
	}

	$archives = array();

	foreach ( get_archive_settings() as $setting => $archive ) {
		$archives[] = array(
			'setting'  => $setting,
			'key'      => $archive['key'],
			'context'  => $archive['context'],
			'title'    => $archive['title'],
			'label'    => $archive['label'],
			'defaults' => array(
				'title'       => get_default_template( 'archive_titles', $archive['key'] ),
				'description' => get_default_template( 'archive_descriptions', $archive['key'] ),
			),
			'preview'  => get_boot_page_archive_preview( $archive['key'] ),
		);
	}

	$post_type_archives = array();

	foreach ( get_archive_post_types() as $post_type ) {
		$post_type_archives[] = array(
			'name'     => $post_type,
			'label'    => get_post_type_object( $post_type )->labels->name,
			'defaults' => array(
				'title'       => get_default_template( 'post_type_archive_titles', $post_type ),
				'description' => get_default_template( 'post_type_archive_descriptions', $post_type ),
			),
			'preview'  => get_boot_page_preview(
				'post_type_archive',
				get_post_type_object( $post_type ),
				get_post_type_object( $post_type )->labels->name,
				get_post_type_archive_link( $post_type )
			),
		);
	}

	$users = array();

	// The users `wp_dropdown_users()` lists on the form this page replaces.
	$site_users = get_users(
		array(
			'fields'  => array( 'ID', 'display_name' ),
			'orderby' => 'display_name',
		)
	);

	foreach ( $site_users as $user ) {
		$users[] = array(
			'value' => (int) $user->ID,
			'label' => $user->display_name,
		);
	}

	$profiles = array();

	foreach ( Social\Networks\get_profile_labels() as $name => $label ) {
		$profiles[] = array(
			'name'  => $name,
			'label' => $label,
		);
	}

	return array(
		'site'             => array(
			'name'    => (string) get_bloginfo( 'name' ),
			'iconUrl' => (string) get_site_icon_url( 64 ),
			'url'     => home_url( '/' ),
		),
		'homePreview'      => array_merge(
			get_boot_page_preview( 'home', null, '', home_url( '/' ) ),
			array( 'description' => get_default_home_description() )
		),
		'homeTitleDefault' => get_default_home_title(),
		'separators'       => get_title_separators(),
		'representations'  => get_boot_page_options( get_site_representations() ),
		'users'            => $users,
		'userEditUrl'      => admin_url( 'user-edit.php' ),
		'schemaTypes'      => get_boot_page_options( get_schema_types() ),
		'postTypes'        => $post_types,
		'taxonomies'       => $taxonomies,
		'archives'         => $archives,
		'postTypeArchives' => $post_type_archives,
		'cardTypes'        => get_boot_page_options( get_twitter_card_types() ),
		'profiles'         => $profiles,
		'placeholders'     => array_combine(
			Placeholders\get_contexts(),
			array_map( __NAMESPACE__ . '\\get_boot_page_placeholders', Placeholders\get_contexts() )
		),
		'imageSize'        => array(
			'width'  => Social\IMAGE_WIDTH,
			'height' => Social\IMAGE_HEIGHT,
		),
		'notes'            => array_values( get_unimplemented_sections() ),
	);
}

/**
 * Enqueue the settings page's script and styles.
 *
 * The script switches between the tabs and chooses the images. Without it
 * every tab's panel is shown and the images that are stored are kept.
 *
 * They are the assets of the form alone: the page built by `@wordpress/build`
 * has its own, see `enqueue_boot_page_assets()`.
 *
 * @param string $hook_suffix Hook suffix of the current admin page.
 */
function enqueue_settings_assets( $hook_suffix ) {
	if ( is_boot_page_available() || get_settings_page_hook_suffix() !== $hook_suffix ) {
		return;
	}

	$plugin_file = dirname( __DIR__ ) . '/very-basic-seo.php';
	$asset       = Editor\get_asset( ASSET_NAME );

	wp_enqueue_media();

	if ( null === $asset ) {
		return;
	}

	wp_enqueue_style(
		ASSET_HANDLE,
		plugins_url( 'build/settings.css', $plugin_file ),
		array(),
		$asset['version']
	);

	// The build writes build/settings-rtl.css beside it.
	wp_style_add_data( ASSET_HANDLE, 'rtl', 'replace' );

	wp_enqueue_script(
		ASSET_HANDLE,
		plugins_url( 'build/settings.js', $plugin_file ),
		array_merge( $asset['dependencies'], array( 'media-editor' ) ),
		$asset['version'],
		true
	);
}

/**
 * Render the settings page.
 *
 * Every tab's panel is part of the same form, so the submit button saves all
 * of the settings.
 */
function render_settings_page() {
	if ( ! current_user_can( CAPABILITY ) ) {
		return;
	}

	$tabs       = get_tabs();
	$active_tab = (string) array_key_first( $tabs );
	?>
	<div class="wrap very-basic-seo-settings">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<p class="very-basic-seo-not-implemented">
			<?php esc_html_e( 'The settings shown in red are saved, but the features they control are not implemented yet.', 'very-basic-seo' ); ?>
		</p>
		<form method="post" action="options.php">
			<?php settings_fields( OPTION_GROUP ); ?>
			<div class="nav-tab-wrapper very-basic-seo-nav-tab-wrapper" role="tablist" aria-label="<?php esc_attr_e( 'Very Basic SEO settings', 'very-basic-seo' ); ?>">
				<?php foreach ( $tabs as $tab => $label ) : ?>
					<a
						href="#<?php echo esc_attr( get_tab_panel_id( $tab ) ); ?>"
						id="<?php echo esc_attr( get_tab_link_id( $tab ) ); ?>"
						class="nav-tab<?php echo $tab === $active_tab ? ' nav-tab-active' : ''; ?>"
						role="tab"
						aria-selected="<?php echo $tab === $active_tab ? 'true' : 'false'; ?>"
						aria-controls="<?php echo esc_attr( get_tab_panel_id( $tab ) ); ?>"
						data-very-basic-seo-tab="<?php echo esc_attr( $tab ); ?>"
					><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</div>
			<?php foreach ( $tabs as $tab => $label ) : ?>
				<div
					id="<?php echo esc_attr( get_tab_panel_id( $tab ) ); ?>"
					class="very-basic-seo-tab-panel"
					role="tabpanel"
					aria-labelledby="<?php echo esc_attr( get_tab_link_id( $tab ) ); ?>"
					tabindex="0"
				>
					<?php do_settings_sections( get_tab_page_slug( $tab ) ); ?>
				</div>
			<?php endforeach; ?>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}
