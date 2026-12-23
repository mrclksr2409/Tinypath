<?php
/**
 * Plugin settings.
 *
 * @package Tinypath
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and sanitizes the settings (one autoloaded option).
 */
class Tinypath_Options {

	const OPTION = 'tinypath_settings';

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'redirect_type'  => '301',
			'new_window'     => 1,
			'nofollow'       => 1,
			'forward_params' => 0,
			'no_referrer'    => 0,
			'preview'        => 'url',
			'ignore_bots'    => 1,
			'update_channel' => 'stable',
			'delete_data'    => 0,
		);
	}

	/**
	 * All settings merged with the defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitize callback for the Settings API.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = array();

		foreach ( self::defaults() as $key => $default ) {
			if ( is_int( $default ) ) {
				$clean[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
			}
		}

		$clean['redirect_type']  = self::choice( $input, 'redirect_type', array_map( 'strval', array_keys( self::redirect_types() ) ) );
		$clean['preview']        = self::choice( $input, 'preview', array_keys( self::previews() ) );
		$clean['update_channel'] = self::choice( $input, 'update_channel', array( 'stable', 'beta' ) );

		return $clean;
	}

	/**
	 * Validate a value against a list, falling back to the default.
	 *
	 * @param array    $input   Raw input.
	 * @param string   $key     Setting key.
	 * @param string[] $allowed Allowed values.
	 * @return string
	 */
	private static function choice( array $input, $key, array $allowed ) {
		$value = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '';
		return in_array( $value, $allowed, true ) ? $value : self::defaults()[ $key ];
	}

	/**
	 * Available redirection methods.
	 *
	 * @return array Map of type => label. Note: PHP turns numeric keys into integers.
	 */
	public static function redirect_types() {
		return array(
			'301'  => __( 'Header: 301 Permanent', 'tinypath' ),
			'302'  => __( 'Header: 302 Found', 'tinypath' ),
			'307'  => __( 'Header: 307 Temporary', 'tinypath' ),
			'meta' => __( 'HTML: Meta Refresh', 'tinypath' ),
		);
	}

	/**
	 * Available formats of the copy field in the link list.
	 *
	 * @return array
	 */
	public static function previews() {
		return array(
			'url'       => __( 'Link URL', 'tinypath' ),
			'html'      => __( 'Link HTML', 'tinypath' ),
			'shortcode' => __( 'Shortcode', 'tinypath' ),
		);
	}
}
