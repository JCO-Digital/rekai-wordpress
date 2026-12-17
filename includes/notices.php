<?php
/**
 * Handles notices.
 *
 * @package Rekai
 */

namespace Rekai;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Rekai\Scripts\RekaiMain;

/**
 * Handles notices.
 *
 * @return void
 */
function handle_notices(): void {
	// Only people who can change the settings can act on these notices.
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$is_enabled = get_option( 'rekai_is_enabled' ) === '1';
	$is_test    = get_option( 'rekai_test_mode' ) === '1';
	$embed_code = get_option( 'rekai_embed_code' );

	if ( $is_enabled && ! is_embed_code_url( $embed_code ) ) {
		wp_admin_notice(
			sprintf(
				/* translators: 1: Url to the options page. */
				__(
					'Rek.ai is enabled, but no valid embed code is set. Rek.ai will not work until you set one. Configure it <a href="%s">here</a>.',
					'rek-ai'
				),
				admin_url( 'admin.php?page=rekai-settings&tab=general' )
			),
			array(
				'type' => 'error',
			)
		);
	}

	$rekai = RekaiMain::get_instance();
	// Not on production: the live site is in Allowed domains, so it works without them.
	if ( $is_enabled && 'production' !== wp_get_environment_type() && $rekai->is_incomplete_test_mode() ) {
		wp_admin_notice(
			sprintf(
				/* translators: 1: Url to the options page. */
				__(
					'Rek.ai is in test mode, but the Project ID or Secret Key is not set. Rek.ai will only work if this site is in Allowed domains in the Rek.ai dashboard, or if both are set <a href="%s">here</a>. On localhost, both are required, since it can\'t be added to Allowed domains.',
					'rek-ai'
				),
				admin_url( 'admin.php?page=rekai-settings&tab=advanced' )
			),
			array(
				'type' => 'warning',
			)
		);
	}

	if ( 'production' !== wp_get_environment_type() && $is_enabled && ! $is_test ) {
		wp_admin_notice(
			sprintf(
				/* translators: 1: Url to the options page. */
				__(
					'Rek.ai is enabled and the WP environment type is not production, so test mode is on automatically. Rek.ai scripts will load but are set to not send any visitor data. If this is not intended, you can override it by following the documentation <a href="%s">here</a>.',
					'rek-ai'
				),
				admin_url( 'admin.php?page=rekai-settings&tab=docs#overriding-test-mode' )
			),
			array(
				'type' => 'warning',
			)
		);
	}
}
