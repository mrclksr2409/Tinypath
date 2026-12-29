<?php
/**
 * Link repository.
 *
 * @package Tinypath
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores, validates and renders short links.
 */
class Tinypath_Links {

	const TAXONOMY = 'tinypath_category';
	const ORDERBY  = array( 'slug', 'target_url', 'clicks', 'created_at' );

	/**
	 * Name of the links table.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'tinypath_links';
	}

	/**
	 * Get a link by ID.
	 *
	 * @param int $id Link ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- fixed table name.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id ) );
	}

	/**
	 * Get a link by slug. The column collation makes the lookup case-insensitive.
	 *
	 * @param string $slug Slug without surrounding slashes.
	 * @return object|null
	 */
	public static function get_by_slug( $slug ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- fixed table name.
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE slug = %s', $slug ) );
	}

	/**
	 * Number of links that match the filters.
	 *
	 * @param string $search   Search text, empty for all links.
	 * @param int    $category Category ID, 0 for all links.
	 * @return int
	 */
	public static function count( $search = '', $category = 0 ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared by filter_sql().
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::filter_sql( $search, $category ) );
	}

	/**
	 * Links that match the filters.
	 *
	 * @param string $search   Search text, empty for all links.
	 * @param int    $category Category ID, 0 for all links.
	 * @param string $orderby  One of ORDERBY.
	 * @param string $order    asc or desc.
	 * @param int    $limit    Maximum number of links.
	 * @param int    $offset   Number of links to skip.
	 * @return object[]
	 */
	public static function find( $search, $category, $orderby, $order, $limit, $offset ) {
		global $wpdb;

		$orderby = in_array( $orderby, self::ORDERBY, true ) ? $orderby : 'created_at';
		$order   = 'asc' === strtolower( $order ) ? 'ASC' : 'DESC';
		$sql     = 'SELECT * FROM ' . self::filter_sql( $search, $category ) . " ORDER BY {$orderby} {$order}, id {$order}";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- prepared by filter_sql(), order from a fixed list.
		return $wpdb->get_results( $sql . $wpdb->prepare( ' LIMIT %d OFFSET %d', $limit, $offset ) );
	}

	/**
	 * Prepared table name and WHERE clause for the filters.
	 *
	 * @param string $search   Search text, empty for all links.
	 * @param int    $category Category ID, 0 for all links.
	 * @return string
	 */
	private static function filter_sql( $search, $category ) {
		global $wpdb;

		$sql = self::table() . ' WHERE 1=1';
		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( ltrim( $search, '/' ) ) . '%';
			$sql .= $wpdb->prepare( ' AND (slug LIKE %s OR target_url LIKE %s OR title LIKE %s OR anchor_text LIKE %s)', $like, $like, $like, $like );
		}
		if ( $category ) {
			$sql .= $wpdb->prepare( " AND id IN (SELECT tr.object_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s AND tt.term_id = %d)", self::TAXONOMY, $category );
		}
		return $sql;
	}

	/**
	 * Published content that is hidden by a short link with the same path.
	 *
	 * @param object $link Link row.
	 * @return string Post title or an empty string.
	 */
	public static function shadowed_content( $link ) {
		$post_id = url_to_postid( self::url( $link ) );
		return $post_id ? get_the_title( $post_id ) : '';
	}

	/**
	 * Values of a new link, based on the settings.
	 *
	 * @return array
	 */
	public static function default_values() {
		$settings = Tinypath_Options::all();
		return array(
			'slug'           => '',
			'target_url'     => '',
			'redirect_type'  => $settings['redirect_type'],
			'title'          => '',
			'anchor_text'    => '',
			'new_window'     => $settings['new_window'],
			'nofollow'       => $settings['nofollow'],
			'forward_params' => $settings['forward_params'],
			'no_referrer'    => $settings['no_referrer'],
		);
	}

	/**
	 * Category IDs for a list of names. Missing categories are created.
	 *
	 * @param string $names Names separated by commas.
	 * @return int[]
	 */
	public static function category_ids( $names ) {
		$ids = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', sanitize_text_field( $names ) ) ) ) as $name ) {
			$term = term_exists( $name, self::TAXONOMY );
			$term = $term ? $term : wp_insert_term( $name, self::TAXONOMY );
			if ( ! is_wp_error( $term ) ) {
				$ids[] = (int) $term['term_id'];
			}
		}
		return $ids;
	}

	/**
	 * Validate and save a link.
	 *
	 * @param array $data Unslashed input: slug, target_url, redirect_type, title, anchor_text and the boolean options.
	 * @param int   $id   Link ID, 0 creates a new link.
	 * @return int|WP_Error Link ID or all validation errors.
	 */
	public static function save( array $data, $id = 0 ) {
		global $wpdb;

		$errors = new WP_Error();
		$raw    = trim( $data['slug'] );
		$slug   = '' === $raw ? self::generate_slug() : self::sanitize_slug( $raw );
		$target = self::sanitize_target( $data['target_url'] );

		if ( '' === $slug ) {
			$errors->add( 'slug', __( 'The short link contains no valid characters. Allowed are letters, numbers and - _ . /', 'tinypath' ) );
		} elseif ( strlen( $slug ) > 191 ) {
			$errors->add( 'slug', __( 'The short link is too long (maximum 191 characters).', 'tinypath' ) );
		} elseif ( self::is_reserved( $slug ) ) {
			$errors->add( 'slug', __( 'This short link is reserved by WordPress or already exists as a file or directory on the server.', 'tinypath' ) );
		} else {
			$existing = self::get_by_slug( $slug );
			if ( $existing && (int) $existing->id !== (int) $id ) {
				$errors->add( 'slug', __( 'This short link already exists.', 'tinypath' ) );
			}
		}

		if ( '' === $target ) {
			$errors->add( 'target_url', __( 'Please enter a valid target URL (http or https).', 'tinypath' ) );
		} elseif ( '' !== $slug && 0 === strcasecmp( (string) self::path_from_url( $target ), $slug ) ) {
			$errors->add( 'target_url', __( 'The short link must not redirect to itself.', 'tinypath' ) );
		}

		if ( $errors->has_errors() ) {
			return $errors;
		}

		$types = array_map( 'strval', array_keys( Tinypath_Options::redirect_types() ) );
		$row   = array(
			'slug'           => $slug,
			'target_url'     => $target,
			'redirect_type'  => in_array( (string) $data['redirect_type'], $types, true ) ? (string) $data['redirect_type'] : '301',
			'title'          => mb_substr( sanitize_text_field( $data['title'] ), 0, 255 ),
			'anchor_text'    => mb_substr( sanitize_text_field( $data['anchor_text'] ), 0, 255 ),
			'new_window'     => empty( $data['new_window'] ) ? 0 : 1,
			'nofollow'       => empty( $data['nofollow'] ) ? 0 : 1,
			'forward_params' => empty( $data['forward_params'] ) ? 0 : 1,
			'no_referrer'    => empty( $data['no_referrer'] ) ? 0 : 1,
			'updated_at'     => current_time( 'mysql', true ),
		);

		if ( $id ) {
			$saved = $wpdb->update( self::table(), $row, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$row['created_at'] = $row['updated_at'];

			$saved = $wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$id    = (int) $wpdb->insert_id;
		}

		if ( false === $saved ) {
			return new WP_Error( 'db', __( 'The link could not be saved in the database.', 'tinypath' ) );
		}

		/**
		 * Fires after a link was created or updated.
		 *
		 * @param int   $id  Link ID.
		 * @param array $row Saved values.
		 */
		do_action( 'tinypath_link_saved', (int) $id, $row );

		return (int) $id;
	}

	/**
	 * Delete a link including its category assignments.
	 *
	 * @param int $id Link ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;

		$deleted = (bool) $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $deleted ) {
			wp_delete_object_term_relationships( $id, self::TAXONOMY );
		}
		return $deleted;
	}

	/**
	 * Increase the click counter atomically.
	 *
	 * @param int $id Link ID.
	 * @return void
	 */
	public static function count_click( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- fixed table name.
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET clicks = clicks + 1 WHERE id = %d', $id ) );
	}

	/**
	 * Public short URL of a link.
	 *
	 * @param object $link Link row.
	 * @return string
	 */
	public static function url( $link ) {
		return home_url( '/' . $link->slug );
	}

	/**
	 * Anchor tag for a link.
	 *
	 * @param object $link Link row.
	 * @param string $text Link text (may contain post HTML). Default: anchor text, then the short URL.
	 * @return string Escaped HTML.
	 */
	public static function html( $link, $text = '' ) {
		if ( '' === $text ) {
			$text = esc_html( '' !== $link->anchor_text ? $link->anchor_text : self::url( $link ) );
		}

		$rel = array_filter(
			array(
				$link->nofollow ? 'nofollow' : '',
				$link->new_window ? 'noopener' : '',
				$link->no_referrer ? 'noreferrer' : '',
			)
		);

		return sprintf(
			'<a href="%1$s"%2$s%3$s%4$s>%5$s</a>',
			esc_url( self::url( $link ) ),
			'' !== $link->title ? ' title="' . esc_attr( $link->title ) . '"' : '',
			$link->new_window ? ' target="_blank"' : '',
			$rel ? ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"' : '',
			wp_kses_post( $text )
		);
	}

	/**
	 * Path of a URL relative to the site's home URL.
	 *
	 * @param string $url Absolute URL on this site.
	 * @return string|null Decoded path without surrounding slashes, null if the URL is not on this site.
	 */
	public static function path_from_url( $url ) {
		$home = wp_parse_url( home_url() );
		$url  = wp_parse_url( $url );

		if ( empty( $url['host'] ) || empty( $home['host'] ) || 0 !== strcasecmp( $url['host'], $home['host'] ) ) {
			return null;
		}
		if ( ( isset( $url['port'] ) ? $url['port'] : 0 ) !== ( isset( $home['port'] ) ? $home['port'] : 0 ) ) {
			return null;
		}
		return self::strip_home_path( isset( $url['path'] ) ? $url['path'] : '' );
	}

	/**
	 * Remove the directory WordPress is installed in from a URL path.
	 *
	 * @param string $path URL path.
	 * @return string|null Decoded path without surrounding slashes, null if it is outside of the site.
	 */
	public static function strip_home_path( $path ) {
		$path = trim( rawurldecode( $path ), '/' );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );

		if ( '' === $home || $path === $home ) {
			return '' === $home ? $path : '';
		}
		return 0 === strpos( $path, $home . '/' ) ? trim( substr( $path, strlen( $home ) + 1 ), '/' ) : null;
	}

	/**
	 * Normalize a slug. Slashes are allowed, so "download/file" works.
	 *
	 * @param string $slug Raw slug or a full short URL of this site.
	 * @return string
	 */
	public static function sanitize_slug( $slug ) {
		if ( preg_match( '#^https?://#i', $slug ) ) {
			$slug = (string) self::path_from_url( $slug );
		}

		$slug     = preg_replace( '/\s+/', '-', trim( remove_accents( $slug ) ) );
		$slug     = preg_replace( '#[^A-Za-z0-9/_.\-]#', '', $slug );
		$segments = array_filter(
			explode( '/', $slug ),
			static function ( $segment ) {
				return '' !== trim( $segment, '.' );
			}
		);

		return implode( '/', $segments );
	}

	/**
	 * Normalize a target URL.
	 *
	 * @param string $url Absolute URL, "example.com/page" or "/path" on this site.
	 * @return string Empty if invalid.
	 */
	private static function sanitize_target( $url ) {
		$url = trim( $url );
		if ( '' === $url ) {
			return '';
		}

		if ( '/' === $url[0] && 0 !== strpos( $url, '//' ) ) {
			$url = home_url( $url );
		} elseif ( ! preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $url ) ) {
			$url = 'https://' . ltrim( $url, '/' );
		}

		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		return wp_parse_url( $url, PHP_URL_HOST ) ? $url : '';
	}

	/**
	 * Whether a slug would break WordPress or can never reach it.
	 *
	 * @param string $slug Sanitized slug.
	 * @return bool
	 */
	private static function is_reserved( $slug ) {
		$lower = strtolower( $slug );
		$first = strtok( $lower, '/' );

		$reserved = in_array( $first, array( 'wp-admin', 'wp-content', 'wp-includes', rest_get_url_prefix() ), true )
			|| in_array( $lower, array( 'robots.txt', 'favicon.ico', 'feed' ), true )
			|| '.php' === substr( $lower, -4 )
			|| file_exists( ABSPATH . $slug );

		/**
		 * Filters whether a slug is reserved.
		 *
		 * @param bool   $reserved Whether the slug cannot be used.
		 * @param string $slug     Slug.
		 */
		return (bool) apply_filters( 'tinypath_is_reserved_slug', $reserved, $slug );
	}

	/**
	 * Random, unused slug without easily confused characters.
	 *
	 * @return string
	 */
	private static function generate_slug() {
		$chars = 'abcdefghjkmnpqrstuvwxyz23456789';
		do {
			$slug = '';
			for ( $i = 0; $i < 6; $i++ ) {
				$slug .= $chars[ wp_rand( 0, strlen( $chars ) - 1 ) ];
			}
		} while ( self::get_by_slug( $slug ) || self::is_reserved( $slug ) );

		return $slug;
	}
}
