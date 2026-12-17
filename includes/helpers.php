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
 * Returns the domains Rek.ai serves its scripts and APIs from.
 *
 * Only embed codes on these domains are accepted (rekai.fi is retired: see
 * replace_retired_rekai_domain()), since every other Rek.ai service URL
 * (autocomplete, and the predict API that receives the secret key) is derived from the
 * embed code's domain.
 *
 * @return string[] The allowed domains, e.g. 'rekai.eu'.
 */
function get_rekai_allowed_domains(): array {
	/**
	 * Filters the domains Rek.ai embed codes may be loaded from.
	 *
	 * @param string[] $domains The allowed domains, without the "static." subdomain.
	 */
	return array_values(
		array_filter(
			array_map(
				'strtolower',
				(array) apply_filters( 'rekai_allowed_domains', array( 'rekai.eu', 'rekai.se' ) )
			)
		)
	);
}

/**
 * Finds a Rek.ai embed script URL in the given text.
 *
 * The text can be the bare URL or something containing it, such as the full <script> tag
 * copied from the Rek.ai dashboard. Only https URLs of the form
 * "https://static.<allowed domain>/<hex code>.js" are accepted.
 *
 * @param string $text The text to search.
 *
 * @return string|null The embed script URL, or null if the text contains none.
 */
function find_embed_code_url( string $text ): ?string {
	$domains = array_map(
		static fn( string $domain ): string => preg_quote( $domain, '#' ),
		get_rekai_allowed_domains()
	);
	if ( empty( $domains ) ) {
		return null;
	}

	$pattern = '#https://static\.(?:' . implode( '|', $domains ) . ')/[0-9a-f]{4,}\.js#i';
	if ( preg_match( $pattern, $text, $matches ) ) {
		return $matches[0];
	}
	return null;
}

/**
 * Checks whether a value is exactly a valid Rek.ai embed script URL.
 *
 * @param mixed $url The value to check, e.g. the saved embed code option.
 *
 * @return bool True if the value is a valid embed script URL and nothing else.
 */
function is_embed_code_url( $url ): bool {
	return is_string( $url ) && '' !== $url && find_embed_code_url( $url ) === $url;
}

/**
 * Derives a Rek.ai service URL from the configured embed code, so that all Rek.ai
 * services are requested from the same base domain (e.g. for CSP reasons).
 *
 * Only derives from an embed code on an allowed Rek.ai domain (see
 * get_rekai_allowed_domains()), so a bad saved value can't send requests, including the
 * predict API's secret key, to another host.
 *
 * @param string $service The service subdomain, e.g. 'static' or 'predict'.
 * @param string $default_url Fallback base URL if no valid embed code is set.
 *
 * @return string The base URL for the given service.
 */
function get_rekai_service_url( string $service, string $default_url ): string {
	$embed_code = get_option( 'rekai_embed_code', '' );
	if ( is_embed_code_url( $embed_code ) && preg_match( '#^https://static\.([^/]+)/#i', $embed_code, $matches ) ) {
		return 'https://' . $service . '.' . strtolower( $matches[1] );
	}
	return $default_url;
}

/**
 * Rewrites Rek.ai script URLs on the retired rekai.fi domain to rekai.eu.
 *
 * Rek.ai is shutting down rekai.fi and serves the same scripts from rekai.eu: only the
 * domain changes, the script code stays the same. rekai.se keeps working and is left as is.
 *
 * @param string $text A URL, or text containing one such as a <script> tag.
 *
 * @return string The text with any static.rekai.fi URL moved to static.rekai.eu.
 */
function replace_retired_rekai_domain( string $text ): string {
	return (string) preg_replace( '#https://static\.rekai\.fi/#i', 'https://static.rekai.eu/', $text );
}

/**
 * Moves a saved embed code from the retired rekai.fi domain to rekai.eu.
 *
 * All other Rek.ai services (autocomplete, predict API) derive their domain from the embed
 * code via get_rekai_service_url(), so they follow automatically.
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

	$migrated = replace_retired_rekai_domain( $embed_code );
	if ( $migrated !== $embed_code ) {
		update_option( 'rekai_embed_code', $migrated );
	}
}

/**
 * Stops autoloading the secret key.
 *
 * Earlier versions autoloaded it on every request, although only test mode and
 * server-side Q&A rendering use it. Runs on every request but is cheap: the autoloaded
 * options are already in memory, and it only writes once.
 *
 * @return void
 */
function stop_autoloading_secret_key(): void {
	if ( ! function_exists( 'wp_set_option_autoload' ) ) {
		return;
	}
	if ( array_key_exists( 'rekai_secret_key', wp_load_alloptions() ) ) {
		wp_set_option_autoload( 'rekai_secret_key', false );
	}
}
