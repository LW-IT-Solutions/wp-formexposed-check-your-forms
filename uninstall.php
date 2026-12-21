<?php
/**
 * formexposed – check your forms - uninstall: the API key, its date, the stored list, the last error and
 * the messages go, on every site of a multisite network.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/** Everything of the extension on the current site. */
function formexposed_mainwp_uninstall_site() {
	delete_option( 'formexposed_mainwp_key' );
	delete_option( 'formexposed_mainwp_key_saved' );
	delete_option( 'formexposed_mainwp_cache' );
	delete_transient( 'formexposed_mainwp_error' );
	// Until 1.3.2 the list was a transient.
	delete_transient( 'formexposed_mainwp_domains' );
	delete_transient( 'formexposed_mainwp_msg' );
	// The notice after saving is kept per user (two minutes) since 1.3.2.
	$formexposed_mainwp_users = get_users(
		array(
			'capability' => 'manage_options',
			'fields'     => 'ID',
		)
	);
	foreach ( $formexposed_mainwp_users as $formexposed_mainwp_user ) {
		delete_transient( 'formexposed_mainwp_msg_' . (int) $formexposed_mainwp_user );
	}
}

if ( is_multisite() ) {
	$formexposed_mainwp_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $formexposed_mainwp_sites as $formexposed_mainwp_site ) {
		switch_to_blog( (int) $formexposed_mainwp_site );
		formexposed_mainwp_uninstall_site();
		restore_current_blog();
	}
} else {
	formexposed_mainwp_uninstall_site();
}
