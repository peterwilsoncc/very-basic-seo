<?php
/**
 * Very Basic SEO: A user's own social accounts.
 *
 * Each user's accounts are user meta, one key per network, edited at the foot
 * of the user profile screen. The networks themselves are
 * `inc/social/networks.php`, and which account a tag names is
 * `inc/social/accounts.php`.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Social\UserAccounts;

use PWCC\VeryBasicSEO\Editor;
use PWCC\VeryBasicSEO\Social\Networks;
use WP_User;

use function PWCC\VeryBasicSEO\prepare_output_url;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Prefix of the user meta key each profile is stored under.
 *
 * The key is the prefix and the name of the profile, eg `very_basic_seo_x`.
 *
 * @var string
 */
const USER_META_PREFIX = 'very_basic_seo_';

/**
 * Handle of the user profile screen's script.
 *
 * @var string
 */
const ASSET_HANDLE = 'very-basic-seo-user-profile';

/**
 * Name of the script, as it is built from src/user-profile.js.
 *
 * @var string
 */
const ASSET_NAME = 'user-profile';

/**
 * ID of the element holding the social profile fields.
 *
 * @var string
 */
const SECTION_ID = 'very-basic-seo-profiles';

/**
 * Bootstrap the social profiles.
 */
function bootstrap() {
	add_action( 'init', __NAMESPACE__ . '\\register_user_meta' );

	add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\\enqueue_user_assets' );

	add_action( 'show_user_profile', __NAMESPACE__ . '\\render_user_fields' );
	add_action( 'edit_user_profile', __NAMESPACE__ . '\\render_user_fields' );
	add_action( 'personal_options_update', __NAMESPACE__ . '\\save_user_fields' );
	add_action( 'edit_user_profile_update', __NAMESPACE__ . '\\save_user_fields' );
}

/**
 * Get the user meta key a user's profile is stored under.
 *
 * @param string $name Name of the profile.
 * @return string The meta key.
 */
function get_user_meta_key( $name ) {
	return USER_META_PREFIX . $name;
}

/**
 * Register each profile as user meta.
 *
 * The meta is not exposed to the REST API: the profiles reach the front end
 * as tags and links rather than as data an editor reads.
 */
function register_user_meta() {
	foreach ( Networks\get_profile_names() as $name ) {
		register_meta(
			'user',
			get_user_meta_key( $name ),
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => 'sanitize_url',
				'show_in_rest'      => false,
			)
		);
	}
}

/**
 * Get a user's social profiles.
 *
 * A profile the user has no URL for, or whose URL is emptied by escaping, is
 * left out: the profiles are rendered as tags and links, and there is nothing
 * to render without a URL.
 *
 * @param int $user_id ID of the user.
 * @return string[] URL of each profile, keyed by profile name, in the order
 *                  the profiles are offered.
 */
function get_user_urls( $user_id ) {
	$urls = array();

	if ( ! $user_id ) {
		return $urls;
	}

	foreach ( Networks\get_profile_names() as $name ) {
		$url = prepare_output_url( get_user_meta( $user_id, get_user_meta_key( $name ), true ) );

		if ( $url ) {
			$urls[ $name ] = $url;
		}
	}

	return $urls;
}

/**
 * Get one of a user's social profiles.
 *
 * @param int    $user_id ID of the user.
 * @param string $name    Name of the profile.
 * @return string The URL, an empty string when the user has no URL for it.
 */
function get_user_url( $user_id, $name ) {
	return get_user_urls( $user_id )[ $name ] ?? '';
}

/**
 * Render the social profile fields on the user profile screen.
 *
 * Core offers no action between the biographical fields and the account
 * management fields, so the profiles are rendered at the foot of the screen,
 * where `show_user_profile` and `edit_user_profile` run, in a container the
 * screen's script moves to follow the biographical fields. Without the script
 * they are shown, labelled and saved where they are rendered.
 *
 * @param WP_User $user The user being edited.
 */
function render_user_fields( $user ) {
	if ( ! $user instanceof WP_User || ! current_user_can( 'edit_user', $user->ID ) ) {
		return;
	}

	$profiles = Networks\get_profiles();

	if ( ! $profiles ) {
		return;
	}

	?>
	<div id="<?php echo esc_attr( SECTION_ID ); ?>">
	<h2><?php esc_html_e( 'Social profiles', 'very-basic-seo' ); ?></h2>

	<p>
		<?php
		esc_html_e(
			'The profiles of this user, used to credit them as the author of a post. A profile left empty falls back to the site\'s own, under Settings, then Very Basic SEO.',
			'very-basic-seo'
		);
		?>
	</p>

	<table class="form-table" role="presentation">
		<?php foreach ( $profiles as $name => $profile ) : ?>
			<?php $field_id = 'very_basic_seo_profile_' . $name; ?>
			<tr class="user-very-basic-seo-profile-wrap">
				<th>
					<label for="<?php echo esc_attr( $field_id ); ?>"><?php echo esc_html( $profile['label'] ); ?></label>
				</th>
				<td>
					<input
						type="url"
						name="<?php echo esc_attr( 'very_basic_seo_profiles[' . $name . ']' ); ?>"
						id="<?php echo esc_attr( $field_id ); ?>"
						value="<?php echo esc_attr( get_user_meta( $user->ID, get_user_meta_key( $name ), true ) ); ?>"
						class="regular-text"
					/>
				</td>
			</tr>
		<?php endforeach; ?>
	</table>
	</div>
	<?php
}

/**
 * Enqueue the user profile screen's script.
 *
 * @param string $hook_suffix Hook suffix of the current admin page.
 */
function enqueue_user_assets( $hook_suffix ) {
	if ( 'profile.php' !== $hook_suffix && 'user-edit.php' !== $hook_suffix ) {
		return;
	}

	$asset = Editor\get_asset( ASSET_NAME );

	if ( null === $asset ) {
		return;
	}

	wp_enqueue_script(
		ASSET_HANDLE,
		plugins_url( 'build/user-profile.js', dirname( __DIR__, 2 ) . '/very-basic-seo.php' ),
		$asset['dependencies'],
		$asset['version'],
		true
	);
}

/**
 * Save the social profile fields of the user profile screen.
 *
 * @param int $user_id ID of the user being saved.
 */
function save_user_fields( $user_id ) {
	if ( ! current_user_can( 'edit_user', $user_id ) ) {
		return;
	}

	check_admin_referer( 'update-user_' . $user_id );

	foreach ( Networks\get_profile_names() as $name ) {
		$meta_key = get_user_meta_key( $name );
		$url      = '';

		if ( isset( $_POST['very_basic_seo_profiles'][ $name ] ) && is_string( $_POST['very_basic_seo_profiles'][ $name ] ) ) {
			$url = sanitize_url( wp_unslash( $_POST['very_basic_seo_profiles'][ $name ] ) );
		}

		if ( '' === $url ) {
			delete_user_meta( $user_id, $meta_key );
			continue;
		}

		update_user_meta( $user_id, $meta_key, $url );
	}
}
