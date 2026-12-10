/**
 * Extends the `@wordpress/scripts` webpack config.
 *
 * Two kinds of thing are built here: the plugin's scripts, from the entry
 * points `npm run build` passes on the command line, and the script module of
 * the plugin's entity fields, src/entity-fields.module.js, which has to be an
 * entry point of its own because `@wordpress/scripts` only discovers modules
 * through a block's `viewScriptModule`. Building the module gives it an asset
 * file, and so a version of its own, the way every script has one, see
 * `PWCC\VeryBasicSEO\Editor\get_asset()`.
 *
 * The build directory is shared with `@wordpress/build`, which builds the
 * settings page, see routes/. Left to itself webpack empties the directory
 * each time it writes to it, taking the settings page with it. `npm run build`
 * empties the directory once, before either tool runs.
 */
const { resolve } = require( 'path' );

// Set before the config is required: it exports the module build only with
// the flag set.
process.env.WP_EXPERIMENTAL_MODULES = 'true';

const [
	scriptConfig,
	moduleConfig,
] = require( '@wordpress/scripts/config/webpack.config' );

module.exports = [
	{
		...scriptConfig,
		output: {
			...scriptConfig.output,
			clean: false,
		},
	},
	{
		...moduleConfig,
		entry: {
			'entity-fields.module': resolve(
				__dirname,
				'src/entity-fields.module.js'
			),
		},
		output: {
			...moduleConfig.output,
			clean: false,
		},
	},
];
