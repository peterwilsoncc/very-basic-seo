<?php
/**
 * Very Basic SEO: The REST API.
 *
 * The plugin's settings for a post are in a `very_basic_seo` field of the
 * post's REST API response, rather than in its meta.
 *
 * The settings are templates: they hold `%%placeholder%%` tokens, which are
 * replaced with the data of the request when the post is rendered. A template
 * is the plugin's working, not the post's description, so it follows Core's
 * pattern for the fields that are rendered before they are shown:
 *
 *     "very_basic_seo": {
 *         "description": {
 *             "raw": "%%excerpt%% %%sep%% %%sitename%%",
 *             "rendered": "An excerpt - A site"
 *         },
 *         "robots": {
 *             "raw": "",
 *             "rendered": "max-image-preview:large"
 *         }
 *     }
 *
 * The robots setting follows the same pattern for a different reason: a post
 * is set to index, to noindex or to neither, and only the rendered directives
 * say what the empty setting comes to.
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
 * rather than with the context it was asked for.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Rest;

use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Robots;
use WP_Error;
use WP_Post;
use WP_REST_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Name of the plugin's field in a post's REST API response.
 *
 * @var string
 */
const FIELD_NAME = 'very_basic_seo';

/**
 * Bootstrap the REST API functionality.
 */
function bootstrap() {
	add_action( 'rest_api_init', __NAMESPACE__ . '\\register_post_fields' );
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
					'raw'      => array(
						'description' => __( 'The post\'s own setting: index, noindex, or an empty string for the post type\'s setting.', 'very-basic-seo' ),
						'type'        => 'string',
						'enum'        => array_merge( array( '' ), Robots\META_VALUES ),
						'context'     => array( 'edit' ),
					),
					'rendered' => array(
						'description' => __( 'The robots directives rendered for the post, as the robots meta tag holds them.', 'very-basic-seo' ),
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
		),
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
		'description' => array(
			'rendered' => MetaDescription\get_rendered_description( $post_id ),
		),
		'robots'      => array(
			'rendered' => Robots\get_rendered_robots( $post_id ),
		),
	);

	if ( ! is_editing_post( $post_id, $request ) ) {
		return $data;
	}

	$data['description']['raw'] = MetaDescription\get_post_description_template( $post_id );
	$data['robots']['raw']      = Robots\get_post_robots( $post_id );
	$data['generated_excerpt']  = MetaDescription\get_generated_excerpt( $post_id );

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
 * Get the raw value of one of the plugin's settings in a request.
 *
 * The setting is accepted as a string as well as an object holding its raw
 * value, as Core accepts the content and the excerpt of a post. Null is the
 * setting's default, as it is for post meta.
 *
 * @param mixed  $value The field's value in the request.
 * @param string $key   Name of the setting.
 * @return string|null The value written, null if the request does not write it.
 */
function get_written_value( $value, $key ) {
	if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
		return null;
	}

	$written = $value[ $key ];

	if ( is_array( $written ) ) {
		if ( ! array_key_exists( 'raw', $written ) ) {
			return null;
		}

		$written = $written['raw'];
	}

	if ( null === $written ) {
		return '';
	}

	return is_string( $written ) ? $written : null;
}

/**
 * Save the plugin's settings for a post from a REST API request.
 *
 * The rendered values are read only: only the raw values are stored.
 *
 * @param mixed  $value The field's value in the request.
 * @param object $post  The post being updated.
 * @return true|WP_Error True on success, an error if the request can not be saved.
 */
function update_post_field( $value, $post ) {
	$description = get_written_value( $value, 'description' );
	$robots      = get_written_value( $value, 'robots' );

	if ( null === $description && null === $robots ) {
		return true;
	}

	if ( ! $post instanceof WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
		return new WP_Error(
			'very_basic_seo_cannot_edit',
			__( 'Sorry, you are not allowed to edit the SEO settings of this post.', 'very-basic-seo' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	if ( null !== $robots && ! in_array( $robots, array_merge( array( '' ), Robots\META_VALUES ), true ) ) {
		return new WP_Error(
			'very_basic_seo_invalid_robots',
			__( 'The robots setting must be index, noindex, or an empty string for the post type\'s setting.', 'very-basic-seo' ),
			array( 'status' => 400 )
		);
	}

	/*
	 * A setting the post already has is not stored, so a value that is not
	 * stored is not a failure: see each setting's `prevent_storing_default()`.
	 */
	if ( null !== $description ) {
		update_post_meta( $post->ID, MetaDescription\META_KEY, $description );
	}

	if ( null !== $robots ) {
		update_post_meta( $post->ID, Robots\META_KEY, $robots );
	}

	return true;
}
