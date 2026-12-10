<?php
/**
 * Very Basic SEO: The REST API.
 *
 * @package VeryBasicSEO
 *
 * The plugin's settings for a post are in a `very_basic_seo` field of the
 * post's REST API response, rather than in its meta. The settings of a term
 * are in a field of the same name and shape on the term's response, holding
 * the settings a term stores: its title, its description and its robots
 * directives.
 *
 * The settings are templates: they hold `%%placeholder%%` tokens, which are
 * replaced with the data of the request when the post is rendered. A template
 * is the plugin's working, not the post's title or description, so it follows
 * Core's pattern for the fields that are rendered before they are shown:
 *
 *     "very_basic_seo": {
 *         "title": {
 *             "raw": "%%title%% %%sep%% %%sitename%%",
 *             "rendered": "A post - A site"
 *         },
 *         "description": {
 *             "raw": "%%excerpt%% %%sep%% %%sitename%%",
 *             "rendered": "An excerpt - A site"
 *         },
 *         "robots": {
 *             "raw": { "noindex": null },
 *             "rendered": "max-image-preview:large"
 *         }
 *     }
 *
 * The robots setting follows the same pattern for a different reason: a post
 * sets a directive, overrides one it would inherit, or follows what it is
 * given, and only the rendered directives say what following them comes to.
 * Its raw value is an object of the directives a post can set, each true,
 * false or null, so a directive added later is a property rather than a shape
 * to change.
 *
 * The rendered values are public, as they are rendered in the head of the
 * post. The raw values are only sent to users who can edit the post, who are
 * the only users who can write them: they are sent for the block editor to
 * edit.
 *
 * The REST API serves the edit context to users who can edit, so the context
 * alone is close to the check this needs. It is not the whole of it: the
 * capability is checked for the post itself before the raw template is added
 * to a response, so the template travels with the capability to write it
 * rather than with the context it was asked for. A term's raw settings are
 * checked the same way, against `edit_term`.
 */

namespace PWCC\VeryBasicSEO\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Schema;
use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Social;
use PWCC\VeryBasicSEO\Terms;
use PWCC\VeryBasicSEO\Titles;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_Taxonomy;
use WP_Term;

/**
 * Name of the plugin's field in a post's or term's REST API response.
 *
 * @var string
 */
const FIELD_NAME = 'very_basic_seo';

/**
 * Bootstrap the REST API functionality.
 */
function bootstrap() {
	add_action( 'rest_api_init', __NAMESPACE__ . '\\register_post_fields' );
	add_action( 'rest_api_init', __NAMESPACE__ . '\\register_term_fields' );
}

/**
 * Register the plugin's field for the supported post types.
 */
function register_post_fields() {
	foreach ( Robots\get_supported_post_types() as $post_type ) {
		register_rest_field(
			$post_type,
			FIELD_NAME,
			array(
				'get_callback'    => __NAMESPACE__ . '\\get_post_field',
				'update_callback' => __NAMESPACE__ . '\\update_post_field',
				'schema'          => get_post_field_schema(),
			)
		);
	}
}

/**
 * Get the schema of the plugin's post field.
 *
 * The context of each property is what the REST API filters the response by:
 * a raw template is in the edit context alone, everything rendered is public.
 *
 * @return array The schema.
 */
function get_post_field_schema() {
	$public = array( 'view', 'edit' );

	return array(
		'description' => __( 'Very Basic SEO\'s settings for the post.', 'very-basic-seo' ),
		'type'        => 'object',
		'context'     => $public,

		/*
		 * The field is validated and sanitized as it is saved, as Core does
		 * for the content and the excerpt of a post: a description is
		 * accepted as a string as well as an object, and the values that are
		 * only rendered are ignored rather than rejected.
		 */
		'arg_options' => array(
			'validate_callback' => null,
			'sanitize_callback' => null,
		),
		'properties'  => array(
			'title'             => array(
				'description' => __( 'The post\'s SEO title.', 'very-basic-seo' ),
				'type'        => 'object',
				'context'     => $public,
				'properties'  => array(
					'raw'      => array(
						'description' => __( 'The title template of the post, as it is written, with its placeholders intact. An empty string for the post type\'s title.', 'very-basic-seo' ),
						'type'        => 'string',
						'context'     => array( 'edit' ),
					),
					'rendered' => array(
						'description' => __( 'The document title rendered for the post, with its placeholders replaced.', 'very-basic-seo' ),
						'type'        => 'string',
						'context'     => $public,
						'readonly'    => true,
					),
				),
			),
			'description'       => array(
				'description' => __( 'The post\'s meta description.', 'very-basic-seo' ),
				'type'        => 'object',
				'context'     => $public,
				'properties'  => array(
					'raw'      => array(
						'description' => __( 'The description template of the post, as it is written, with its placeholders intact. An empty string for the post type\'s description.', 'very-basic-seo' ),
						'type'        => 'string',
						'context'     => array( 'edit' ),
					),
					'rendered' => array(
						'description' => __( 'The meta description rendered for the post, with its placeholders replaced.', 'very-basic-seo' ),
						'type'        => 'string',
						'context'     => $public,
						'readonly'    => true,
					),
				),
			),
			'robots'            => array(
				'description' => __( 'Whether search engines should index the post.', 'very-basic-seo' ),
				'type'        => 'object',
				'context'     => $public,
				'properties'  => array(
					'raw'      => get_robots_raw_schema(
						__( 'The robots directives the post sets itself.', 'very-basic-seo' ),
						/* translators: %s: Name of a robots directive, eg noindex. */
						__( 'Whether the post adds the %s directive: true to add it, false to override the directive it would otherwise be given, null to follow it.', 'very-basic-seo' )
					),
					'rendered' => array(
						'description' => __( 'The robots directives rendered for the post, as the robots meta tag holds them.', 'very-basic-seo' ),
						'type'        => 'string',
						'context'     => $public,
						'readonly'    => true,
					),
				),
			),
			'schema_type'       => array(
				'description' => __( 'The Schema.org type the post is described as.', 'very-basic-seo' ),
				'type'        => 'object',
				'context'     => $public,
				'properties'  => array(
					'raw'      => array(
						'description' => __( 'The type the post is described as, overriding the setting of its post type. An empty string for that setting.', 'very-basic-seo' ),
						'type'        => 'string',
						'enum'        => array_merge( array( '' ), array_keys( Settings\get_schema_types() ) ),
						'context'     => array( 'edit' ),
					),
					'rendered' => array(
						'description' => __( 'The type the post is described as, with the setting of its post type resolved.', 'very-basic-seo' ),
						'type'        => 'string',
						'context'     => $public,
						'readonly'    => true,
					),
				),
			),
			'generated_excerpt' => array(
				'description' => __( 'The description generated from the post\'s content, used when it has no excerpt.', 'very-basic-seo' ),
				'type'        => 'string',
				'context'     => array( 'edit' ),
				'readonly'    => true,
			),

			/*
			 * The settings a post is shared with are added from
			 * `Social\POST_SETTINGS`, so a setting added there is a property
			 * here without a schema of its own to keep in step.
			 */
		) + get_social_schema_properties(),
	);
}

/**
 * Get the schema of the post's sharing settings.
 *
 * Every setting of `Social\POST_SETTINGS` follows the shape of the plugin's
 * other settings: the raw value is what is stored, and is only sent to users
 * who can edit the post; the rendered value is what the post is shared with,
 * which is public.
 *
 * @return array Schema of each setting, keyed by setting name.
 */
function get_social_schema_properties() {
	$public     = array( 'view', 'edit' );
	$properties = array();

	foreach ( Social\POST_SETTINGS as $setting => $storage ) {
		$raw = array(
			'description' => Social\get_setting_description( $setting ),
			'type'        => 'image' === $storage['type'] ? 'integer' : 'string',
			'context'     => array( 'edit' ),
		);

		if ( 'card' === $storage['type'] ) {
			$raw['enum'] = array_merge( array( '' ), array_keys( Settings\get_twitter_card_types() ) );
		}

		$properties[ $setting ] = array(
			'description' => Social\get_setting_description( $setting ),
			'type'        => 'object',
			'context'     => $public,
			'properties'  => array(
				'raw'      => $raw,
				'rendered' => array(
					'description' => __( 'The value the post is shared with, with its placeholders replaced and the values it falls back to resolved.', 'very-basic-seo' ),
					'type'        => 'string',
					'context'     => $public,
					'readonly'    => true,
				),
			),
		);
	}

	return $properties;
}

/**
 * Get the value each sharing setting is rendered as, for a post.
 *
 * @param int $post_id The post ID.
 * @return string[] The rendered value of each setting, keyed by setting name.
 */
function get_rendered_social_values( $post_id ) {
	return array(
		'og_title'            => Social\OpenGraph\get_rendered_og_title( $post_id ),
		'og_description'      => Social\OpenGraph\get_rendered_og_description( $post_id ),
		'og_image'            => Social\OpenGraph\get_rendered_og_image( $post_id ),
		'twitter_card'        => Social\Cards\get_rendered_card_type( $post_id ),
		'twitter_title'       => Social\Cards\get_rendered_card_title( $post_id ),
		'twitter_description' => Social\Cards\get_rendered_card_description( $post_id ),
		'twitter_image'       => Social\Cards\get_rendered_card_image( $post_id ),
	);
}

/**
 * Get the plugin's settings for a post, as the REST API sends them.
 *
 * @param array           $post       The post, as prepared for the response.
 * @param string          $field_name Name of the field.
 * @param WP_REST_Request $request    The request.
 * @return array The plugin's settings for the post.
 */
function get_post_field( $post, $field_name, $request = null ) {
	$post_id = isset( $post['id'] ) ? (int) $post['id'] : 0;
	$data    = array(
		'title'       => array(
			'rendered' => Titles\get_rendered_title( $post_id ),
		),
		'description' => array(
			'rendered' => MetaDescription\get_rendered_description( $post_id ),
		),
		'robots'      => array(
			'rendered' => Robots\get_rendered_robots( $post_id ),
		),
		'schema_type' => array(
			'rendered' => Schema\get_post_schema_type( $post_id ),
		),
	);

	foreach ( get_rendered_social_values( $post_id ) as $setting => $rendered ) {
		$data[ $setting ] = array( 'rendered' => $rendered );
	}

	if ( ! is_editing_post( $post_id, $request ) ) {
		return $data;
	}

	$data['title']['raw']       = Titles\get_post_title_template( $post_id );
	$data['description']['raw'] = MetaDescription\get_post_description_template( $post_id );
	$data['robots']['raw']      = Robots\get_post_robots_settings( $post_id );
	$data['schema_type']['raw'] = Schema\get_post_setting( $post_id );
	$data['generated_excerpt']  = MetaDescription\get_generated_excerpt( $post_id );

	foreach ( Social\get_post_settings( $post_id ) as $setting => $raw ) {
		$data[ $setting ]['raw'] = $raw;
	}

	return $data;
}

/**
 * Whether a response is being prepared for a user editing the post.
 *
 * @param int                  $post_id The post ID.
 * @param WP_REST_Request|null $request The request.
 * @return bool Whether the user is editing the post.
 */
function is_editing_post( $post_id, $request ) {
	if ( ! $request instanceof WP_REST_Request || 'edit' !== $request['context'] ) {
		return false;
	}

	return current_user_can( 'edit_post', $post_id );
}

/**
 * Get the schema of the robots directives a post or term sets itself.
 *
 * Only the directives it can set are accepted, so a request writing one the
 * plugin does not store is rejected rather than quietly ignored. A request
 * writes the directives it names and leaves the rest as they are.
 *
 * @param string        $description           Description of the setting.
 * @param string        $directive_description Description of one directive, with a
 *                                             `%s` placeholder for its name.
 * @param string[]|null $directives            Optional. The directives accepted.
 *                                             Default the directives a post can set.
 * @return array The schema.
 */
function get_robots_raw_schema( $description, $directive_description, $directives = null ) {
	$properties = array();

	if ( null === $directives ) {
		$directives = array_keys( Robots\POST_SETTINGS );
	}

	foreach ( $directives as $directive ) {
		$properties[ $directive ] = array(
			'description' => sprintf( $directive_description, $directive ),
			'type'        => array( 'boolean', 'null' ),
			'context'     => array( 'edit' ),
		);
	}

	return array(
		'description'          => $description,
		'type'                 => 'object',
		'context'              => array( 'edit' ),
		'properties'           => $properties,
		'additionalProperties' => false,
	);
}

/**
 * Get the raw value of one of the plugin's settings in a request.
 *
 * The setting is accepted as its raw value alone as well as an object holding
 * it, as Core accepts the content and the excerpt of a post. A setting whose
 * raw value is itself an object, eg the robots directives, is only accepted
 * in the object: the two can not be told apart.
 *
 * The value is returned in an array of its own, as a setting can be written
 * as null: an empty array is a setting the request does not write, which is
 * not the same as one it writes as nothing.
 *
 * @param mixed  $value The field's value in the request.
 * @param string $key   Name of the setting.
 * @return array The value written, in an array, or an empty array if the
 *               request does not write the setting.
 */
function get_written_value( $value, $key ) {
	if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
		return array();
	}

	$written = $value[ $key ];

	if ( ! is_array( $written ) ) {
		return array( $written );
	}

	return array_key_exists( 'raw', $written ) ? array( $written['raw'] ) : array();
}

/**
 * Get the robots directives a request writes.
 *
 * @param mixed         $raw        The raw robots setting in the request.
 * @param string[]|null $directives Optional. The directives that can be set.
 *                                  Default the directives a post can set.
 * @return array|WP_Error The directives to write, keyed by directive, or an
 *                        error if the request writes one that can not be set.
 */
function get_written_directives( $raw, $directives = null ) {
	if ( null === $raw ) {
		return array();
	}

	if ( ! is_array( $raw ) ) {
		return new WP_Error(
			'very_basic_seo_invalid_robots',
			__( 'The robots setting must be an object of the directives that are set.', 'very-basic-seo' ),
			array( 'status' => 400 )
		);
	}

	if ( null === $directives ) {
		$directives = array_keys( Robots\POST_SETTINGS );
	}

	foreach ( $raw as $directive => $set ) {
		if ( ! in_array( $directive, $directives, true ) ) {
			return new WP_Error(
				'very_basic_seo_invalid_robots',
				sprintf(
					/* translators: %s: Name of a robots directive, eg noindex. */
					__( 'The %s directive is not one that can be set.', 'very-basic-seo' ),
					$directive
				),
				array( 'status' => 400 )
			);
		}

		if ( null !== $set && ! is_bool( $set ) ) {
			return new WP_Error(
				'very_basic_seo_invalid_robots',
				sprintf(
					/* translators: %s: Name of a robots directive, eg noindex. */
					__( 'The %s directive must be true, false or null.', 'very-basic-seo' ),
					$directive
				),
				array( 'status' => 400 )
			);
		}
	}

	return $raw;
}

/**
 * Save the plugin's settings for a post from a REST API request.
 *
 * The rendered values are read only: only the raw values are stored. The
 * request is checked before any of it is saved, so an invalid setting does
 * not leave the post half written.
 *
 * @param mixed  $value The field's value in the request.
 * @param object $post  The post being updated.
 * @return true|WP_Error True on success, an error if the request can not be saved.
 */
function update_post_field( $value, $post ) {
	$title       = get_written_value( $value, 'title' );
	$description = get_written_value( $value, 'description' );
	$robots      = get_written_value( $value, 'robots' );
	$schema      = get_written_value( $value, 'schema_type' );
	$social      = array();

	foreach ( array_keys( Social\POST_SETTINGS ) as $setting ) {
		$written = get_written_value( $value, $setting );

		if ( $written ) {
			$social[ $setting ] = $written[0];
		}
	}

	if ( ! $title && ! $description && ! $robots && ! $schema && ! $social ) {
		return true;
	}

	if ( ! $post instanceof WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
		return new WP_Error(
			'very_basic_seo_cannot_edit',
			__( 'Sorry, you are not allowed to edit the SEO settings of this post.', 'very-basic-seo' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	// Null is the setting's default, as it is for post meta.
	if ( $title && null === $title[0] ) {
		$title[0] = '';
	}

	if ( $description && null === $description[0] ) {
		$description[0] = '';
	}

	// Null is the setting's default, as it is for post meta.
	if ( $schema && null === $schema[0] ) {
		$schema[0] = '';
	}

	if ( $schema && ( ! is_string( $schema[0] ) || ( '' !== $schema[0] && ! isset( Settings\get_schema_types()[ $schema[0] ] ) ) ) ) {
		return new WP_Error(
			'very_basic_seo_invalid_schema_type',
			__( 'The structured data type must be one the post can be described as.', 'very-basic-seo' ),
			array( 'status' => 400 )
		);
	}

	if ( $title && ! is_string( $title[0] ) ) {
		return new WP_Error(
			'very_basic_seo_invalid_title',
			__( 'The SEO title must be a string.', 'very-basic-seo' ),
			array( 'status' => 400 )
		);
	}

	if ( $description && ! is_string( $description[0] ) ) {
		return new WP_Error(
			'very_basic_seo_invalid_description',
			__( 'The meta description must be a string.', 'very-basic-seo' ),
			array( 'status' => 400 )
		);
	}

	$directives = $robots ? get_written_directives( $robots[0] ) : array();

	if ( is_wp_error( $directives ) ) {
		return $directives;
	}

	$social = get_written_social_values( $social );

	if ( is_wp_error( $social ) ) {
		return $social;
	}

	/*
	 * A setting the post already has is not stored, so a value that is not
	 * stored is not a failure: see each setting's `prevent_storing_default()`.
	 */
	if ( $title ) {
		update_post_meta( $post->ID, Titles\META_KEY, $title[0] );
	}

	if ( $description ) {
		update_post_meta( $post->ID, MetaDescription\META_KEY, $description[0] );
	}

	foreach ( $directives as $directive => $set ) {
		Robots\set_post_robots_setting( $post->ID, $directive, $set );
	}

	if ( $schema ) {
		update_post_meta( $post->ID, Schema\POST_META_KEY, $schema[0] );
	}

	foreach ( $social as $setting => $written ) {
		update_post_meta( $post->ID, Social\get_setting_meta_key( $setting ), $written );
	}

	return true;
}

/**
 * Get the sharing settings a request writes, checked against their types.
 *
 * Null is a setting's default, as it is for post meta: a request writes a
 * setting as null to give the post back the value it has without one.
 *
 * @param array $social The raw value of each setting the request writes, keyed by setting.
 * @return array|WP_Error The values to store, keyed by setting, or an error
 *                        if the request writes one the post can not store.
 */
function get_written_social_values( $social ) {
	$written = array();

	foreach ( $social as $setting => $raw ) {
		$storage = Social\get_setting_storage( $setting );

		if ( null === $raw ) {
			$raw = Social\get_setting_default( $setting );
		}

		if ( 'image' === $storage['type'] ) {
			if ( ! is_int( $raw ) && ! ( is_string( $raw ) && ctype_digit( $raw ) ) ) {
				return new WP_Error(
					'very_basic_seo_invalid_social',
					sprintf(
						/* translators: %s: Name of a sharing setting, eg og_image. */
						__( 'The %s setting must be the ID of an attachment.', 'very-basic-seo' ),
						$setting
					),
					array( 'status' => 400 )
				);
			}

			$written[ $setting ] = max( 0, (int) $raw );
			continue;
		}

		if ( ! is_string( $raw ) ) {
			return new WP_Error(
				'very_basic_seo_invalid_social',
				sprintf(
					/* translators: %s: Name of a sharing setting, eg og_title. */
					__( 'The %s setting must be a string.', 'very-basic-seo' ),
					$setting
				),
				array( 'status' => 400 )
			);
		}

		if ( 'card' === $storage['type'] && '' !== $raw && ! isset( Settings\get_twitter_card_types()[ $raw ] ) ) {
			return new WP_Error(
				'very_basic_seo_invalid_social',
				sprintf(
					/* translators: %s: Name of a sharing setting, eg twitter_card. */
					__( 'The %s setting must be a card the post can be shared as.', 'very-basic-seo' ),
					$setting
				),
				array( 'status' => 400 )
			);
		}

		$written[ $setting ] = $raw;
	}

	return $written;
}

/**
 * Register the plugin's field for the supported taxonomies.
 */
function register_term_fields() {
	foreach ( Settings\get_supported_taxonomies() as $taxonomy ) {
		register_rest_field(
			get_taxonomy_object_type( $taxonomy ),
			FIELD_NAME,
			array(
				'get_callback'    => __NAMESPACE__ . '\\get_term_field',
				'update_callback' => __NAMESPACE__ . '\\update_term_field',
				'schema'          => get_term_field_schema(),
			)
		);
	}
}

/**
 * Get the object type a taxonomy's REST API fields are registered for.
 *
 * A term's fields are registered for the title of its endpoint's schema,
 * which is not always the taxonomy's name: Core titles the tag endpoint
 * `tag` rather than `post_tag`, and a taxonomy serving its own controller
 * names its own.
 *
 * @param string $taxonomy Taxonomy name.
 * @return string The object type, the taxonomy's name if its endpoint does
 *                not name one.
 */
function get_taxonomy_object_type( $taxonomy ) {
	$object = get_taxonomy( $taxonomy );

	if ( ! $object instanceof WP_Taxonomy ) {
		return $taxonomy;
	}

	$controller = $object->get_rest_controller();

	if ( ! $controller ) {
		return $taxonomy;
	}

	$schema = $controller->get_item_schema();

	return isset( $schema['title'] ) && is_string( $schema['title'] ) ? $schema['title'] : $taxonomy;
}

/**
 * Get the schema of the plugin's term field.
 *
 * A term stores the settings of `Terms\get_term_settings()`: its title, its
 * description and its robots directives. The rest of a post's settings, eg
 * its structured data type, are a post's alone.
 *
 * @return array The schema.
 */
function get_term_field_schema() {
	$public = array( 'view', 'edit' );

	return array(
		'description' => __( 'Very Basic SEO\'s settings for the term.', 'very-basic-seo' ),
		'type'        => 'object',
		'context'     => $public,

		/*
		 * The field is validated and sanitized as it is saved, as it is for a
		 * post: a title is accepted as a string as well as an object, and the
		 * values that are only rendered are ignored rather than rejected.
		 */
		'arg_options' => array(
			'validate_callback' => null,
			'sanitize_callback' => null,
		),
		'properties'  => array(
			'title'       => array(
				'description' => __( 'The term\'s SEO title.', 'very-basic-seo' ),
				'type'        => 'object',
				'context'     => $public,
				'properties'  => array(
					'raw'      => array(
						'description' => __( 'The title template of the term, as it is written, with its placeholders intact. An empty string for the taxonomy\'s title.', 'very-basic-seo' ),
						'type'        => 'string',
						'context'     => array( 'edit' ),
					),
					'rendered' => array(
						'description' => __( 'The document title rendered for the term\'s archive, with its placeholders replaced.', 'very-basic-seo' ),
						'type'        => 'string',
						'context'     => $public,
						'readonly'    => true,
					),
				),
			),
			'description' => array(
				'description' => __( 'The term\'s meta description.', 'very-basic-seo' ),
				'type'        => 'object',
				'context'     => $public,
				'properties'  => array(
					'raw'      => array(
						'description' => __( 'The description template of the term, as it is written, with its placeholders intact. An empty string for the term\'s own description, then the taxonomy\'s.', 'very-basic-seo' ),
						'type'        => 'string',
						'context'     => array( 'edit' ),
					),
					'rendered' => array(
						'description' => __( 'The meta description rendered for the term\'s archive, with its placeholders replaced.', 'very-basic-seo' ),
						'type'        => 'string',
						'context'     => $public,
						'readonly'    => true,
					),
				),
			),
			'robots'      => array(
				'description' => __( 'Whether search engines should index the term\'s archive.', 'very-basic-seo' ),
				'type'        => 'object',
				'context'     => $public,
				'properties'  => array(
					'raw'      => get_robots_raw_schema(
						__( 'The robots directives the term sets itself.', 'very-basic-seo' ),
						/* translators: %s: Name of a robots directive, eg noindex. */
						__( 'Whether the term adds the %s directive: true to add it, false to override the directive it would otherwise be given, null to follow it.', 'very-basic-seo' ),
						Robots\get_term_directives()
					),
					'rendered' => array(
						'description' => __( 'The robots directives rendered for the term\'s archive, as the robots meta tag holds them.', 'very-basic-seo' ),
						'type'        => 'string',
						'context'     => $public,
						'readonly'    => true,
					),
				),
			),
		),
	);
}

/**
 * Get the plugin's settings for a term, as the REST API sends them.
 *
 * @param array           $term       The term, as prepared for the response.
 * @param string          $field_name Name of the field.
 * @param WP_REST_Request $request    The request.
 * @return array The plugin's settings for the term.
 */
function get_term_field( $term, $field_name, $request = null ) {
	$term_id = isset( $term['id'] ) ? (int) $term['id'] : 0;
	$object  = $term_id ? get_term( $term_id ) : null;

	if ( ! $object instanceof WP_Term ) {
		$object = null;
	}

	$data = array(
		'title'       => array(
			'rendered' => $object ? Titles\get_term_title( $object ) : '',
		),
		'description' => array(
			'rendered' => $object ? MetaDescription\get_term_description_text( $object ) : '',
		),
		'robots'      => array(
			'rendered' => $object ? Robots\get_rendered_term_robots( $object ) : '',
		),
	);

	if ( ! $object || ! is_editing_term( $term_id, $request ) ) {
		return $data;
	}

	$data['title']['raw']       = Terms\get_term_setting( $object, 'title' );
	$data['description']['raw'] = Terms\get_term_setting( $object, 'description' );
	$data['robots']['raw']      = Robots\get_term_robots_settings( $object );

	return $data;
}

/**
 * Whether a response is being prepared for a user editing the term.
 *
 * @param int                  $term_id The term ID.
 * @param WP_REST_Request|null $request The request.
 * @return bool Whether the user is editing the term.
 */
function is_editing_term( $term_id, $request ) {
	if ( ! $request instanceof WP_REST_Request || 'edit' !== $request['context'] ) {
		return false;
	}

	return current_user_can( 'edit_term', $term_id );
}

/**
 * Save the plugin's settings for a term from a REST API request.
 *
 * The rendered values are read only: only the raw values are stored. The
 * request is checked before any of it is saved, so an invalid setting does
 * not leave the term half written.
 *
 * @param mixed   $value The field's value in the request.
 * @param WP_Term $term  The term being updated.
 * @return true|WP_Error True on success, an error if the request can not be saved.
 */
function update_term_field( $value, $term ) {
	$title       = get_written_value( $value, 'title' );
	$description = get_written_value( $value, 'description' );
	$robots      = get_written_value( $value, 'robots' );

	if ( ! $title && ! $description && ! $robots ) {
		return true;
	}

	if ( ! $term instanceof WP_Term || ! current_user_can( 'edit_term', $term->term_id ) ) {
		return new WP_Error(
			'very_basic_seo_cannot_edit',
			__( 'Sorry, you are not allowed to edit the SEO settings of this term.', 'very-basic-seo' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	// Null is the setting's default, as it is for term meta.
	if ( $title && null === $title[0] ) {
		$title[0] = '';
	}

	if ( $description && null === $description[0] ) {
		$description[0] = '';
	}

	if ( $title && ! is_string( $title[0] ) ) {
		return new WP_Error(
			'very_basic_seo_invalid_title',
			__( 'The SEO title must be a string.', 'very-basic-seo' ),
			array( 'status' => 400 )
		);
	}

	if ( $description && ! is_string( $description[0] ) ) {
		return new WP_Error(
			'very_basic_seo_invalid_description',
			__( 'The meta description must be a string.', 'very-basic-seo' ),
			array( 'status' => 400 )
		);
	}

	$directives = $robots ? get_written_directives( $robots[0], Robots\get_term_directives() ) : array();

	if ( is_wp_error( $directives ) ) {
		return $directives;
	}

	/*
	 * A setting left empty is not stored, so a value that is not stored is not
	 * a failure: see `Terms\prevent_storing_default()`.
	 */
	if ( $title ) {
		update_term_meta( $term->term_id, Terms\get_setting_meta_key( 'title' ), $title[0] );
	}

	if ( $description ) {
		update_term_meta( $term->term_id, Terms\get_setting_meta_key( 'description' ), $description[0] );
	}

	foreach ( $directives as $directive => $set ) {
		Robots\set_term_robots_setting( $term->term_id, $directive, $set );
	}

	return true;
}
