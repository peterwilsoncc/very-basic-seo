<?php
/**
 * Very Basic SEO: Settings page.
 *
 * The plugin's settings are stored in a single option, an array keyed by
 * setting name.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Settings;

use PWCC\VeryBasicSEO\Robots;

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
 * Bootstrap the settings page functionality.
 */
function bootstrap() {
	// Registered on init so the setting is available to the REST API.
	add_action( 'init', __NAMESPACE__ . '\\register_settings' );
	add_action( 'admin_init', __NAMESPACE__ . '\\register_settings_fields' );
	add_action( 'admin_menu', __NAMESPACE__ . '\\register_settings_page' );
}

/**
 * Get the default settings.
 *
 * @return array Default settings, keyed by setting name.
 */
function get_default_settings() {
	return array(
		'home_description'             => '',
		'noindex_date_archives'        => false,
		'noindex_author_archives'      => false,
		'noindex_post_format_archives' => false,
		'noindex_post_types'           => array(),
	);
}

/**
 * Get the archive indexing settings.
 *
 * @return array[] {
 *     Archive settings, keyed by setting name.
 *
 *     @type string $label Label of the setting's checkbox.
 * }
 */
function get_archive_settings() {
	return array(
		'noindex_date_archives'        => array(
			'label' => __( 'Hide date archives from search engines', 'very-basic-seo' ),
		),
		'noindex_author_archives'      => array(
			'label' => __( 'Hide author archives from search engines', 'very-basic-seo' ),
		),
		'noindex_post_format_archives' => array(
			'label' => __( 'Hide post format archives from search engines', 'very-basic-seo' ),
		),
	);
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
					'properties'           => array(
						'home_description'             => array(
							'type' => 'string',
						),
						'noindex_date_archives'        => array(
							'type' => 'boolean',
						),
						'noindex_author_archives'      => array(
							'type' => 'boolean',
						),
						'noindex_post_format_archives' => array(
							'type' => 'boolean',
						),
						'noindex_post_types'           => array(
							'type'  => 'array',
							'items' => array(
								'type' => 'string',
							),
						),
					),
					'additionalProperties' => false,
				),
			),
		)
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

	if ( isset( $settings['home_description'] ) && is_string( $settings['home_description'] ) ) {
		$sanitized['home_description'] = sanitize_textarea_field( $settings['home_description'] );
	}

	// Unchecked checkboxes are not submitted, so a missing setting is false.
	foreach ( array_keys( get_archive_settings() ) as $name ) {
		$sanitized[ $name ] = isset( $settings[ $name ] ) && rest_sanitize_boolean( $settings[ $name ] );
	}

	// Supported post types only, in the order they are registered.
	if ( isset( $settings['noindex_post_types'] ) && is_array( $settings['noindex_post_types'] ) ) {
		$sanitized['noindex_post_types'] = array_values(
			array_intersect( Robots\get_supported_post_types(), array_filter( $settings['noindex_post_types'], 'is_string' ) )
		);
	}

	return $sanitized;
}

/**
 * Register the settings page's sections and fields.
 */
function register_settings_fields() {
	add_settings_section(
		'very_basic_seo_meta_descriptions',
		__( 'Meta descriptions', 'very-basic-seo' ),
		'__return_null',
		PAGE_SLUG
	);

	add_settings_field(
		'very_basic_seo_home_description',
		__( 'Home page description', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_home_description_field',
		PAGE_SLUG,
		'very_basic_seo_meta_descriptions',
		array(
			'label_for' => 'very_basic_seo_home_description',
		)
	);

	register_post_types_fields();

	add_settings_section(
		'very_basic_seo_archives',
		__( 'Archives', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_archives_section',
		PAGE_SLUG
	);

	foreach ( get_archive_settings() as $name => $archive_setting ) {
		add_settings_field(
			"very_basic_seo_{$name}",
			$archive_setting['label'],
			__NAMESPACE__ . '\\render_checkbox_field',
			PAGE_SLUG,
			'very_basic_seo_archives',
			array(
				'label_for' => "very_basic_seo_{$name}",
				'setting'   => $name,
				'label'     => $archive_setting['label'],
			)
		);
	}
}

/**
 * Register the post types section and its field.
 */
function register_post_types_fields() {
	add_settings_section(
		'very_basic_seo_post_types',
		__( 'Post types', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_post_types_section',
		PAGE_SLUG
	);

	add_settings_field(
		'very_basic_seo_noindex_post_types',
		__( 'Hidden by default', 'very-basic-seo' ),
		__NAMESPACE__ . '\\render_post_types_field',
		PAGE_SLUG,
		'very_basic_seo_post_types'
	);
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
 * Render the post types field, a checkbox for each supported post type.
 */
function render_post_types_field() {
	$noindexed = get_setting( 'noindex_post_types' );
	$noindexed = is_array( $noindexed ) ? $noindexed : array();
	?>
	<fieldset>
		<legend class="screen-reader-text"><?php esc_html_e( 'Post types hidden from search engines by default', 'very-basic-seo' ); ?></legend>
		<?php
		foreach ( Robots\get_supported_post_types() as $post_type ) {
			$post_type_object = get_post_type_object( $post_type );
			$id               = "very_basic_seo_noindex_post_types_{$post_type}";
			?>
			<label for="<?php echo esc_attr( $id ); ?>">
				<input
					type="checkbox"
					id="<?php echo esc_attr( $id ); ?>"
					name="<?php echo esc_attr( OPTION_NAME . '[noindex_post_types][]' ); ?>"
					value="<?php echo esc_attr( $post_type ); ?>"
					<?php checked( in_array( $post_type, $noindexed, true ) ); ?>
				/>
				<?php
				/* translators: %s: Post type name, plural. */
				echo esc_html( sprintf( __( 'Hide %s from search engines', 'very-basic-seo' ), $post_type_object->labels->name ) );
				?>
			</label><br />
			<?php
		}
		?>
	</fieldset>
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
	<input
		type="checkbox"
		id="<?php echo esc_attr( $args['label_for'] ); ?>"
		name="<?php echo esc_attr( OPTION_NAME . '[' . $args['setting'] . ']' ); ?>"
		value="1"
		<?php checked( (bool) get_setting( $args['setting'] ) ); ?>
	/>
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
 * Render the settings page.
 */
function render_settings_page() {
	if ( ! current_user_can( CAPABILITY ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
		<form method="post" action="options.php">
			<?php
			settings_fields( OPTION_GROUP );
			do_settings_sections( PAGE_SLUG );
			submit_button();
			?>
		</form>
	</div>
	<?php
}

/**
 * Render the home page description field.
 */
function render_home_description_field() {
	?>
	<textarea
		id="very_basic_seo_home_description"
		name="<?php echo esc_attr( OPTION_NAME . '[home_description]' ); ?>"
		class="large-text"
		rows="3"
		aria-describedby="very_basic_seo_home_description_help"
	><?php echo esc_textarea( get_setting( 'home_description' ) ); ?></textarea>
	<p class="description" id="very_basic_seo_home_description_help">
		<?php esc_html_e( 'The meta description of the front page. When empty, the site tagline is used if the front page displays the latest posts, or the page excerpt if it displays a static page.', 'very-basic-seo' ); ?>
	</p>
	<?php
}
