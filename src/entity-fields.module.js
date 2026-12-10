/**
 * Very Basic SEO: the JavaScript half of the plugin's entity fields.
 *
 * WordPress imports this script module for the fields the plugin registers,
 * see inc/fields.php: its default export maps the id of each field to the
 * parts of it that are JavaScript.
 *
 * The parts use the editor's packages, which `@wordpress/scripts` can not yet
 * build a script module with. They are built into the block editor script
 * instead, see src/editor/entity-fields.js, which has run by the time the
 * editor imports this module.
 */
export default window.veryBasicSeoEntityFields ?? {};
