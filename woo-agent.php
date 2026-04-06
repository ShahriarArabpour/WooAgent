<?php
/**
 * Plugin Name: WooAgent AI
 * Plugin URI:  https://example.com/
 * Description: Prepare structured WooCommerce product draft sessions from images and merchant context.
 * Version:     0.1.0
 * Author:      WPtools
 * Author URI:  https://example.com/
 * Text Domain: woo-agent
 * Requires at least: 6.9
 * Requires PHP: 7.4
 *
 * @package WooProductDraftCopilot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'wooagent_VERSION', '0.1.0' );
define( 'wooagent_FILE', __FILE__ );
define( 'wooagent_PATH', plugin_dir_path( __FILE__ ) );
define( 'wooagent_URL', plugin_dir_url( __FILE__ ) );

require_once wooagent_PATH . 'includes/class-plugin.php';

register_activation_hook(
	__FILE__,
	array( '\Shahriar\WooAgent\Plugin', 'activate' )
);

\Shahriar\WooAgent\Plugin::instance();
