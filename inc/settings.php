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
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Settings;

use PWCC\VeryBasicSEO\Placeholders;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Social;

use const PWCC\VeryBasicSEO\PLUGIN_VERSION;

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
 * Capability required to access the settings page.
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
 * Bootstrap the settings page functionality.
 */
function bootstrap() {
	// Registered on init so the setting is available to the REST API.
	add_action( 'init', __NAMESPACE__ . '\\register_settings' );
	add_action( 'admin_init', __NAMESPACE__ . '\\register_settings_fields' );
	add_action( 'admin_menu', __NAMESPACE__ . '\\register_settings_page' );
	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_settings_assets' );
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
		'organization_name'                  => '',
		'organization_logo'                  => 0,
		'redirect_attachments'               => false,
		'guess_404_redirects'                => 'prefix',
		'noindex_post_types'                 => array(),
		'post_type_titles'                   => array(),
		'post_type_descriptions'             => array(),
		'noindex_taxonomies'                 => array(),
		'taxonomy_titles'                    => array(),
		'taxonomy_descriptions'              => array(),
		'noindex_date_archives'              => false,
		'noindex_author_archives'            => false,
		'noindex_post_format_archives'       => false,
		'archive_titles'                     => array(),
		'archive_descriptions'               => array(),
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
		'redirect_attachments',
		'noindex_date_archives',
		'noindex_author_archives',
		'noindex_post_format_archives',
		'remove_single_author_users_sitemap',
		'opengraph',
		'twitter_cards',
	);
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
 * Get the ways a guessed 404 URL can be handled.
 *
 * @return string[] Labels, keyed by setting value.
 */
function get_guess_404_modes() {
	return array(
		'prefix' => __( 'Redirect both exact and partial matches, partial matches as a temporary redirect', 'very-basic-seo' ),
		'exact'  => __( 'Redirect exact matches only, as WordPress does in strict mode', 'very-basic-seo' ),
		'off'    => __( 'Never redirect, show the 404 page', 'very-basic-seo' ),
	);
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
 * Get the social profiles a URL can be stored for.
 *
 * @return string[] Labels, keyed by profile name.
 */
function get_social_profiles() {
	return array(
		'facebook'  => __( 'Facebook URL', 'very-basic-seo' ),
		'x'         => __( 'X URL', 'very-basic-seo' ),
		'mastodon'  => __( 'Mastodon URL', 'very-basic-seo' ),
		'bluesky'   => __( 'Bluesky URL', 'very-basic-seo' ),
		'instagram' => __( 'Instagram URL', 'very-basic-seo' ),
		'linkedin'  => __( 'LinkedIn URL', 'very-basic-seo' ),
		'youtube'   => __( 'YouTube URL', 'very-basic-seo' ),
		'wikipedia' => __( 'Wikipedia URL', 'very-basic-seo' ),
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

	return implode(
		' ',
		array(
			Placeholders\get_token( $subjects[ $key ] ),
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
 * Get the settings that have a default template.
 *
 * @return array Callbacks returning the default, keyed by setting name.
 */
function get_template_settings() {
	return array(
		'post_type_titles'       => __NAMESPACE__ . '\\get_default_post_type_title',
		'post_type_descriptions' => __NAMESPACE__ . '\\get_default_post_type_description',
		'taxonomy_titles'        => __NAMESPACE__ . '\\get_default_taxonomy_title',
		'taxonomy_descriptions'  => __NAMESPACE__ . '\\get_default_taxonomy_description',
		'archive_titles'         => __NAMESPACE__ . '\\get_default_archive_title',
		'archive_descriptions'   => __NAMESPACE__ . '\\get_default_archive_description',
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
		'organization_name'                  => $string,
		'organization_logo'                  => $integer,
		'redirect_attachments'               => $boolean,
		'guess_404_redirects'                => array(
			'type' => 'string',
			'enum' => array_keys( get_guess_404_modes() ),
		),
		'noindex_post_types'                 => $names,
		'post_type_titles'                   => $text_map,
		'post_type_descriptions'             => $text_map,
		'noindex_taxonomies'                 => $names,
		'taxonomy_titles'                    => $text_map,
		'taxonomy_descriptions'              => $text_map,
		'noindex_date_archives'              => $boolean,
		'noindex_author_archives'            => $boolean,
		'noindex_post_format_archives'       => $boolean,
		'archive_titles'                     => $text_map,
		'archive_descriptions'               => $text_map,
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

	if ( isset( $settings['organization_name'] ) && is_string( $settings['organization_name'] ) ) {
		$sanitized['organization_name'] = sanitize_text_field( $settings['organization_name'] );
	}

	if ( isset( $settings['title_separator'] ) && in_array( $settings['title_separator'], get_title_separators(), true ) ) {
		$sanitized['title_separator'] = $settings['title_separator'];
	}

	if ( isset( $settings['guess_404_redirects'] ) && is_string( $settings['guess_404_redirects'] ) && isset( get_guess_404_modes()[ $settings['guess_404_redirects'] ] ) ) {
		$sanitized['guess_404_redirects'] = $settings['guess_404_redirects'];
	}

	if ( isset( $settings['twitter_card_type'] ) && is_string( $settings['twitter_card_type'] ) && isset( get_twitter_card_types()[ $settings['twitter_card_type'] ] ) ) {
		$sanitized['twitter_card_type'] = $settings['twitter_card_type'];
	}

	foreach ( array( 'organization_logo', 'default_share_image' ) as $name ) {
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

	$title       = __NAMESPACE__ . '\\sanitize_title_template';
	$description = __NAMESPACE__ . '\\sanitize_description_template';

	$text_maps = array(
		'post_type_titles'       => array( Robots\get_supported_post_types(), $title ),
		'post_type_descriptions' => array( Robots\get_supported_post_types(), $description ),
		'taxonomy_titles'        => array( get_supported_taxonomies(), $title ),
		'taxonomy_descriptions'  => array( get_supported_taxonomies(), $description ),
		'archive_titles'         => array( get_archive_keys(), $title ),
		'archive_descriptions'   => array( get_archive_keys(), $description ),
		'social_profiles'        => array( array_keys( get_social_profiles() ), 'sanitize_url' ),
	);

	foreach ( $text_maps as $name => $map ) {
		list( $keys, $callback ) = $map;

		$sanitized[ $name ] = sanitize_text_map( $settings[ $name ] ?? null, $keys, $callback );
	}

	foreach ( array_keys( get_template_settings() ) as $name ) {
		$sanitized[ $name ] = remove_default_templates( $name, $sanitized[ $name ] );
	}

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
		'very_basic_seo_knowledge_graph',
		__( 'Knowledge Graph and Schema.org', 'very-basic-seo' ),
		'__return_null',
		$page
	);

	add_settings_field(
		'very_basic_seo_organization_name',
		__( 'Organisation name', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_text_field',
		$page,
		'very_basic_seo_knowledge_graph',
		unimplemented(
			array(
				'label_for'   => 'very_basic_seo_organization_name',
				'setting'     => 'organization_name',
				'description' => __( 'The name of the organisation or person the site represents. When empty, the site title is used.', 'very-basic-seo' ),
			)
		)
	);

	add_settings_field(
		'very_basic_seo_organization_logo',
		__( 'Organisation logo', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_media_field',
		$page,
		'very_basic_seo_knowledge_graph',
		unimplemented(
			array(
				'label_for' => 'very_basic_seo_organization_logo',
				'setting'   => 'organization_logo',
			)
		)
	);

	register_unimplemented_section( 'very_basic_seo_verification' );

	add_settings_section(
		'very_basic_seo_attachments',
		__( 'Attachments', 'very-basic-seo' ),
		'__return_null',
		$page
	);

	add_settings_field(
		'very_basic_seo_redirect_attachments',
		__( 'Attachment URLs', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_checkbox_field',
		$page,
		'very_basic_seo_attachments',
		unimplemented(
			array(
				'label_for' => 'very_basic_seo_redirect_attachments',
				'setting'   => 'redirect_attachments',
				'label'     => __( 'Redirect attachment URLs to the post the file is attached to', 'very-basic-seo' ),
			)
		)
	);

	add_settings_section(
		'very_basic_seo_redirects',
		__( 'Redirects', 'very-basic-seo' ),
		'__return_null',
		$page
	);

	add_settings_field(
		'very_basic_seo_guess_404_redirects',
		__( 'Guessed URLs', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_select_field',
		$page,
		'very_basic_seo_redirects',
		unimplemented(
			array(
				'label_for'   => 'very_basic_seo_guess_404_redirects',
				'setting'     => 'guess_404_redirects',
				'options'     => get_guess_404_modes(),
				'description' => __( 'What to do when WordPress guesses the URL of a post that was not found. The first option is how the plugin behaves now.', 'very-basic-seo' ),
			)
		)
	);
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
			unimplemented(
				array(
					'label_for' => "very_basic_seo_noindex_taxonomies_{$taxonomy}",
					'setting'   => 'noindex_taxonomies',
					'value'     => $taxonomy,
					/* translators: %s: Taxonomy name, plural. */
					'label'     => sprintf( __( 'Hide %s archives from search engines', 'very-basic-seo' ), $taxonomy_object->labels->name ),
				)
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
		unimplemented(
			array(
				'label_for'   => 'very_basic_seo_remove_single_author_users_sitemap',
				'setting'     => 'remove_single_author_users_sitemap',
				'label'       => __( 'Leave the users sitemap out on sites with one author', 'very-basic-seo' ),
				'description' => __( 'The users sitemap repeats the home page on a site with a single author. It is already left out when author archives are hidden from search engines.', 'very-basic-seo' ),
			)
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

	foreach ( get_social_profiles() as $profile => $label ) {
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
	<p><?php esc_html_e( 'Mastodon only shows the credit once the account has allowed this site\'s domain, under Profile, then Verification, then Author attribution.', 'very-basic-seo' ); ?></p>
	<?php
}

/**
 * Register the settings page under the Settings menu.
 *
 * @return string|false The page's hook suffix, false if the user lacks the capability.
 */
function register_settings_page() {
	return add_options_page(
		__( 'Very Basic SEO', 'very-basic-seo' ),
		__( 'Very Basic SEO', 'very-basic-seo' ),
		CAPABILITY,
		PAGE_SLUG,
		__NAMESPACE__ . '\\render_settings_page'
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
	return get_plugin_page_hookname( PAGE_SLUG, 'options-general.php' );
}

/**
 * Enqueue the settings page's script and styles.
 *
 * The script switches between the tabs and chooses the images. Without it
 * every tab's panel is shown and the images that are stored are kept.
 *
 * @param string $hook_suffix Hook suffix of the current admin page.
 */
function enqueue_settings_assets( $hook_suffix ) {
	if ( get_settings_page_hook_suffix() !== $hook_suffix ) {
		return;
	}

	$plugin_file = dirname( __DIR__ ) . '/very-basic-seo.php';

	wp_enqueue_media();

	wp_enqueue_style(
		ASSET_HANDLE,
		plugins_url( 'assets/settings.css', $plugin_file ),
		array(),
		PLUGIN_VERSION
	);

	wp_enqueue_script(
		ASSET_HANDLE,
		plugins_url( 'assets/settings.js', $plugin_file ),
		array( 'media-editor' ),
		PLUGIN_VERSION,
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
