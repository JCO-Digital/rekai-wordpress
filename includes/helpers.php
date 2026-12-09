<?php
/**
 * Helper functions for the plugin.
 *
 * @package Rekai
 */

namespace Rekai;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register script wrapper.
 *
 * @param string $name Script name.
 * @param string $file Filename.
 * @param array  $dependencies Dependencies.
 * @param string $version Optional version number.
 */
function script_register( string $name, string $file, array $dependencies = array(), string $version = '' ): void {
	$info = get_file_info( $file, $version );

	if ( false !== $info ) {
		wp_register_script(
			$name,
			$info['uri'],
			$dependencies,
			$info['version'],
			true
		);
	}
}

/**
 * Register style wrapper.
 *
 * @param string $name Style name.
 * @param string $file Filename.
 * @param array  $dependencies Dependencies.
 * @param string $version Optional version number.
 */
function style_register( string $name, string $file, array $dependencies = array(), string $version = '' ): void {
	$info = get_file_info( $file, $version );

	if ( false !== $info ) {
		wp_register_style(
			$name,
			$info['uri'],
			$dependencies,
			$info['version']
		);
	}
}

/**
 * Get file info for script/style registration.
 *
 * @param string $file Filename.
 * @param string $version Optional version number.
 *
 * @return bool|string[]
 */
function get_file_info( string $file, string $version = '' ): array|bool {
	if ( ! empty( $version ) ) {
		$version .= '-';
	}
	$location = array(
		'path' => join_path( untrailingslashit( REKAI_PLUGIN_PATH ), $file ),
		'uri'  => join_path( untrailingslashit( REKAI_PLUGIN_URI ), $file ),
	);
	if ( file_exists( $location['path'] ) ) {
		$version .= filemtime( $location['path'] );

		return array(
			'uri'     => $location['uri'],
			'path'    => $location['path'],
			'version' => $version,
		);
	}
	return false;
}

/**
 * A function that joins together all parts of a path.
 *
 * @param string $path Base path.
 * @param string ...$parts Path parts to be joined.
 *
 * @return string
 */
function join_path( string $path, string ...$parts ): string {
	foreach ( $parts as $part ) {
		$path .= '/' . trim( $part, '/ ' );
	}

	return $path;
}

/**
 * Can be used to render a template file.
 *
 * @param string $template The template file name. E.g. "my-template".
 * @param array  $data An array of data to be passed to the template. Will be available as $rek_my_variable.
 *
 * @return void
 */
function render_template( string $template, array $data = array() ): void {
	// Validate that $template contains only aplhanumeric characters or dash.
	if ( ! preg_match( '/^[a-z0-9-\/]+$/', $template ) ) {
		echo 'Error: Invalid template name';
		return;
	}

	$final_path = sprintf( '%s/views/%s.php', untrailingslashit( REKAI_PLUGIN_PATH ), $template );
	if ( ! file_exists( $final_path ) ) {
		echo 'Error: Template not found';
		return;
	}
	extract( $data, EXTR_PREFIX_ALL, 'rek' ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
	require $final_path;
}

/**
 * Renders help text, optionally with a link.
 *
 * @param string|array $help Help text or an array containing the text, link text, and URL.
 *
 * @return void
 */
function render_help( string|array $help ): void {

	if ( is_string( $help ) ) {
		echo esc_html( $help );
	} elseif ( count( $help ) >= 3 ) {
		printf(
			'%1$s <a href="%3$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_html( $help[0] ),
			esc_html( $help[1] ),
			esc_url( $help[2] )
		);
	}
}

/**
 * Derives a Rek.ai service URL from the configured embed code, so that all Rek.ai
 * services are requested from the same base domain (e.g. for CSP reasons).
 *
 * @param string $service The service subdomain, e.g. 'static' or 'predict'.
 * @param string $default_url Fallback base URL if no embed code is set or it doesn't match the expected format.
 *
 * @return string The base URL for the given service.
 */
function get_rekai_service_url( string $service, string $default_url ): string {
	$embed_code = get_option( 'rekai_embed_code', '' );
	if ( ! empty( $embed_code ) && preg_match( '/^https:\/\/static\.([^\/]+)/', $embed_code, $matches ) ) {
		return 'https://' . $service . '.' . $matches[1];
	}
	return $default_url;
}

/**
 * Moves a saved embed code from the retired rekai.fi / rekai.se domains to rekai.eu.
 *
 * Rek.ai is moving all its services to rekai.eu and shutting down the old domains. The
 * script code itself stays the same, only the domain changes, so the saved URL can be
 * rewritten in place. All other Rek.ai services (autocomplete, predict API) derive their
 * domain from the embed code via get_rekai_service_url(), so they follow automatically.
 *
 * Runs on every request but is cheap: the option is autoloaded, and it only writes once.
 *
 * @return void
 */
function migrate_embed_code_domain(): void {
	$embed_code = get_option( 'rekai_embed_code', '' );
	if ( ! is_string( $embed_code ) || '' === $embed_code ) {
		return;
	}

	$migrated = preg_replace( '#^https://static\.rekai\.(?:fi|se)/#', 'https://static.rekai.eu/', $embed_code );
	if ( null !== $migrated && $migrated !== $embed_code ) {
		update_option( 'rekai_embed_code', $migrated );
	}
}
