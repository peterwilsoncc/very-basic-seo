/**
 * What PHP tells the settings page.
 *
 * The setting itself is read and saved through the REST API. This is the
 * rest: what there is to configure, and what each setting falls back to while
 * it is empty. See `get_boot_page_data()` in inc/settings.php.
 */

/**
 * Name of the option the settings are stored in.
 *
 * @type {string}
 */
export const OPTION = 'very_basic_seo';

/**
 * The data of the settings page.
 *
 * @type {Object}
 */
export const config = window.veryBasicSeoSettings ?? {};

/**
 * Read a setting that is keyed by post type, taxonomy, archive or profile.
 *
 * PHP has one array for a list and a map, so a setting with nothing in it
 * arrives as an empty list rather than an empty object.
 *
 * @param {unknown} value The setting.
 * @return {Object} The setting, as an object.
 */
export function asMap( value ) {
	return value && typeof value === 'object' && ! Array.isArray( value )
		? value
		: {};
}

/**
 * Set one key of a setting that is keyed by post type, taxonomy, archive or
 * profile.
 *
 * A key set to what it would be anyway is removed, as it is when the setting
 * is saved. A setting left with no keys is the empty list PHP sends for one,
 * so undoing a change leaves the settings as they were loaded, with nothing
 * to save.
 *
 * @param {unknown} map   The setting.
 * @param {string}  key   The key to set.
 * @param {unknown} value The value of the key.
 * @param {unknown} empty The value the key has when it is not set.
 * @return {Object|Array} The setting.
 */
export function setMapValue( map, key, value, empty = '' ) {
	const next = { ...asMap( map ) };

	if ( value === empty || value === undefined || value === null ) {
		delete next[ key ];
	} else {
		next[ key ] = value;
	}

	return Object.keys( next ).length ? next : [];
}
