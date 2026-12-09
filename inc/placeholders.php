<?php
/**
 * Very Basic SEO: Placeholders.
 *
 * Placeholders are `%%name%%` tokens that can be used in the title and
 * description settings, replaced with the data of the request being rendered.
 *
 * Each placeholder belongs to one or more contexts, which match the settings
 * they can be used in: the home page, a post type, a taxonomy, author
 * archives and date archives.
 *
 * The syntax is the one Yoast SEO and Speedy SEO use, and the names match
 * theirs where the placeholder is the same.
 *
 * @package VeryBasicSEO
 */

namespace PWCC\VeryBasicSEO\Placeholders;

use PWCC\VeryBasicSEO\MetaDescription;
use PWCC\VeryBasicSEO\Settings;
use WP_Post;
use WP_Post_Type;
use WP_Query;
use WP_Term;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Get the contexts a placeholder can belong to.
 *
 * @return string[] Context names.
 */
function get_contexts() {
	return array( 'home', 'post', 'post_type_archive', 'taxonomy', 'author', 'date', 'post_format' );
}

/**
 * Get the placeholders.
 *
 * @return array[] {
 *     Placeholders, keyed by name.
 *
 *     @type string   $label    Label of the placeholder.
 *     @type string[] $contexts Contexts the placeholder can be used in.
 * }
 */
function get_placeholders() {
	$every_context = get_contexts();

	return array(
		'sitename'         => array(
			'label'    => __( 'Site title', 'very-basic-seo' ),
			'contexts' => $every_context,
		),
		'sitedesc'         => array(
			'label'    => __( 'Site tagline', 'very-basic-seo' ),
			'contexts' => $every_context,
		),
		'sep'              => array(
			'label'    => __( 'Separator', 'very-basic-seo' ),
			'contexts' => $every_context,
		),
		'page'             => array(
			'label'    => __( 'Page X', 'very-basic-seo' ),
			'contexts' => $every_context,
		),
		'page_x_of_y'      => array(
			'label'    => __( 'Page X of Y', 'very-basic-seo' ),
			'contexts' => $every_context,
		),
		'title'            => array(
			'label'    => __( 'Title', 'very-basic-seo' ),
			'contexts' => array( 'post' ),
		),
		'excerpt'          => array(
			'label'    => __( 'Excerpt', 'very-basic-seo' ),
			'contexts' => array( 'post' ),
		),
		'primary_category' => array(
			'label'    => __( 'First category', 'very-basic-seo' ),
			'contexts' => array( 'post' ),
		),
		'pt_single'        => array(
			'label'    => __( 'Post type, singular', 'very-basic-seo' ),
			'contexts' => array( 'post', 'post_type_archive' ),
		),
		'pt_plural'        => array(
			'label'    => __( 'Post type, plural', 'very-basic-seo' ),
			'contexts' => array( 'post', 'post_type_archive' ),
		),
		'pt_description'   => array(
			'label'    => __( 'Post type description', 'very-basic-seo' ),
			'contexts' => array( 'post_type_archive' ),
		),
		'term_title'       => array(
			'label'    => __( 'Term title', 'very-basic-seo' ),
			'contexts' => array( 'taxonomy', 'post_format' ),
		),
		'term_hierarchy'   => array(
			'label'    => __( 'Term hierarchy', 'very-basic-seo' ),
			'contexts' => array( 'taxonomy' ),
		),
		'term_description' => array(
			'label'    => __( 'Term description', 'very-basic-seo' ),
			'contexts' => array( 'taxonomy', 'post_format' ),
		),
		'pf_single'        => array(
			'label'    => __( 'Post format, singular', 'very-basic-seo' ),
			'contexts' => array( 'post_format' ),
		),
		'pf_plural'        => array(
			'label'    => __( 'Post format, plural', 'very-basic-seo' ),
			'contexts' => array( 'post_format' ),
		),
		'author'           => array(
			'label'    => __( 'Author name', 'very-basic-seo' ),
			'contexts' => array( 'author' ),
		),
		'author_bio'       => array(
			'label'    => __( 'Author biography', 'very-basic-seo' ),
			'contexts' => array( 'author' ),
		),
		'date'             => array(
			'label'    => __( 'Date', 'very-basic-seo' ),
			'contexts' => array( 'date' ),
		),
	);
}

/**
 * Get the placeholders of a context.
 *
 * @param string $context Context name.
 * @return array[] Placeholders of the context, keyed by name.
 */
function get_context_placeholders( $context ) {
	return array_filter(
		get_placeholders(),
		static function ( $placeholder ) use ( $context ) {
			return in_array( $context, $placeholder['contexts'], true );
		}
	);
}

/**
 * Get the token of a placeholder.
 *
 * @param string $name Placeholder name.
 * @return string The token, eg `%%title%%`.
 */
function get_token( $name ) {
	return "%%{$name}%%";
}

/**
 * Replace the placeholders of a template.
 *
 * Placeholders that are not in the template's context, and tokens that are
 * not placeholders, are removed. The result is tidied: whitespace is
 * collapsed and a separator left at either end is removed.
 *
 * @param mixed  $template The template.
 * @param string $context  Context of the template.
 * @param mixed  $queried_object   Optional. The queried object: a post, term or user.
 * @return string The template with its placeholders replaced, an empty string
 *                if the template is empty or replaced by nothing.
 */
function replace( $template, $context, $queried_object = null ) {
	return replace_values( $template, get_context_values( $context, $queried_object ) );
}

/**
 * Get the value of every placeholder of a context.
 *
 * The block editor is given the values of the post context, so it can replace
 * the placeholders of a description as PHP does. See `Editor\get_editor_data()`.
 *
 * @param string $context        Context name.
 * @param mixed  $queried_object Optional. The queried object: a post, term or user.
 * @return string[] The values, keyed by token.
 */
function get_context_values( $context, $queried_object = null ) {
	$values = array();

	foreach ( array_keys( get_context_placeholders( $context ) ) as $name ) {
		$values[ get_token( $name ) ] = get_value( $name, $queried_object );
	}

	return $values;
}

/**
 * Replace the tokens of a template with the values given.
 *
 * Tokens without a value, whether they are a placeholder of another context
 * or not a placeholder at all, are removed. Whitespace is collapsed, and a
 * separator the `%%sep%%` placeholder would leave beside an empty placeholder
 * is removed, whether it is at an end of the template or between two others.
 *
 * Only the separators the template writes are removed. A separator that is
 * part of a value, eg a post titled "For the love of -", is the value's own
 * and is kept: the template is divided at its `%%sep%%` tokens before its
 * values are replaced, so the two can be told apart.
 *
 * The block editor has an implementation of this, which the tests of both
 * check against the same cases. See `src/editor/placeholders.js`.
 *
 * @param mixed    $template The template.
 * @param string[] $values   The values of the placeholders, keyed by token.
 * @return string The template with its placeholders replaced, an empty string
 *                if the template is empty or replaced by nothing.
 */
function replace_values( $template, $values ) {
	if ( ! is_string( $template ) || '' === trim( $template ) ) {
		return '';
	}

	$separator = array_key_exists( get_token( 'sep' ), $values )
		? (string) $values[ get_token( 'sep' ) ]
		: (string) Settings\get_setting( 'title_separator' );

	/*
	 * The template is divided at its separators before its values are
	 * replaced, so a separator the template writes is told apart from one
	 * that is part of a value. The parts that are left empty are dropped,
	 * with the separators that would have been beside them.
	 */
	$parts = array_map(
		static function ( $part ) use ( $values ) {
			return replace_part( $part, $values );
		},
		explode( get_token( 'sep' ), $template )
	);

	$parts = array_filter(
		$parts,
		static function ( $part ) {
			return '' !== $part;
		}
	);

	$glue = '' === $separator ? ' ' : " {$separator} ";

	return trim( implode( $glue, $parts ) );
}

/**
 * Replace the tokens of a part of a template.
 *
 * A part is what lies between two of the template's separators, so it has no
 * separator of its own to replace.
 *
 * @param string   $part   The part of the template.
 * @param string[] $values The values of the placeholders, keyed by token.
 * @return string The part with its placeholders replaced, an empty string if
 *                it is replaced by nothing.
 */
function replace_part( $part, $values ) {
	$replaced = str_replace( array_keys( $values ), array_values( $values ), $part );

	// Remove the tokens that have no value.
	$replaced = (string) preg_replace( '/%%[a-z0-9_]+%%/i', '', $replaced );

	return tidy( $replaced );
}

/**
 * Whitespace, as `trim()` removes it.
 *
 * `\s` is not used: what it matches depends on the version of PCRE PHP is
 * built against, which from 10.43 matches the whitespace of every script
 * rather than ASCII's alone. The block editor has to collapse whitespace the
 * same way, so what is collapsed is spelled out here.
 *
 * @var string
 */
const WHITESPACE = ' \t\n\r\f\v';

/**
 * Tidy a template with its placeholders replaced.
 *
 * Collapses whitespace and trims the text. The separators of a template are
 * removed by `replace_values()`, which knows which of them the template
 * wrote.
 *
 * @param string $text The text.
 * @return string The tidied text.
 */
function tidy( $text ) {
	$text = (string) preg_replace( '/[' . WHITESPACE . ']+/u', ' ', $text );

	return trim( $text );
}

/**
 * Get the value of a placeholder.
 *
 * @param string $name   Placeholder name.
 * @param mixed  $queried_object Optional. The queried object: a post, term or user.
 * @return string The value, an empty string if the placeholder has none.
 */
function get_value( $name, $queried_object = null ) {
	switch ( $name ) {
		case 'sitename':
			return (string) get_bloginfo( 'name' );

		case 'sitedesc':
			return (string) get_bloginfo( 'description' );

		case 'sep':
			return (string) Settings\get_setting( 'title_separator' );

		case 'page':
			return get_page_value();

		case 'page_x_of_y':
			return get_page_x_of_y_value();

		case 'title':
			return $queried_object instanceof WP_Post ? (string) get_the_title( $queried_object ) : '';

		case 'excerpt':
			return $queried_object instanceof WP_Post ? MetaDescription\get_post_description( $queried_object ) : '';

		case 'primary_category':
			return get_primary_category( $queried_object );

		case 'pt_single':
		case 'pt_plural':
			return get_post_type_label( $queried_object, $name );

		case 'pt_description':
			return get_post_type_description( $queried_object );

		case 'term_title':
			return $queried_object instanceof WP_Term ? (string) $queried_object->name : '';

		case 'term_hierarchy':
			return get_term_hierarchy( $queried_object );

		case 'pf_single':
		case 'pf_plural':
			return get_post_format_name( $queried_object, $name );

		case 'term_description':
			return $queried_object instanceof WP_Term ? MetaDescription\clean_description( $queried_object->description ) : '';

		case 'author':
			return $queried_object instanceof WP_User ? (string) $queried_object->display_name : '';

		case 'author_bio':
			return $queried_object instanceof WP_User
				? MetaDescription\clean_description( get_the_author_meta( 'description', $queried_object->ID ) )
				: '';

		case 'date':
			return get_date_value();
	}

	return '';
}

/**
 * Get the number of the page being viewed.
 *
 * Posts split over several pages use the post's page, other requests use the
 * page of the query.
 *
 * @return int The page number, 1 when the request is not paginated.
 */
function get_page_number() {
	if ( is_singular() ) {
		$page = $GLOBALS['page'] ?? 1;

		return max( 1, (int) $page );
	}

	return max( 1, (int) get_query_var( 'paged' ) );
}

/**
 * Get the number of pages of the request.
 *
 * @return int The number of pages, 1 when the request is not paginated.
 */
function get_page_total() {
	if ( is_singular() ) {
		$numpages = $GLOBALS['numpages'] ?? 1;

		return max( 1, (int) $numpages );
	}

	$query = $GLOBALS['wp_query'] ?? null;

	return $query instanceof WP_Query ? max( 1, (int) $query->max_num_pages ) : 1;
}

/**
 * Get the page number of the request.
 *
 * The first page has nothing to say: it is the page a reader expects, and
 * saying so of every unpaged request would be noise.
 *
 * @return string The page number, an empty string on the first page.
 */
function get_page_value() {
	$page = get_page_number();

	if ( $page < 2 ) {
		return '';
	}

	return sprintf(
		/* translators: %s: Current page number. */
		__( 'Page %s', 'very-basic-seo' ),
		number_format_i18n( $page )
	);
}

/**
 * Get the page number and total of the request.
 *
 * Unlike the page number alone, this is shown on the first page too: of a
 * request with more than one page, the first is worth saying.
 *
 * @return string The page number and total, an empty string when the request
 *                has one page.
 */
function get_page_x_of_y_value() {
	$total = get_page_total();

	if ( $total < 2 ) {
		return '';
	}

	return sprintf(
		/* translators: 1: Current page number, 2: Total number of pages. */
		__( 'Page %1$s of %2$s', 'very-basic-seo' ),
		number_format_i18n( get_page_number() ),
		number_format_i18n( $total )
	);
}

/**
 * Get the name of a post's first category.
 *
 * The plugin has no primary category setting, so the post's first category is
 * used. Posts of a type without categories have none.
 *
 * @param mixed $queried_object The queried object.
 * @return string The category name, an empty string if the post has none.
 */
function get_primary_category( $queried_object ) {
	if ( ! $queried_object instanceof WP_Post || ! is_object_in_taxonomy( $queried_object->post_type, 'category' ) ) {
		return '';
	}

	$terms = get_the_terms( $queried_object, 'category' );

	if ( ! is_array( $terms ) || ! $terms ) {
		return '';
	}

	$term = reset( $terms );

	return $term instanceof WP_Term ? (string) $term->name : '';
}

/**
 * Get a label of a post type.
 *
 * The queried object of a post is the post, the queried object of a post type
 * archive is the post type itself: both name the post type the labels belong
 * to.
 *
 * @param mixed  $queried_object The queried object: a post or a post type.
 * @param string $name           Placeholder name, pt_single or pt_plural.
 * @return string The label, an empty string if the post type has none.
 */
function get_post_type_label( $queried_object, $name ) {
	$post_type = get_queried_post_type( $queried_object );

	if ( ! $post_type ) {
		return '';
	}

	return 'pt_single' === $name
		? (string) $post_type->labels->singular_name
		: (string) $post_type->labels->name;
}

/**
 * Get the description a post type was registered with.
 *
 * @param mixed $queried_object The queried object: a post or a post type.
 * @return string The description, an empty string if the post type has none.
 */
function get_post_type_description( $queried_object ) {
	$post_type = get_queried_post_type( $queried_object );

	if ( ! $post_type ) {
		return '';
	}

	return MetaDescription\clean_description( $post_type->description );
}

/**
 * Get the post type a queried object belongs to.
 *
 * @param mixed $queried_object The queried object: a post or a post type.
 * @return WP_Post_Type|false The post type, false if the object has none.
 */
function get_queried_post_type( $queried_object ) {
	if ( $queried_object instanceof WP_Post_Type ) {
		return $queried_object;
	}

	if ( ! $queried_object instanceof WP_Post ) {
		return false;
	}

	$post_type = get_post_type_object( $queried_object->post_type );

	return $post_type instanceof WP_Post_Type ? $post_type : false;
}

/**
 * Get the names of the post formats, in the singular and the plural.
 *
 * WordPress names a post format in the singular alone, in
 * `get_post_format_string()`, and names the term it stores a format as after
 * the format's slug, eg `post-format-aside`. An archive is of every post of
 * the format, so the plural is the name it needs.
 *
 * @return array[] {
 *     Names, keyed by format slug.
 *
 *     @type string $single The format's name.
 *     @type string $plural The format's name in the plural.
 * }
 */
function get_post_format_names() {
	return array(
		'aside'   => array(
			'single' => _x( 'Aside', 'Post format', 'very-basic-seo' ),
			'plural' => _x( 'Asides', 'Post format', 'very-basic-seo' ),
		),
		'chat'    => array(
			'single' => _x( 'Chat', 'Post format', 'very-basic-seo' ),
			'plural' => _x( 'Chats', 'Post format', 'very-basic-seo' ),
		),
		'gallery' => array(
			'single' => _x( 'Gallery', 'Post format', 'very-basic-seo' ),
			'plural' => _x( 'Galleries', 'Post format', 'very-basic-seo' ),
		),
		'link'    => array(
			'single' => _x( 'Link', 'Post format', 'very-basic-seo' ),
			'plural' => _x( 'Links', 'Post format', 'very-basic-seo' ),
		),
		'image'   => array(
			'single' => _x( 'Image', 'Post format', 'very-basic-seo' ),
			'plural' => _x( 'Images', 'Post format', 'very-basic-seo' ),
		),
		'quote'   => array(
			'single' => _x( 'Quote', 'Post format', 'very-basic-seo' ),
			'plural' => _x( 'Quotes', 'Post format', 'very-basic-seo' ),
		),
		'status'  => array(
			'single' => _x( 'Status', 'Post format', 'very-basic-seo' ),
			'plural' => _x( 'Statuses', 'Post format', 'very-basic-seo' ),
		),
		'video'   => array(
			'single' => _x( 'Video', 'Post format', 'very-basic-seo' ),
			'plural' => _x( 'Videos', 'Post format', 'very-basic-seo' ),
		),
		'audio'   => array(
			'single' => _x( 'Audio', 'Post format', 'very-basic-seo' ),
			'plural' => _x( 'Audio', 'Post format', 'very-basic-seo' ),
		),
	);
}

/**
 * Get the name of a post format archive's format.
 *
 * @param mixed  $queried_object The queried object.
 * @param string $name           Placeholder name, pf_single or pf_plural.
 * @return string The format's name, an empty string if there is no format.
 */
function get_post_format_name( $queried_object, $name ) {
	if ( ! $queried_object instanceof WP_Term || 'post_format' !== $queried_object->taxonomy ) {
		return '';
	}

	$slug  = str_replace( 'post-format-', '', $queried_object->slug );
	$names = get_post_format_names();

	if ( ! isset( $names[ $slug ] ) ) {
		return '';
	}

	return 'pf_single' === $name ? $names[ $slug ]['single'] : $names[ $slug ]['plural'];
}

/**
 * Get a term and its ancestors, from the top of the hierarchy down.
 *
 * The names are joined with the title separator.
 *
 * @param mixed $queried_object The queried object.
 * @return string The term's hierarchy, an empty string if there is no term.
 */
function get_term_hierarchy( $queried_object ) {
	if ( ! $queried_object instanceof WP_Term ) {
		return '';
	}

	$names = array();

	foreach ( array_reverse( get_ancestors( $queried_object->term_id, $queried_object->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
		$ancestor = get_term( $ancestor_id, $queried_object->taxonomy );

		if ( $ancestor instanceof WP_Term ) {
			$names[] = $ancestor->name;
		}
	}

	$names[] = $queried_object->name;

	$separator = (string) Settings\get_setting( 'title_separator' );
	$separator = '' === $separator ? ' ' : " {$separator} ";

	return implode( $separator, $names );
}

/**
 * Get the date of the date archive being viewed.
 *
 * The date is formatted to the granularity of the archive: the site's date
 * format for a day, the month and year for a month, the year for a year.
 *
 * @return string The date, an empty string outside a date archive.
 */
function get_date_value() {
	if ( ! is_date() ) {
		return '';
	}

	$year  = (int) get_query_var( 'year' );
	$month = (int) get_query_var( 'monthnum' );
	$day   = (int) get_query_var( 'day' );

	if ( ! $year ) {
		return '';
	}

	if ( ! $month ) {
		return (string) $year;
	}

	$format = $day
		? (string) get_option( 'date_format' )
		/* translators: Month archive date format. See https://www.php.net/manual/datetime.format.php */
		: __( 'F Y', 'very-basic-seo' );

	// Midday, so the date is the same either side of a change in offset.
	$date = \DateTimeImmutable::createFromFormat(
		'Y-n-j H:i:s',
		sprintf( '%d-%d-%d 12:00:00', $year, $month, $day ? $day : 1 ),
		wp_timezone()
	);

	if ( ! $date ) {
		return '';
	}

	return (string) wp_date( $format, $date->getTimestamp() );
}
