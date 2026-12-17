<?php
/**
 * Hooks for the plugin.
 *
 * @package Rekai
 */

namespace Rekai;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Rekai\Options\OptionsPage;
use Rekai\Scripts\RekaiAutocomplete;
use Rekai\Scripts\RekaiMain;

// Initializes all classes.
add_action(
	'plugins_loaded',
	static function () {
		migrate_embed_code_domain();
		stop_autoloading_secret_key();
		OptionsPage::get_instance();
		RekaiMain::get_instance();
		RekaiAutocomplete::get_instance();
	}
);

add_action(
	'init',
	'Rekai\register_plugin_assets'
);


add_action(
	'admin_notices',
	'Rekai\handle_notices'
);

// Add filter to add settings link to plugin page.
add_filter(
	'plugin_action_links_' . plugin_basename( REKAI_PLUGIN_PATH . '/rek-ai.php' ),
	array(
		OptionsPage::get_instance(),
		'settings_link',
	)
);
