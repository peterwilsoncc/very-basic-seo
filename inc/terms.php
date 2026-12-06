<?php
/**
 * Very Basic SEO: a term's own settings.
 *
 * A term archive is described by the settings of its taxonomy, see the
 * Taxonomies tab of the settings page. A term overrides them on its own edit
 * screen: its SEO title, its meta description, and whether search engines are
 * asked to index it.
 *
 * The screens are rendered on the server, as the settings page and the user
 * profile are: a term has no block editor to carry a field of its own. Each
 * setting is stored in term meta, under the same key the equivalent post
 * setting uses, and a term left on its taxonomy's setting stores nothing.
 *
 * The meta is not available to the REST API: the titles and descriptions are
 * templates, which are the plugin's working rather than the term's values.
 * Nothing but these screens reads or writes them.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Terms;

use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Robots;
use PWCC\VeryBasicSEO\Settings;
use PWCC\VeryBasicSEO\Titles;
use WP_Term;
use const PWCC\VeryBasicSEO\PLUGIN_VERSION;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Name of the nonce the term screens submit.
 *
 * @var string
 */
const NONCE_NAME = 'very_basic_seo_term_nonce';

/**
 * Action of the nonce the term screens submit.
 *
 * @var string
 */
const NONCE_ACTION = 'very_basic_seo_term';

/**
 * Bootstrap the term settings.
 */
function bootstrap() {
	// Run late so taxonomies registered on init are included.
	add_action( 'init', __NAMESPACE__ . '\\register_term_meta', 100 );
	add_action( 'init', __NAMESPACE__ . '\\add_term_screens', 100 );

	add_filter( 'add_term_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );
	add_filter( 'update_term_metadata', __NAMESPACE__ . '\\prevent_storing_default', 10, 4 );

	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_term_assets' );
}

/**
 * Get the settings a term stores.
 *
 * Each setting is stored under the meta key its post equivalent uses, and is
 * sanitized by the same callback: a term's SEO title is a title like any
 * other.
 *
 * @return array[] {
 *     The settings, keyed by setting name.
 *
 *     @type string $meta     Meta key the setting is stored under.
 *     @type string $sanitize Callback sanitizing the setting.
 *     @type string $label    Label of the setting's field.
 * }
 */
function get_term_settings() {
	return array(
		'title'       => array(
			'meta'     => Titles\META_KEY,
			'sanitize' => 'PWCC\\VeryBasicSEO\\Titles\\sanitize_title_meta',
			'label'    => __( 'SEO title', 'very-basic-seo' ),
		),
		'description' => array(
			'meta'     => MetaDescription\META_KEY,
			'sanitize' => 'PWCC\\VeryBasicSEO\\MetaDescription\\sanitize_description_meta',
			'label'    => __( 'Meta description', 'very-basic-seo' ),
		),
		'noindex'     => array(
			'meta'     => Robots\get_directive_meta_key( 'noindex' ),
			'sanitize' => 'PWCC\\VeryBasicSEO\\Robots\\sanitize_robots_meta',
			'label'    => __( 'Search engine visibility', 'very-basic-seo' ),
		),
	);
}

/**
 * Get how one of a term's settings is stored.
 *
 * @param string $setting Setting name, a key of `get_term_settings()`.
 * @return array The setting's entry of `get_term_settings()`, an empty array if a
 *               term does not store the setting.
 */
function get_setting_storage( $setting ) {
	$settings = get_term_settings();

	return isset( $settings[ $setting ] ) ? $settings[ $setting ] : array();
}

/**
 * Get the meta key one of a term's settings is stored under.
 *
 * @param string $setting Setting name, a key of `get_term_settings()`.
 * @return string The meta key, an empty string if a term does not store the setting.
 */
function get_setting_meta_key( $setting ) {
	$storage = get_setting_storage( $setting );

	return isset( $storage['meta'] ) ? $storage['meta'] : '';
}

/**
 * Get the setting a meta key stores.
 *
 * @param string $meta_key The meta key.
 * @return string Setting name, an empty string for a key that stores none.
 */
function get_meta_key_setting( $meta_key ) {
	foreach ( get_term_settings() as $setting => $storage ) {
		if ( $storage['meta'] === $meta_key ) {
			return $setting;
		}
	}

	return '';
}

/**
 * Get the ID of a term, whatever it is given as.
 *
 * @param WP_Term|int $term The term.
 * @return int The term ID, zero for anything that is not a term.
 */
function get_term_id( $term ) {
	if ( $term instanceof WP_Term ) {
		return $term->term_id;
	}

	return is_numeric( $term ) ? (int) $term : 0;
}

/**
 * Get one of a term's settings as it is stored.
 *
 * @param WP_Term|int $term    The term.
 * @param string      $setting Setting name, a key of `get_term_settings()`.
 * @return string The stored value, an empty string when the term has none.
 */
function get_term_setting( $term, $setting ) {
	$term_id  = get_term_id( $term );
	$meta_key = get_setting_meta_key( $setting );

	if ( ! $term_id || '' === $meta_key ) {
		return '';
	}

	return sanitize_setting( get_term_meta( $term_id, $meta_key, true ), $meta_key );
}

/**
 * Get the template a term's setting falls back to.
 *
 * A term stores nothing while it is on its taxonomy's setting, so the
 * taxonomy's template is what its archive is given. It is shown as the
 * field's placeholder, and a term given it to store stores nothing instead:
 * see `is_default_setting()`.
 *
 * The visibility setting has no template: its field names the default among
 * its choices, see `render_noindex_field()`.
 *
 * @param string $taxonomy Taxonomy name.
 * @param string $setting  Setting name, a key of `get_term_settings()`.
 * @return string The template, an empty string for a setting without one.
 */
function get_taxonomy_template( $taxonomy, $setting ) {
	if ( ! is_string( $taxonomy ) || '' === $taxonomy ) {
		return '';
	}

	if ( 'title' === $setting ) {
		return Settings\get_taxonomy_title( $taxonomy );
	}

	if ( 'description' === $setting ) {
		return Settings\get_taxonomy_description( $taxonomy );
	}

	return '';
}

/**
 * Sanitize one of a term's settings.
 *
 * The meta key says which setting is being stored, so one callback serves
 * them all: Core passes it to the sanitization filter it registers for each
 * meta key.
 *
 * @param mixed  $value    Meta value.
 * @param string $meta_key The meta key.
 * @return string The sanitized value.
 */
function sanitize_setting( $value, $meta_key = '' ) {
	$storage = get_setting_storage( get_meta_key_setting( $meta_key ) );

	if ( ! $storage ) {
		return '';
	}

	return (string) call_user_func( $storage['sanitize'], $value, $meta_key );
}

/**
 * Register the plugin's term meta for the supported taxonomies.
 */
function register_term_meta() {
	$descriptions = array(
		'title'       => __( 'The term\'s SEO title, which may contain placeholders. An empty string for the taxonomy\'s title.', 'very-basic-seo' ),
		'description' => __( 'The term\'s meta description, which may contain placeholders. An empty string for the taxonomy\'s description.', 'very-basic-seo' ),
		'noindex'     => __( 'Whether search engines are asked to index the term\'s archive. An empty string for the taxonomy\'s setting.', 'very-basic-seo' ),
	);

	foreach ( Settings\get_supported_taxonomies() as $taxonomy ) {
		foreach ( get_term_settings() as $setting => $storage ) {
			\register_term_meta(
				$taxonomy,
				$storage['meta'],
				array(
					'type'              => 'string',
					'description'       => $descriptions[ $setting ],
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => __NAMESPACE__ . '\\sanitize_setting',
					'auth_callback'     => __NAMESPACE__ . '\\can_edit_term_meta',
					'show_in_rest'      => false,
				)
			);
		}
	}
}

/**
 * Whether the user can edit a term's settings.
 *
 * @param bool   $allowed  Whether the user can edit the meta.
 * @param string $meta_key The meta key.
 * @param int    $term_id  The term ID.
 * @param int    $user_id  The user ID.
 * @return bool Whether the user can edit the meta.
 */
function can_edit_term_meta( $allowed, $meta_key, $term_id, $user_id ) {
	return user_can( $user_id, 'edit_term', $term_id );
}

/**
 * Prevent a term's setting being stored when it is the taxonomy's.
 *
 * A term left on its taxonomy's setting is a term with nothing of its own, so
 * the meta is deleted instead of being stored.
 *
 * The filter is given every term meta, so the key is checked first.
 *
 * @param null|bool $check      Whether to short-circuit storing the meta.
 * @param int       $term_id    The term ID.
 * @param string    $meta_key   The meta key.
 * @param mixed     $meta_value The meta value.
 * @return null|bool Null to store the meta, true if the meta was deleted instead.
 */
function prevent_storing_default( $check, $term_id, $meta_key, $meta_value ) {
	if ( null !== $check || '' === get_meta_key_setting( $meta_key ) ) {
		return $check;
	}

	if ( ! is_default_setting( $term_id, $meta_key, $meta_value ) ) {
		return $check;
	}

	delete_term_meta( $term_id, $meta_key );
	return true;
}

/**
 * Whether a value is what a term is given without a setting of its own.
 *
 * An empty value, and a template matching the taxonomy's own, which titles or
 * describes the term's archive exactly as the taxonomy's setting already
 * does. The field shows that template as its placeholder, so a term typed
 * into agreement with its taxonomy is stored as a term that follows it.
 *
 * @param int    $term_id    The term ID.
 * @param string $meta_key   The meta key.
 * @param mixed  $meta_value The meta value.
 * @return bool Whether the value is the term's default.
 */
function is_default_setting( $term_id, $meta_key, $meta_value ) {
	$value = sanitize_setting( $meta_value, $meta_key );

	if ( '' === $value ) {
		return true;
	}

	$term = get_term( (int) $term_id );

	if ( ! $term instanceof WP_Term ) {
		return false;
	}

	/*
	 * Only a taxonomy the settings cover says what its terms are given. The
	 * filter is given every term meta, post formats' included, and those are
	 * titled and described by the archive settings instead.
	 */
	if ( ! in_array( $term->taxonomy, Settings\get_supported_taxonomies(), true ) ) {
		return false;
	}

	$template = get_taxonomy_template( $term->taxonomy, get_meta_key_setting( $meta_key ) );

	return '' !== $template && $template === $value;
}

/**
 * Add the plugin's fields to the term screens of the supported taxonomies.
 */
function add_term_screens() {
	foreach ( Settings\get_supported_taxonomies() as $taxonomy ) {
		add_action( "{$taxonomy}_add_form_fields", __NAMESPACE__ . '\\render_add_fields' );
		add_action( "{$taxonomy}_edit_form_fields", __NAMESPACE__ . '\\render_edit_fields' );
		add_action( "created_{$taxonomy}", __NAMESPACE__ . '\\save_term_settings' );
		add_action( "edited_{$taxonomy}", __NAMESPACE__ . '\\save_term_settings' );
	}
}

/**
 * Get the name a setting's field is submitted under.
 *
 * @param string $setting Setting name, a key of `get_term_settings()`.
 * @return string The field name.
 */
function get_field_name( $setting ) {
	return 'very_basic_seo[' . $setting . ']';
}

/**
 * Get the ID of a setting's field.
 *
 * @param string $setting Setting name, a key of `get_term_settings()`.
 * @return string The field ID.
 */
function get_field_id( $setting ) {
	return 'very-basic-seo-' . str_replace( '_', '-', $setting );
}

/**
 * Render the plugin's fields on the screen adding a term.
 *
 * A term being added has no settings of its own, so every field is empty.
 *
 * @param string $taxonomy Taxonomy name.
 */
function render_add_fields( $taxonomy ) {
	?>
	<div class="form-field very-basic-seo-term-fields">
		<h2><?php esc_html_e( 'Very Basic SEO', 'very-basic-seo' ); ?></h2>
		<?php render_nonce(); ?>
		<p>
			<label for="<?php echo esc_attr( get_field_id( 'title' ) ); ?>">
				<?php esc_html_e( 'SEO title', 'very-basic-seo' ); ?>
			</label>
			<?php render_title_field( null, $taxonomy ); ?>
		</p>
		<p>
			<label for="<?php echo esc_attr( get_field_id( 'description' ) ); ?>">
				<?php esc_html_e( 'Meta description', 'very-basic-seo' ); ?>
			</label>
			<?php render_description_field( null, $taxonomy ); ?>
		</p>
		<?php render_noindex_field( null, $taxonomy ); ?>
	</div>
	<?php
}

/**
 * Render the plugin's fields on the screen editing a term.
 *
 * @param WP_Term $term The term being edited.
 */
function render_edit_fields( $term ) {
	?>
	<tr class="form-field very-basic-seo-term-fields">
		<th scope="row" colspan="2">
			<h2><?php esc_html_e( 'Very Basic SEO', 'very-basic-seo' ); ?></h2>
			<?php render_nonce(); ?>
		</th>
	</tr>
	<tr class="form-field very-basic-seo-term-fields">
		<th scope="row">
			<label for="<?php echo esc_attr( get_field_id( 'title' ) ); ?>">
				<?php esc_html_e( 'SEO title', 'very-basic-seo' ); ?>
			</label>
		</th>
		<td><?php render_title_field( $term, $term->taxonomy ); ?></td>
	</tr>
	<tr class="form-field very-basic-seo-term-fields">
		<th scope="row">
			<label for="<?php echo esc_attr( get_field_id( 'description' ) ); ?>">
				<?php esc_html_e( 'Meta description', 'very-basic-seo' ); ?>
			</label>
		</th>
		<td><?php render_description_field( $term, $term->taxonomy ); ?></td>
	</tr>
	<tr class="form-field very-basic-seo-term-fields">
		<th scope="row"><?php esc_html_e( 'Search engine visibility', 'very-basic-seo' ); ?></th>
		<td><?php render_noindex_field( $term, $term->taxonomy ); ?></td>
	</tr>
	<?php
}

/**
 * Render the nonce the term screens submit.
 *
 * The fields are saved on the actions Core fires after a term is written, and
 * those run for every term written, however it was written. The nonce says
 * the screens are what wrote it.
 */
function render_nonce() {
	wp_nonce_field( NONCE_ACTION, NONCE_NAME );
}

/**
 * Render a term's SEO title field.
 *
 * The taxonomy's own template is the field's placeholder, so a term on its
 * taxonomy's setting shows what it is titled rather than nothing at all. A
 * term given that template to store stores nothing instead, as a post given
 * its post type's does: see `is_default_setting()`.
 *
 * @param WP_Term|null $term     The term, null on the screen adding one.
 * @param string       $taxonomy Taxonomy name.
 */
function render_title_field( $term, $taxonomy ) {
	?>
	<input
		type="text"
		id="<?php echo esc_attr( get_field_id( 'title' ) ); ?>"
		name="<?php echo esc_attr( get_field_name( 'title' ) ); ?>"
		value="<?php echo esc_attr( $term ? get_term_setting( $term, 'title' ) : '' ); ?>"
		placeholder="<?php echo esc_attr( get_taxonomy_template( $taxonomy, 'title' ) ); ?>"
		class="regular-text"
	/>
	<?php
	render_placeholder_picker( 'title' );
	?>
	<p class="description">
		<?php esc_html_e( 'The title of the term\'s archive. When empty, the title of its taxonomy is used.', 'very-basic-seo' ); ?>
	</p>
	<?php
}

/**
 * Render a term's meta description field.
 *
 * The taxonomy's own template is the field's placeholder, as it is on the
 * title field. A term with a description of its own in WordPress is described
 * by that instead, which the field's description says: the placeholder names
 * the setting the field falls back to, not every fallback behind it.
 *
 * @param WP_Term|null $term     The term, null on the screen adding one.
 * @param string       $taxonomy Taxonomy name.
 */
function render_description_field( $term, $taxonomy ) {
	?>
	<textarea
		id="<?php echo esc_attr( get_field_id( 'description' ) ); ?>"
		name="<?php echo esc_attr( get_field_name( 'description' ) ); ?>"
		rows="3"
		placeholder="<?php echo esc_attr( get_taxonomy_template( $taxonomy, 'description' ) ); ?>"
		class="large-text"
	><?php echo esc_textarea( $term ? get_term_setting( $term, 'description' ) : '' ); ?></textarea>
	<?php
	render_placeholder_picker( 'description' );
	?>
	<p class="description">
		<?php esc_html_e( 'The description of the term\'s archive. When empty, the description of its taxonomy is used.', 'very-basic-seo' ); ?>
	</p>
	<?php
}

/**
 * Render a term's search engine visibility field.
 *
 * The three choices a post offers: the taxonomy's setting, or one of the two
 * the term makes for itself. The default's label names what the taxonomy's
 * setting comes to, so leaving the term alone is a choice rather than a
 * guess.
 *
 * @param WP_Term|null $term     The term, null on the screen adding one.
 * @param string       $taxonomy Taxonomy name.
 */
function render_noindex_field( $term, $taxonomy ) {
	$stored  = $term ? get_term_setting( $term, 'noindex' ) : '';
	$default = Robots\get_taxonomy_robots( $taxonomy );

	$choices = array(
		''        => 'noindex' === $default
			? __( 'Default (hidden from search results)', 'very-basic-seo' )
			: __( 'Default (shown in search results)', 'very-basic-seo' ),
		'index'   => __( 'Show in search results', 'very-basic-seo' ),
		'noindex' => __( 'Hide from search results', 'very-basic-seo' ),
	);
	?>
	<fieldset class="very-basic-seo-term-noindex">
		<legend class="screen-reader-text">
			<?php esc_html_e( 'Search engine visibility', 'very-basic-seo' ); ?>
		</legend>
		<?php foreach ( $choices as $value => $label ) : ?>
			<label>
				<input
					type="radio"
					name="<?php echo esc_attr( get_field_name( 'noindex' ) ); ?>"
					value="<?php echo esc_attr( $value ); ?>"
					<?php checked( $value, $stored ); ?>
				/>
				<?php echo esc_html( $label ); ?>
			</label>
			<br />
		<?php endforeach; ?>
	</fieldset>
	<?php
}

/**
 * Render the placeholders a field can use.
 *
 * The picker of the settings page, which the term screens load the same
 * script and styles for.
 *
 * @param string $setting Setting name, a key of `get_term_settings()`.
 */
function render_placeholder_picker( $setting ) {
	Settings\render_placeholder_picker(
		array(
			'label_for'    => get_field_id( $setting ),
			'placeholders' => 'taxonomy',
		)
	);
}

/**
 * Save a term's settings.
 *
 * Runs after Core has written the term, on every term it writes: the nonce
 * says the request came from one of the term screens, and a request without
 * one is left alone.
 *
 * @param int $term_id The term ID.
 */
function save_term_settings( $term_id ) {
	if ( ! isset( $_POST[ NONCE_NAME ] ) ) {
		return;
	}

	check_admin_referer( NONCE_ACTION, NONCE_NAME );

	if ( ! current_user_can( 'edit_term', $term_id ) ) {
		return;
	}

	foreach ( get_term_settings() as $setting => $storage ) {
		if ( ! isset( $_POST['very_basic_seo'][ $setting ] ) || ! is_string( $_POST['very_basic_seo'][ $setting ] ) ) {
			continue;
		}

		// Sanitized by `sanitize_setting()`, the setting's own callback.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$submitted = wp_unslash( $_POST['very_basic_seo'][ $setting ] );
		$value     = sanitize_setting( $submitted, $storage['meta'] );

		update_term_meta( $term_id, $storage['meta'], $value );
	}
}

/**
 * Enqueue the term screens' assets.
 *
 * The settings page's script and styles, which carry the placeholder picker
 * and the pills a template is shown as.
 *
 * @param string $hook_suffix The current admin page.
 */
function enqueue_term_assets( $hook_suffix ) {
	if ( ! in_array( $hook_suffix, array( 'edit-tags.php', 'term.php' ), true ) ) {
		return;
	}

	// The taxonomy of the screen being viewed, which is read rather than written.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$taxonomy = isset( $_REQUEST['taxonomy'] ) ? sanitize_key( $_REQUEST['taxonomy'] ) : '';

	if ( ! in_array( $taxonomy, Settings\get_supported_taxonomies(), true ) ) {
		return;
	}

	$plugin_file = dirname( __DIR__ ) . '/very-basic-seo.php';

	wp_enqueue_style(
		Settings\ASSET_HANDLE,
		plugins_url( 'assets/settings.css', $plugin_file ),
		array(),
		PLUGIN_VERSION
	);

	wp_enqueue_script(
		Settings\ASSET_HANDLE,
		plugins_url( 'assets/settings.js', $plugin_file ),
		array(),
		PLUGIN_VERSION,
		true
	);
}
