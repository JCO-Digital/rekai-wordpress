<?php
/**
 * Handles the Rek.ai scripts.
 *
 * @package Rekai
 */

namespace Rekai\Scripts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Rekai\Singleton;
use function Rekai\get_rekai_service_url;
use function Rekai\is_embed_code_url;

/**
 * Rek.ai base class for script loading.
 *
 * @since 0.1.0
 */
abstract class RekaiBase extends Singleton {

	/**
	 * The default static URL for Rek.ai resources.
	 *
	 * @var string
	 */
	const DEFAULT_URL = 'https://static.rekai.eu';

	/**
	 * Initializes the script loading.
	 */
	protected function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Handles equeue of the Rek.ai scripts.
	 *
	 * @return void
	 */
	abstract public function enqueue();

	/**
	 * Returns a boolean whether the scripts/assets should be loaded.
	 *
	 * Test mode without a project ID and secret key doesn't stop loading: Rek.ai also works
	 * in test mode when the site is in Allowed domains in the Rek.ai dashboard, which the
	 * plugin can't check. See is_incomplete_test_mode() for the admin warning.
	 *
	 * @return bool Whether the scripts/assets should be loaded.
	 */
	public function should_load(): bool {
		if (
			get_option( 'rekai_is_enabled' ) !== '1'
			|| ! is_embed_code_url( get_option( 'rekai_embed_code' ) )
		) {
			return false;
		}

		/**
		 * Filters whether the rek.ai scripts load on the current page. Returning false for
		 * RekaiMain also stops server-rendered Q&A, and the autocomplete, which needs the main
		 * script. Can only turn loading off: it isn't called when the plugin is disabled or
		 * the embed code is invalid.
		 *
		 * @param bool      $should_load Whether the scripts load. Always true here.
		 * @param RekaiBase $script      The script class, RekaiMain or RekaiAutocomplete.
		 *
		 * @since 1.13.0
		 */
		return (bool) apply_filters( 'rekai_should_load', true, $this );
	}

	/**
	 * Checks whether the plugin is in test mode for the current request.
	 *
	 * Every environment except production (local, development, staging) is always in test
	 * mode, so its visits never count in the live site's statistics. On production, test
	 * mode follows the "Test Mode" setting. Test
	 * mode applies to every visitor: no visits are recorded. Whether the project ID and
	 * secret key are added to pages is decided separately, see should_send_credentials().
	 *
	 * It can be overridden with the `rekai_override_test_mode` filter.
	 *
	 * @return bool
	 */
	public function get_test_mode(): bool {
		$environment_type = wp_get_environment_type();
		$setting          = get_option( 'rekai_test_mode' ) === '1';

		$is_test = 'production' !== $environment_type || $setting;

		/**
		 * Filters whether to override the test mode.
		 *
		 * @param bool $is_test Whether to override the test mode.
		 * @param string $environment_type The environment type.
		 * @param bool $is_test_default Whether the test mode is set to true in the settings.
		 *
		 * @since 0.1.0
		 */
		return (bool) apply_filters( 'rekai_override_test_mode', $is_test, $environment_type, $setting );
	}

	/**
	 * Checks whether the project ID and secret key should be added to the page.
	 *
	 * Only in test mode, only when both are set, and, while "Send project ID and secret key
	 * only to logged-in users" is on (the default), only for logged-in users. Other visitors
	 * don't need them when the site is in Allowed domains in the Rek.ai dashboard.
	 *
	 * @return bool
	 */
	public function should_send_credentials(): bool {
		if ( ! $this->get_test_mode() || ! self::has_credentials() ) {
			return false;
		}
		return ! self::is_credentials_logged_in_only() || is_user_logged_in();
	}

	/**
	 * Checks whether the credentials are only sent to logged-in users. On unless turned off.
	 *
	 * @return bool
	 */
	public static function is_credentials_logged_in_only(): bool {
		return get_option( 'rekai_credentials_logged_in_only', '1' ) === '1';
	}

	/**
	 * Checks whether the plugin is in test mode but the project ID or secret key is missing.
	 *
	 * Rek.ai only accepts requests from domains in Allowed domains in its dashboard, unless
	 * the project ID and secret key are sent with them. A staging or development site works
	 * either way; localhost can't be added to Allowed domains, so it needs both. The plugin
	 * can't tell whether the site is in Allowed domains, so this is only used to warn.
	 *
	 * @see https://docs.rek.ai/advanced/testinadevelopmentenvironment
	 *
	 * @return bool
	 */
	public function is_incomplete_test_mode(): bool {
		if ( ! $this->get_test_mode() ) {
			return false;
		}
		return ! self::has_credentials();
	}

	/**
	 * Checks whether both the project ID and secret key are set.
	 *
	 * @return bool
	 */
	public static function has_credentials(): bool {
		return ! empty( get_option( 'rekai_project_id', '' ) ) && ! empty( get_option( 'rekai_secret_key', '' ) );
	}

	/**
	 * Gets the base URL from the embed code as to not use different base URLs for CSP reasons.
	 *
	 * This method takes a URL path, appends it to the static URL base, and returns
	 * the complete URL. If an embed code exists and contains a valid static URL pattern,
	 * that URL will be used as the base instead of the default one.
	 *
	 * @param string $url The URL path to append to the static URL base.
	 * @return string The complete static URL.
	 */
	protected function get_static_url( string $url ): string {
		return get_rekai_service_url( 'static', self::DEFAULT_URL ) . $url;
	}
}
