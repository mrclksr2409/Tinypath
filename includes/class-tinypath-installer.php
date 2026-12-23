<?php
/**
 * Database setup.
 *
 * @package Tinypath
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and upgrades the links table.
 */
class Tinypath_Installer {

	/**
	 * Run the installer when the stored schema version is outdated.
	 *
	 * Also covers updates and multisite sites, where the activation hook does not run.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( TINYPATH_DB_VERSION !== get_option( 'tinypath_db_version' ) ) {
			self::install();
		}
	}

	/**
	 * Create or upgrade the table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = Tinypath_Links::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			slug varchar(191) NOT NULL,
			target_url text NOT NULL,
			redirect_type varchar(10) NOT NULL DEFAULT '301',
			title varchar(255) NOT NULL DEFAULT '',
			anchor_text varchar(255) NOT NULL DEFAULT '',
			new_window tinyint(1) NOT NULL DEFAULT 0,
			nofollow tinyint(1) NOT NULL DEFAULT 0,
			forward_params tinyint(1) NOT NULL DEFAULT 0,
			no_referrer tinyint(1) NOT NULL DEFAULT 0,
			clicks bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY created_at (created_at)
			) {$charset};"
		);

		// Only remember the version if the table really exists, otherwise retry on the next request.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			update_option( 'tinypath_db_version', TINYPATH_DB_VERSION );
		}
	}
}
