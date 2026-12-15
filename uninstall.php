<?php
/**
 * Removes plugin settings when the plugin is deleted.
 *
 * @package AutoFreeGift
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'afg_settings' );
