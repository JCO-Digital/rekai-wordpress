<?php
/**
 * Links to the Rek.ai documentation.
 *
 * @package Rekai
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
} ?>
<p>
	<?php printf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>.', esc_url( __( 'https://docs.rek.ai/integration-modules/wordpress', 'rek-ai' ) ), esc_html__( 'Documentation for the plugin', 'rek-ai' ) ); ?>
</p>
