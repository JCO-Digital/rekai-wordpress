<?php
/**
 * Rek.ai shortcodes.
 *
 * @package Rekai
 */

namespace Rekai;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalizes shortcode attributes into the block attribute format.
 *
 * WordPress passes an empty string (not an array) when a shortcode has no attributes, and
 * lowercases every attribute name, while the shared attribute helpers expect the block's
 * camelCase names (e.g. "nrOfHits"). This maps known names back to their block casing and
 * converts boolean flags from their "true"/"false" string form.
 *
 * @param array|string $atts Raw shortcode attributes, as passed by WordPress.
 * @return array Attributes keyed by their block attribute names.
 */
function normalize_shortcode_atts( $atts ): array {
	if ( ! is_array( $atts ) ) {
		return array();
	}

	$known    = array(
		'blockType',
		'nrOfHits',
		'headerHeadingLevel',
		'headerText',
		'showHeader',
		'pathOption',
		'rootPathLevel',
		'limitations',
		'renderStyle',
		'listCols',
		'cols',
		'showImage',
		'fallbackImgSrc',
		'showIngress',
		'ingressMaxLength',
		'showLangs',
		'allowedLangs',
		'tags',
		'subTree',
		'excludeTree',
		'extraAttributes',
		'qnaRenderMode',
	);
	$booleans = array( 'showHeader', 'showImage', 'showIngress', 'showLangs' );
	$lookup   = array_combine( array_map( 'strtolower', $known ), $known );

	$normalized = array();
	foreach ( $atts as $key => $value ) {
		// Valueless attributes (e.g. [rekai-prediction foo]) get numeric keys; nothing uses them.
		if ( is_int( $key ) ) {
			continue;
		}
		$key = $lookup[ strtolower( $key ) ] ?? $key;
		if ( in_array( $key, $booleans, true ) ) {
			$value = filter_var( $value, FILTER_VALIDATE_BOOLEAN );
		}
		$normalized[ $key ] = $value;
	}

	return $normalized;
}

/**
 * Generates and returns a prediction shortcode. It passes the shortcode attributes to the HTML
 * element as data attributes.
 *
 * @param array|string $atts Shortcode attributes.
 * @return string Generated HTML for embed.
 */
function prediction( $atts ) {
	// Same default as the block's blockType attribute.
	$atts = normalize_shortcode_atts( $atts ) + array( 'blockType' => 'recommendations' );

	$dataset = generate_data_attributes( $atts );

	// Return custom embed code.
	return '<div class="rek-prediction" ' . dataset_to_attributes( $dataset ) . '></div>';
}
add_shortcode( 'rekai-prediction', '\Rekai\prediction' );


/**
 * Generates and returns a questions and answers shortcode.
 *
 * @param array|string $atts Shortcode attributes.
 * @return string Generated HTML for embed.
 */
function qna( $atts ) {
	$atts               = normalize_shortcode_atts( $atts );
	$atts['entitytype'] = 'rekai-qna';
	$atts['blockType']  = 'qna';

	if ( 'server' === resolve_qna_render_mode( (string) ( $atts['qnaRenderMode'] ?? 'default' ) ) ) {
		$post_id = get_the_ID();
		if ( empty( $post_id ) && isset( $GLOBALS['post']->ID ) ) {
			$post_id = $GLOBALS['post']->ID;
		}
		$ssr_html = fetch_qna_ssr_html( (int) $post_id, $atts );

		// Deliberately not falling back to prediction() (client-side rendering) here: it
		// scopes results differently (broader "related content" matching rather than this
		// exact page), so a fallback would silently show a different result set than what
		// SSR was configured to show - render an empty block instead.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see blocks/src/recommendations/render.php.
		return $ssr_html ?? '<div class="rek-prediction--ssr"></div>';
	}

	return prediction( $atts );
}
add_shortcode( 'rekai-qna', '\Rekai\qna' );
