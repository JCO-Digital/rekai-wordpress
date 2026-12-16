<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * @package Rekai
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Deletes the plugin's settings and cached Q&A results from the current site.
 *
 * @return void
 */
function rekai_uninstall_site(): void {
	global $wpdb;

	$options = array(
		'rekai_is_enabled',
		'rekai_embed_code',
		'rekai_autocomplete_mode',
		'rekai_autocomplete_automatic_selector',
		'rekai_autocomplete_nrofhits',
		'rekai_autocomplete_navigate_on_click',
		'rekai_autocomplete_usecurrentlang',
		'rekai_test_mode',
		'rekai_credentials_logged_in_only',
		'rekai_use_mock_data',
		'rekai_project_id',
		'rekai_secret_key',
		'rekai_qna_render_mode',
		'rekai_consent_mode',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Server-side Q&A results are cached in transients with generated names. With an external
	// object cache they aren't in the options table, and expire on their own instead.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_rekai_qna_ssr_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_rekai_qna_ssr_' ) . '%'
		)
	);
}

if ( is_multisite() ) {
	$rekai_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $rekai_site_ids as $rekai_site_id ) {
		switch_to_blog( $rekai_site_id );
		rekai_uninstall_site();
		restore_current_blog();
	}
} else {
	rekai_uninstall_site();
}
