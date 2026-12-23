<?php
/**
 * Uninstall Tinypath. Links are only removed if this was enabled in the settings.
 *
 * @package Tinypath
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$tinypath_settings = get_option( 'tinypath_settings', array() );
if ( empty( $tinypath_settings['delete_data'] ) ) {
	return;
}

global $wpdb;

register_taxonomy( 'tinypath_category', 'tinypath_link', array( 'public' => false ) );
$tinypath_terms = get_terms(
	array(
		'taxonomy'   => 'tinypath_category',
		'hide_empty' => false,
		'fields'     => 'ids',
	)
);
foreach ( is_array( $tinypath_terms ) ? $tinypath_terms : array() as $tinypath_term ) {
	wp_delete_term( $tinypath_term, 'tinypath_category' );
}

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tinypath_links" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_option( 'tinypath_settings' );
delete_option( 'tinypath_db_version' );
delete_metadata( 'user', 0, 'tinypath_links_per_page', '', true );
