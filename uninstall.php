<?php
/**
 * Uninstall WooAgent AI.
 *
 * @package WooProductDraftCopilot
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wooagent_settings' );
