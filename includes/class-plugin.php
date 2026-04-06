<?php
/**
 * Core plugin bootstrap.
 *
 * @package WooProductDraftCopilot
 */

namespace Shahriar\WooAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once wooagent_PATH . 'includes/class-openrouter-client.php';
require_once wooagent_PATH . 'includes/class-admin.php';

class Plugin {
	/**
	 * Settings option key.
	 */
	const OPTION_KEY = 'wooagent_settings';

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	protected static $instance = null;

	/**
	 * Admin runtime.
	 *
	 * @var Admin|null
	 */
	protected $admin = null;

	/**
	 * Get plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Plugin constructor.
	 */
	protected function __construct() {
		add_action( 'plugins_loaded', array( $this, 'boot' ) );
	}

	/**
	 * Set default settings on activation.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( false === get_option( self::OPTION_KEY, false ) ) {
			add_option( self::OPTION_KEY, self::default_settings() );
		}
	}

	/**
	 * Boot the plugin runtime.
	 *
	 * @return void
	 */
	public function boot() {
		if ( is_admin() ) {
			$this->admin = new Admin( $this );
		}
	}

	/**
	 * Check if WooCommerce is active.
	 *
	 * @return bool
	 */
	public function is_woocommerce_active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Get admin capability.
	 *
	 * @return string
	 */
	public function get_admin_capability() {
		if ( $this->is_woocommerce_active() ) {
			return 'manage_woocommerce';
		}

		return 'manage_options';
	}

	/**
	 * Get plugin settings with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public function get_settings() {
		$settings = get_option( self::OPTION_KEY, array() );

		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		return wp_parse_args( $settings, self::default_settings() );
	}

	/**
	 * Get default settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function default_settings() {
		return array(
			'provider'        => 'openrouter',
			'api_key'         => '',
			'model'           => '',
			'request_timeout' => 45,
		);
	}
}
