<?php
/**
 * Handles the Rek.ai autocomplete scripts.
 *
 * @package Rekai
 */

namespace Rekai\Scripts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Rekai\Scripts\RekaiBase;

/**
 * Handles the Rek.ai scripts.
 *
 * @since 0.1.0
 */
class RekaiAutocomplete extends RekaiBase {

	/**
	 * Returns a boolean whether the scripts/assets should be loaded.
	 * Checks against the Plugin settings.
	 *
	 * @return bool
	 */
	final public function should_load(): bool {
		$autocomplete_enabled = get_option( 'rekai_autocomplete_mode', 'disabled' ) !== 'disabled';
		if ( ! $autocomplete_enabled ) {
			return false;
		}

		return parent::should_load();
	}

	/**
	 * Handles the Rek.ai scripts.
	 *
	 * @return void
	 */
	final public function enqueue(): void {
		if ( ! $this->should_load() ) {
			return;
		}

		wp_enqueue_script(
			'rekai-autocomplete',
			$this->get_static_url( '/addon/v3/rekai_autocomplete.min.js' ),
			array( 'rekai-main' ),
			REKAI_PLUGIN_VERSION,
			false
		);
		$this->create_inline( 'rekai-autocomplete' );
	}

	/**
	 * Handles rendering head inline scripts.
	 *
	 * @param string $handle The script handle to add the inline script to.
	 *
	 * @return void
	 */
	final public function create_inline( $handle ): void {
		if ( ! $this->should_load() ) {
			return;
		}
		$is_automatic          = get_option( 'rekai_autocomplete_mode' ) === 'auto';
		$selector              = get_option( 'rekai_autocomplete_automatic_selector' );
		$autocomplete_navigate = get_option( 'rekai_autocomplete_navigate_on_click' ) === '1';
		$autocomplete_options  = $this->get_autocomplete_options();

		$output = '';

		if ( $is_automatic && $selector ) {
			$output .= sprintf(
				'
					const rekAutocomplete = rekai_autocomplete(
						"%s",
						%s
					);',
				esc_js( $selector ),
				wp_json_encode( $autocomplete_options )
			);
			if ( $autocomplete_navigate ) {
				$output .= '
					rekAutocomplete.on("rekai_autocomplete:selected", function (event, suggestion) {
						window.location.href = suggestion.url;
					});
				';
			}
			wp_add_inline_script(
				$handle,
				self::wrap_start( $output ),
				'after'
			);
		}
	}

	/**
	 * Wraps the code that starts the autocomplete so it runs once, when rek.ai is ready.
	 *
	 * Uses __rekai.ready() when it is there. ready() only queues the callback, and the queue
	 * runs once, when rek.ai has loaded: a callback added later never runs. That happens when
	 * the scripts don't run in order, e.g. with Cookiebot auto-blocking, which re-inserts them
	 * as async scripts. So as a fallback, once the page has loaded and rekai_autocomplete()
	 * exists, the code runs anyway if ready() hasn't run it (checked for about 10 seconds).
	 *
	 * @param string $code The JavaScript that starts the autocomplete.
	 *
	 * @return string The wrapped JavaScript.
	 */
	public static function wrap_start( string $code ): string {
		return '(function (start) {'
			. 'var started = false, tries = 0;'
			. 'function run() { if (!started) { started = true; start(); } }'
			. 'if (window.__rekai && typeof window.__rekai.ready === "function") { window.__rekai.ready(run); }'
			. '(function poll() {'
			. 'if (started) { return; }'
			. 'if (document.readyState === "complete" && typeof window.rekai_autocomplete === "function") { run(); return; }'
			. 'if (++tries < 100) { setTimeout(poll, 100); }'
			. '})();'
			. '})(function () {' . $code . '});';
	}

	/**
	 * Handles retrieving the autocomplete options and constructing and array.
	 *
	 * In test mode the project ID and secret key go in "params": the autocomplete addon only
	 * sends what is in "params" with its requests. They come first, so a site's own workaround
	 * that checks for '"params":{"projectid"' sees that they are already there.
	 *
	 * @return array
	 */
	private function get_autocomplete_options(): array {
		$options           = array();
		$is_test           = $this->get_test_mode();
		$options['params'] = array();

		if ( $is_test ) {
			if ( $this->should_send_credentials() ) {
				$options['params']['projectid'] = (string) get_option( 'rekai_project_id', '' );
				$options['params']['srek']      = (string) get_option( 'rekai_secret_key', '' );
			}
			$options['params']['advanced_mockdata'] = get_option( 'rekai_use_mock_data' ) === '1';
		}

		$options['params']['nrofhits'] = (int) get_option( 'rekai_autocomplete_nrofhits', 10 );

		if ( '1' === get_option( 'rekai_autocomplete_usecurrentlang' ) ) {
			$options['params']['allowedlangs'] = get_bloginfo( 'language' );
		}

		/**
		 * Filters the options passed to rekai_autocomplete().
		 *
		 * Request parameters go in $options['params'], e.g. $options['params']['entitytype'] = 'all'.
		 *
		 * @param array  $options  The autocomplete options.
		 * @param string $selector The CSS selector of the search fields.
		 *
		 * @since 1.13.0
		 */
		$filtered = apply_filters(
			'rekai_autocomplete_options',
			$options,
			(string) get_option( 'rekai_autocomplete_automatic_selector', '' )
		);

		return is_array( $filtered ) ? $filtered : $options;
	}
}
