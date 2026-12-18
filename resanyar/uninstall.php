<?php
/**
 * Uninstall routine: removes options, tables, post meta and scheduled events.
 *
 * @package Resanyar
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// Options.
delete_option( 'resanyar_settings' );
delete_option( 'resanyar_logs' );
delete_option( 'resanyar_db_version' );

// Statistics table.
$resanyar_table = $wpdb->prefix . 'resanyar_stats';
$wpdb->query( "DROP TABLE IF EXISTS {$resanyar_table}" );

// Post meta for every platform.
$resanyar_platforms = array( 'eitaa', 'bale', 'telegram', 'rubika', 'soroush' );
$resanyar_suffixes  = array( 'send', 'sent', 'queued', 'error' );

foreach ( $resanyar_platforms as $resanyar_platform ) {
	foreach ( $resanyar_suffixes as $resanyar_suffix ) {
		delete_post_meta_by_key( '_resanyar_' . $resanyar_suffix . '_' . $resanyar_platform );
	}
}

// Locks stored as transients.
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_resanyar_lock_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_resanyar_lock_' ) . '%'
	)
);

// Scheduled events (cleared on the next load of the plugin-free site as well).
$resanyar_crons = _get_cron_array();
if ( is_array( $resanyar_crons ) ) {
	$resanyar_changed = false;
	foreach ( $resanyar_crons as $resanyar_time => $resanyar_hooks ) {
		if ( is_array( $resanyar_hooks ) && isset( $resanyar_hooks['resanyar_send_event'] ) ) {
			unset( $resanyar_crons[ $resanyar_time ]['resanyar_send_event'] );
			$resanyar_changed = true;
		}
	}
	if ( $resanyar_changed ) {
		_set_cron_array( $resanyar_crons );
	}
}
