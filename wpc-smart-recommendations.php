<?php
/*
Plugin Name: WPC Smart Recommendations for WooCommerce
Plugin URI: https://wpclever.net/
Description: Smart product recommendations driven by real customer behavior — multi-algorithm engine with behavioral tracking & analytics.
Author: WPClever
Author URI: https://wpclever.net
Text Domain: wpc-smart-recommendations
Domain Path: /languages/
Requires Plugins: woocommerce
Version: 1.1.2
Requires at least: 5.9
WC requires at least: 3.0
WC tested up to: 11.3
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
*/

defined('ABSPATH') || exit;

!defined('WPCRC_VERSION') && define('WPCRC_VERSION', '1.1.2');
!defined('WPCRC_FILE') && define('WPCRC_FILE', __FILE__);
!defined('WPCRC_URI') && define('WPCRC_URI', plugin_dir_url(__FILE__));
!defined('WPCRC_DIR') && define('WPCRC_DIR', plugin_dir_path(__FILE__));
!defined('WPCRC_DB_PREFIX') && define('WPCRC_DB_PREFIX', 'wpc_rc_');

// WPC Core
require_once __DIR__ . '/includes/wpc-core/wpc-core.php';
wpc_core_register( [
	'file'    => __FILE__,
	'version' => WPCRC_VERSION,
	'prefix'  => 'wpcrc',
] );

if (!function_exists('wpcrc_init')) {
	add_action('plugins_loaded', 'wpcrc_init', 11);

	function wpcrc_init()
	{
		if (!function_exists('WC') || !version_compare(WC()->version, '3.0', '>=')) {
			return null;
		}

		require_once 'includes/class-helper.php';
		require_once 'includes/class-algorithms.php';
		require_once 'includes/class-behavior-tracker.php';
		require_once 'includes/class-session-manager.php';
		require_once 'includes/class-interest-scorer.php';
		require_once 'includes/class-scheduler.php';
		require_once 'includes/class-recently-viewed.php';
		require_once 'includes/class-compatible.php';
		require_once 'includes/class-rules.php';
		require_once 'includes/class-cache.php';
		require_once 'includes/class-wpcrc.php';
		require_once 'includes/class-statistics.php';
		require_once 'includes/class-widget.php';
		require_once 'includes/class-backend.php';

		// Instantiate all classes to register hooks
		Wpcrc_Helper::instance();
		Wpcrc_Algorithms::instance();
		Wpcrc_Behavior_Tracker::instance();
		Wpcrc_Session_Manager::instance();
		Wpcrc_Interest_Scorer::instance();
		Wpcrc_Scheduler::instance();
		Wpcrc_Recently_Viewed::instance();
		Wpcrc_Compatible::instance();
		Wpcrc_Cache::instance();
		Wpcrc::instance();
		Wpcrc_Statistics::instance();
		Wpcrc_Backend::instance();

		// Auto-create/update tables when version changes
		wpcrc_maybe_update_db();
	}
}

if (!function_exists('wpcrc_maybe_update_db')) {
	function wpcrc_maybe_update_db()
	{
		$installed_version = get_option('wpcrc_db_version', '');

		if ($installed_version !== WPCRC_VERSION) {
			Wpcrc_Helper::create_tables();

			// Ensure cron jobs are scheduled
			if (!wp_next_scheduled('wpcrc_compute_recommendations')) {
				wp_schedule_event(time(), 'twicedaily', 'wpcrc_compute_recommendations');
			}

			if (!wp_next_scheduled('wpcrc_cleanup_expired')) {
				wp_schedule_event(time(), 'daily', 'wpcrc_cleanup_expired');
			}

			if (!wp_next_scheduled('wpcrc_aggregate_scores')) {
				wp_schedule_event(time(), 'hourly', 'wpcrc_aggregate_scores');
			}

			update_option('wpcrc_db_version', WPCRC_VERSION);
		}
	}
}

// Create DB tables on activation
register_activation_hook(__FILE__, 'wpcrc_activate');

if (!function_exists('wpcrc_activate')) {
	function wpcrc_activate()
	{
		require_once 'includes/class-helper.php';
		Wpcrc_Helper::create_tables();

		// Schedule cron jobs
		if (!wp_next_scheduled('wpcrc_compute_recommendations')) {
			wp_schedule_event(time(), 'twicedaily', 'wpcrc_compute_recommendations');
		}

		if (!wp_next_scheduled('wpcrc_cleanup_expired')) {
			wp_schedule_event(time(), 'daily', 'wpcrc_cleanup_expired');
		}

		if (!wp_next_scheduled('wpcrc_aggregate_scores')) {
			wp_schedule_event(time(), 'hourly', 'wpcrc_aggregate_scores');
		}
	}
}

// Cleanup on deactivation
register_deactivation_hook(__FILE__, 'wpcrc_deactivate');

if (!function_exists('wpcrc_deactivate')) {
	function wpcrc_deactivate()
	{
		wp_clear_scheduled_hook('wpcrc_compute_recommendations');
		wp_clear_scheduled_hook('wpcrc_cleanup_expired');
		wp_clear_scheduled_hook('wpcrc_aggregate_scores');
	}
}
