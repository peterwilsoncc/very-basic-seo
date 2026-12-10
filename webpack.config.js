/**
 * Extends the `@wordpress/scripts` webpack config.
 *
 * The build directory is shared with `@wordpress/build`, which builds the
 * settings page, see routes/. Left to itself webpack empties the directory
 * each time it writes to it, taking the settings page with it. `npm run build`
 * empties the directory once, before either tool runs.
 */
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );

module.exports = {
	...defaultConfig,
	output: {
		...defaultConfig.output,
		clean: false,
	},
};
