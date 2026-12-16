<?php
/**
 * Rest backend functions.
 *
 * @package Rekai
 */

namespace Rekai;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_REST_Response;

add_action( 'rest_api_init', 'Rekai\add_endpoints' );

const NS = 'rekai/v1';
/**
 * Define rest endpoints.
 *
 * @return void
 */
function add_endpoints(): void {
	register_rest_route(
		NS,
		'/posts',
		array(
			'methods'             => 'GET',
			'callback'            => 'Rekai\get_posts',
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
		)
	);
}

/**
 * Get all posts and their paths.
 *
 * @return WP_REST_Response
 */
function get_posts(): WP_REST_Response {
	$response      = new \WP_REST_Response();
	$blocked_types = array( 'attachment' );
	$types         = array();
	$results       = array();
	foreach ( get_post_types( array( 'public' => 'true' ), 'objects' ) as $type ) {
		if ( in_array( $type->name, $blocked_types, true ) ) {
			continue;
		}
		$types[] = $type->name;

		if ( $type->rewrite ) {
			$results[] = array(
				'id'    => 0,
				'link'  => '/' . $type->rewrite['slug'] . '/',
				'label' => $type->label,
			);
		}
	}

	// Every published post is listed, since the block editor's token fields pick from the
	// full list. Skip loading post meta, which the titles and permalinks don't need.
	$args = array(
		'post_type'              => $types,
		'posts_per_page'         => -1,
		'update_post_meta_cache' => false,
	);
	foreach ( \get_posts( $args ) as $post ) {
		$results[] = array(
			'id'    => $post->ID,
			'link'  => get_post_link( $post->ID ),
			'label' => $post->post_title,
		);
	}

	$response->set_data( $results );

	return $response;
}

/**
 * Get post permalink and convert it to an absolute path.
 *
 * @param mixed $id Post ID.
 * @return string
 */
function get_post_link( $id ) {
	return wp_make_link_relative( get_permalink( $id ) );
}
