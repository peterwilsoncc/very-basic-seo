<?php
/**
 * Very Basic SEO: Yoast SEO template conversion.
 *
 * Both plugins write a template as `%%name%%` placeholders in a line of text,
 * so a template is converted by renaming its placeholders. The names differ,
 * and so does what a few of the shared ones stand for: Yoast SEO's `%%page%%`
 * is `Page 2 of 5`, which this plugin calls `%%page_x_of_y%%` and renders
 * `%%page%%` as `Page 2`.
 *
 * A placeholder is only kept where this plugin offers it: the names are
 * checked against the placeholders of the context the template is rendered
 * in, so a `%%term_title%%` left in a post type's title template is dropped
 * rather than rendered as nothing. Every dropped placeholder is reported.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\WPCLI\Yoast\Templates;

use PWCC\VeryBasicSEO\Placeholders;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get the placeholder each of Yoast SEO's is written as.
 *
 * Only the placeholders this plugin has an equivalent for are listed: any
 * other is dropped, see `convert()`. `%%archive_title%%` and `%%name%%` stand
 * for different things in different templates, so they are resolved by
 * context instead, see `get_context_map()`.
 *
 * @return string[] This plugin's placeholder name, keyed by Yoast SEO's.
 */
function get_map() {
	return array(
		// The same thing under the same name.
		'sitename'             => 'sitename',
		'sitedesc'             => 'sitedesc',
		'sep'                  => 'sep',
		'title'                => 'title',
		'excerpt'              => 'excerpt',
		'primary_category'     => 'primary_category',
		'pt_single'            => 'pt_single',
		'pt_plural'            => 'pt_plural',
		'term_title'           => 'term_title',
		'term_description'     => 'term_description',
		'term_hierarchy'       => 'term_hierarchy',
		'date'                 => 'date',

		// The same thing under another name.
		'excerpt_only'         => 'excerpt',
		'tag'                  => 'term_title',
		'category_title'       => 'term_title',
		'tag_description'      => 'term_description',
		'category_description' => 'term_description',
		'user_description'     => 'author_bio',

		/*
		 * Yoast SEO's `%%page%%` is `Page 2 of 5`, which this plugin writes as
		 * `%%page_x_of_y%%`. Its `%%pagenumber%%` and `%%pagetotal%%` are the
		 * bare numbers, which this plugin has nothing for, so they are dropped.
		 */
		'page'                 => 'page_x_of_y',

		/*
		 * Yoast SEO's `%%category%%` is every category of a post, comma
		 * separated. This plugin has the first category alone, which is the
		 * nearest thing to it.
		 */
		'category'             => 'primary_category',
	);
}

/**
 * Get the placeholders whose meaning depends on the template they are in.
 *
 * `%%archive_title%%` is the title of whichever archive is being rendered and
 * `%%name%%` is the author of whichever object is, so each is read as the
 * placeholder naming the subject of the template's own context.
 *
 * @return array[] This plugin's placeholder name, keyed by Yoast SEO's and
 *                 then by placeholder context.
 */
function get_context_map() {
	return array(
		'archive_title' => array(
			'post'              => 'title',
			'post_type_archive' => 'pt_plural',
			'taxonomy'          => 'term_title',
			'post_format'       => 'pf_plural',
			'author'            => 'author',
			'date'              => 'date',
		),
		'name'          => array(
			'author' => 'author',
		),
	);
}

/**
 * Convert one of Yoast SEO's templates.
 *
 * @param mixed  $template The template, as Yoast SEO stores it.
 * @param string $context  Placeholder context the template is rendered in,
 *                         one of `Placeholders\get_contexts()`.
 * @return array {
 *     The converted template.
 *
 *     @type string   $template The template, written with this plugin's placeholders.
 *     @type string[] $dropped  Name of each of Yoast SEO's placeholders that was dropped.
 * }
 */
function convert( $template, $context ) {
	if ( ! is_string( $template ) || '' === trim( $template ) ) {
		return array(
			'template' => '',
			'dropped'  => array(),
		);
	}

	$supported   = Placeholders\get_context_placeholders( $context );
	$context_map = get_context_map();
	$map         = get_map();
	$dropped     = array();

	$converted = preg_replace_callback(
		'/%%([a-z0-9_-]+)%%/i',
		static function ( $matches ) use ( $supported, $context_map, $map, $context, &$dropped ) {
			$name = strtolower( $matches[1] );

			if ( isset( $context_map[ $name ] ) ) {
				$replacement = $context_map[ $name ][ $context ] ?? '';
			} else {
				$replacement = $map[ $name ] ?? '';
			}

			if ( '' === $replacement || ! isset( $supported[ $replacement ] ) ) {
				$dropped[] = $name;
				return '';
			}

			return Placeholders\get_token( $replacement );
		},
		$template
	);

	return array(
		'template' => tidy( $converted ),
		'dropped'  => array_values( array_unique( $dropped ) ),
	);
}

/**
 * Tidy a template a placeholder was dropped from.
 *
 * Dropping a placeholder leaves the whitespace that surrounded it, and may
 * leave a separator with nothing on one side of it. Both are tidied so the
 * converted template reads as one written by hand.
 *
 * @param string $template The converted template.
 * @return string The tidied template.
 */
function tidy( $template ) {
	$separator = preg_quote( Placeholders\get_token( 'sep' ), '/' );

	// A separator at either end of the template, or next to another, has nothing to separate.
	$patterns = array(
		'/^(?:\s*' . $separator . ')+/',
		'/(?:' . $separator . '\s*)+$/',
		'/' . $separator . '(?:\s*' . $separator . ')+/',
	);

	$replacements = array( '', '', Placeholders\get_token( 'sep' ) );

	do {
		$before   = $template;
		$template = preg_replace( $patterns, $replacements, $template );
	} while ( $template !== $before );

	/*
	 * Collapse the whitespace a dropped placeholder leaves, keeping the lines
	 * of a description: a placeholder that was a line of its own leaves a
	 * blank line, which is collapsed with it.
	 */
	$template = preg_replace( '/[^\S\n]+/', ' ', $template );
	$template = preg_replace( '/ ?\n[\s]*/', "\n", $template );

	return trim( $template );
}

/**
 * Convert a template and record what was dropped from it.
 *
 * The reporting wrapper around `convert()`: a dropped placeholder is turned
 * into the notice `migrate` shows once for every template that dropped it.
 *
 * @param mixed    $template The template, as Yoast SEO stores it.
 * @param string   $context  Placeholder context the template is rendered in.
 * @param string[] $notices  Notices gathered so far. Passed by reference.
 * @return string The template, written with this plugin's placeholders.
 */
function convert_and_report( $template, $context, &$notices ) {
	$converted = convert( $template, $context );

	foreach ( $converted['dropped'] as $name ) {
		$notices[] = sprintf( 'Dropped %%%%%s%%%%, which Very Basic SEO has no placeholder for.', $name );
	}

	return $converted['template'];
}
