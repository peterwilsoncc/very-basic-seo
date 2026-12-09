<?php
/**
 * Very Basic SEO: social profiles.
 *
 * The social profiles of the site and of each user, and the data describing
 * them. One array describes every profile, so the settings page and the user
 * profile screen always offer the same list, and the tags naming an account
 * are built from the same regular expressions wherever the URL is stored.
 *
 * A profile is stored as the URL of the account, which is what a reader
 * follows and what `rel="me"` needs. Some tags name an account as a handle
 * instead, eg `twitter:creator`, so each profile that has a handle carries
 * the pattern its URL is read with and the format the handle is written in.
 *
 * The site's profiles are the `social_profiles` setting, see `inc/settings.php`.
 * A user's profiles are user meta, one key per profile, edited at the foot of
 * the user profile screen.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\SocialProfiles;

use WP_User;

use function PWCC\VeryBasicSEO\prepare_output_url;

use const PWCC\VeryBasicSEO\PLUGIN_VERSION;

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
 * Get the social profiles the site and its users can hold.
 *
 * Each profile is keyed by its name, which is both the key of the
 * `social_profiles` setting and, with `USER_META_PREFIX`, the user meta key
 * the user's own profile is stored under.
 *
 * `handle_pattern` is matched against the path of the profile URL, so a
 * pattern starts at the leading slash and a host is never part of it. The
 * named groups it captures, and `{host}`, are what `handle_format` writes
 * the handle from. A profile no tag names as a handle leaves both empty.
 *
 * @return array[] {
 *     Each profile, keyed by name, in the order they are offered.
 *
 *     @type array $profile {
 *         @type string $label          Label of the profile's field.
 *         @type string $site_tag       Tag naming the site's account, empty for none.
 *         @type string $author_tag     Tag naming a post author's account, empty for none.
 *         @type string $handle_pattern Pattern the handle is read from the URL path with, empty for none.
 *         @type string $handle_format  Format the handle is written in, empty for none.
 *     }
 * }
 */
function get_profiles() {
	$profiles = array(
		'facebook'  => array(
			'label'          => __( 'Facebook URL', 'very-basic-seo' ),
			'site_tag'       => 'article:publisher',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
		'x'         => array(
			'label'          => __( 'X URL', 'very-basic-seo' ),
			'site_tag'       => 'twitter:site',
			'author_tag'     => 'twitter:creator',
			'handle_pattern' => '#^/@?(?P<handle>[A-Za-z0-9_]{1,15})/?$#',
			'handle_format'  => '@{handle}',
		),
		'mastodon'  => array(
			'label'          => __( 'Mastodon URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => 'fediverse:creator',
			// `/@username`, as a profile is linked, or `/users/username`, as it is served.
			'handle_pattern' => '#^/(?:@|users/)?(?P<handle>[A-Za-z0-9_]{1,30})/?$#',
			'handle_format'  => '@{handle}@{host}',
		),
		'bluesky'   => array(
			'label'          => __( 'Bluesky URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
		'instagram' => array(
			'label'          => __( 'Instagram URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
		'linkedin'  => array(
			'label'          => __( 'LinkedIn URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
		'youtube'   => array(
			'label'          => __( 'YouTube URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
		'wikipedia' => array(
			'label'          => __( 'Wikipedia URL', 'very-basic-seo' ),
			'site_tag'       => '',
			'author_tag'     => '',
			'handle_pattern' => '',
			'handle_format'  => '',
		),
	);

	/**
	 * Filters the social profiles the site and its users can hold.
	 *
	 * The settings page, the user profile screen, the tags naming an account
	 * and the `rel="me"` links all read this array, so a profile added here
	 * is offered and rendered everywhere. Removing one leaves whatever is
	 * already stored under its name in place, unread.
	 *
	 * @param array[] $profiles Each profile, keyed by name. See `get_profiles()`
	 *                          for the members of a profile.
	 */
	$profiles = apply_filters( 'very_basic_seo_social_profiles', $profiles );

	if ( ! is_array( $profiles ) ) {
		return array();
	}

	$defaults = array(
		'label'          => '',
		'site_tag'       => '',
		'author_tag'     => '',
		'handle_pattern' => '',
		'handle_format'  => '',
	);

	$prepared = array();

	foreach ( $profiles as $name => $profile ) {
		if ( ! is_string( $name ) || '' === $name || ! is_array( $profile ) ) {
			continue;
		}

		$prepared[ $name ] = array_map( 'strval', array_merge( $defaults, array_intersect_key( $profile, $defaults ) ) );
	}

	return $prepared;
}

/**
 * Get the name of each social profile.
 *
 * @return string[] Name of each profile, in the order they are offered.
 */
function get_profile_names() {
	return array_keys( get_profiles() );
}

/**
 * Get one social profile's data.
 *
 * @param string $name Name of the profile.
 * @return array|false The profile, false if there is no profile of that name.
 */
function get_profile_data( $name ) {
	$profiles = get_profiles();

	return $profiles[ $name ] ?? false;
}

/**
 * Get the labels of the social profiles.
 *
 * @return string[] Label of each profile, keyed by name.
 */
function get_profile_labels() {
	return wp_list_pluck( get_profiles(), 'label' );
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
	foreach ( get_profile_names() as $name ) {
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
 * Get a handle from a profile URL.
 *
 * The URL is read with the profile's own pattern, matched against the path
 * alone, and written with its format: `{host}` is the host of the URL and
 * every other `{name}` a named group the pattern captured.
 *
 * A profile is the account and nothing else, so a URL of several parts, eg
 * one of a network's own pages, holds no handle.
 *
 * @param string $name Name of the profile.
 * @param string $url  URL of the account.
 * @return string The handle, eg `@example`, an empty string when the profile
 *                is not named as a handle or the URL holds no account.
 */
function get_handle( $name, $url ) {
	$profile = get_profile_data( $name );

	if ( ! $profile || '' === $profile['handle_pattern'] || '' === $profile['handle_format'] ) {
		return '';
	}

	$url = prepare_output_url( $url );

	if ( ! $url ) {
		return '';
	}

	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	$path = (string) wp_parse_url( $url, PHP_URL_PATH );

	if ( '' === $host || ! preg_match( $profile['handle_pattern'], $path, $matches ) ) {
		return '';
	}

	$replacements = array( '{host}' => $host );

	foreach ( $matches as $key => $value ) {
		if ( is_string( $key ) ) {
			$replacements[ '{' . $key . '}' ] = $value;
		}
	}

	return strtr( $profile['handle_format'], $replacements );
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

	foreach ( get_profile_names() as $name ) {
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

	$profiles = get_profiles();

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

	wp_enqueue_script(
		ASSET_HANDLE,
		plugins_url( 'assets/user-profile.js', dirname( __DIR__ ) . '/very-basic-seo.php' ),
		array(),
		PLUGIN_VERSION,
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

	foreach ( get_profile_names() as $name ) {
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
