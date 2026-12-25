<?php
/**
 * CSV import.
 *
 * @package Tinypath
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads links from a CSV file and provides the matching sample file.
 */
class Tinypath_Importer {

	/**
	 * Columns that contain a yes/no value.
	 */
	const FLAGS = array( 'new_window', 'nofollow', 'forward_params', 'no_referrer' );

	/**
	 * Description of all supported columns, in the order of the sample file.
	 *
	 * @return array Map of column => array( 'content' => allowed values, 'empty' => meaning of an empty cell ).
	 */
	public static function columns() {
		$default = __( 'Default from the settings', 'tinypath' );
		$flag    = __( '1 or 0 (also yes/no, true/false)', 'tinypath' );

		return array(
			'slug'           => array(
				'content' => __( 'Short link without the domain, e.g. download/brochure', 'tinypath' ),
				'empty'   => __( 'Random short link', 'tinypath' ),
			),
			'target_url'     => array(
				'content' => __( 'Target URL, or a path on this site such as /contact', 'tinypath' ),
				'empty'   => __( 'Not allowed (required)', 'tinypath' ),
			),
			'redirect_type'  => array(
				'content' => implode( ', ', array_keys( Tinypath_Options::redirect_types() ) ),
				'empty'   => $default,
			),
			'title'          => array(
				'content' => __( 'Title attribute of the link.', 'tinypath' ),
				'empty'   => __( 'No title', 'tinypath' ),
			),
			'anchor_text'    => array(
				'content' => __( 'Link text when the shortcode is used without its own text.', 'tinypath' ),
				'empty'   => __( 'Short URL is shown', 'tinypath' ),
			),
			'new_window'     => array(
				'content' => $flag,
				'empty'   => $default,
			),
			'nofollow'       => array(
				'content' => $flag,
				'empty'   => $default,
			),
			'forward_params' => array(
				'content' => $flag,
				'empty'   => $default,
			),
			'no_referrer'    => array(
				'content' => $flag,
				'empty'   => $default,
			),
			'categories'     => array(
				'content' => __( 'Category names, separated by commas. Missing categories are created.', 'tinypath' ),
				'empty'   => __( 'No category', 'tinypath' ),
			),
		);
	}

	/**
	 * Example links of the sample file.
	 *
	 * @return array[] Rows with the values in column order.
	 */
	public static function sample_rows() {
		return array(
			array( 'download/brochure', 'https://example.com/files/brochure.pdf', '301', 'Brochure 2027', 'Download our brochure', '1', '0', '0', '0', 'Downloads, Marketing' ),
			array( 'summer-sale', 'https://example.com/shop?campaign=summer', '302', 'Summer sale', 'To the sale', '0', '1', '1', '0', 'Marketing' ),
			array( '', 'https://example.com/only-the-target-is-required', '', '', '', '', '', '', '', '' ),
		);
	}

	/**
	 * Sample file. Uses the delimiter spreadsheet programs expect in the current language.
	 *
	 * @return string CSV with a byte order mark, so Excel detects UTF-8.
	 */
	public static function sample_csv() {
		global $wp_locale;
		$delimiter = ',' === $wp_locale->number_format['decimal_point'] ? ';' : ',';

		// phpcs:disable WordPress.WP.AlternativeFunctions -- in-memory stream.
		$stream = fopen( 'php://temp', 'w+' );
		foreach ( array_merge( array( array_keys( self::columns() ) ), self::sample_rows() ) as $row ) {
			fputcsv( $stream, $row, $delimiter, '"', '' );
		}
		$csv = stream_get_contents( $stream, -1, 0 );
		fclose( $stream );
		// phpcs:enable

		return "\xEF\xBB\xBF" . $csv;
	}

	/**
	 * Import links. Valid rows are saved even if other rows contain errors.
	 *
	 * @param string $csv    File contents.
	 * @param bool   $update Update links whose slug already exists instead of skipping them.
	 * @return array|WP_Error Counters 'created', 'updated' and 'skipped', 'ignored' (unknown columns) and
	 *                        'errors' (row number => message), or an error if the file cannot be read.
	 */
	public static function import( $csv, $update = false ) {
		$rows = self::parse( $csv );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$header = array_map( 'strtolower', array_map( 'trim', reset( $rows ) ) );
		unset( $rows[ key( $rows ) ] );

		$named = array_filter( $header, 'strlen' );
		if ( ! in_array( 'target_url', $header, true ) ) {
			return new WP_Error( 'header', __( 'The column "target_url" is missing. The first row must contain the column names as in the sample file.', 'tinypath' ) );
		}
		if ( count( array_unique( $named ) ) !== count( $named ) ) {
			return new WP_Error( 'header', __( 'The first row contains a column name more than once.', 'tinypath' ) );
		}
		if ( ! $rows ) {
			return new WP_Error( 'empty', __( 'The file contains no links.', 'tinypath' ) );
		}

		$result = array(
			'created' => 0,
			'updated' => 0,
			'skipped' => 0,
			'ignored' => array_values( array_diff( $named, array_keys( self::columns() ) ) ),
			'errors'  => array(),
		);
		$seen   = array();

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
		wp_defer_term_counting( true );
		foreach ( $rows as $number => $cells ) {
			$status = self::import_row( $header, $cells, $update, $seen );
			if ( is_wp_error( $status ) ) {
				$result['errors'][ $number ] = implode( ' ', $status->get_error_messages() );
			} else {
				++$result[ $status ];
			}
		}
		wp_defer_term_counting( false );

		return $result;
	}

	/**
	 * Import a single row.
	 *
	 * @param string[] $header Column names.
	 * @param string[] $cells  Cells.
	 * @param bool     $update Update existing links.
	 * @param array    $seen   Slugs of the previous rows as keys, passed by reference.
	 * @return string|WP_Error 'created', 'updated' or 'skipped'.
	 */
	private static function import_row( array $header, array $cells, $update, array &$seen ) {
		// Extra cells are usually caused by a delimiter in an unquoted value, which would import truncated data.
		if ( array_filter( array_slice( $cells, count( $header ) ), 'strlen' ) ) {
			return new WP_Error( 'cells', __( 'The row has more cells than the header. Values that contain the delimiter must be enclosed in quotation marks.', 'tinypath' ) );
		}
		$cells = array_pad( array_slice( $cells, 0, count( $header ) ), count( $header ), '' );
		$cells = array_filter( array_combine( $header, array_map( 'trim', $cells ) ), 'strlen' );

		$slug = isset( $cells['slug'] ) ? Tinypath_Links::sanitize_slug( $cells['slug'] ) : '';
		$link = null;
		if ( '' !== $slug ) {
			$key = strtolower( $slug );
			if ( isset( $seen[ $key ] ) ) {
				return new WP_Error( 'duplicate', __( 'This short link appears more than once in the file.', 'tinypath' ) );
			}
			$seen[ $key ] = true;

			$link = Tinypath_Links::get_by_slug( $slug );
			if ( $link && ! $update ) {
				return 'skipped';
			}
		}

		$errors = new WP_Error();
		if ( isset( $cells['redirect_type'] ) ) {
			$cells['redirect_type'] = strtolower( $cells['redirect_type'] );
			$types                  = array_map( 'strval', array_keys( Tinypath_Options::redirect_types() ) );
			if ( ! in_array( $cells['redirect_type'], $types, true ) ) {
				/* translators: 1: column name, 2: invalid value */
				$errors->add( 'redirect_type', sprintf( __( 'Invalid value in column "%1$s": "%2$s".', 'tinypath' ), 'redirect_type', $cells['redirect_type'] ) );
			}
		}
		foreach ( self::FLAGS as $flag ) {
			if ( ! isset( $cells[ $flag ] ) ) {
				continue;
			}
			$value = self::parse_flag( $cells[ $flag ] );
			if ( null === $value ) {
				/* translators: 1: column name, 2: invalid value */
				$errors->add( $flag, sprintf( __( 'Invalid value in column "%1$s": "%2$s".', 'tinypath' ), $flag, $cells[ $flag ] ) );
			}
			$cells[ $flag ] = $value;
		}
		if ( $errors->has_errors() ) {
			return $errors;
		}

		// Empty cells keep the value of an existing link and get the defaults for a new one.
		$data = array_merge( $link ? (array) $link : Tinypath_Links::default_values(), $cells );
		if ( $link ) {
			$data['slug'] = $link->slug;
		}

		$id = Tinypath_Links::save( $data, $link ? (int) $link->id : 0 );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		if ( isset( $cells['categories'] ) ) {
			wp_set_object_terms( $id, Tinypath_Links::category_ids( $cells['categories'] ), Tinypath_Links::TAXONOMY );
		}

		return $link ? 'updated' : 'created';
	}

	/**
	 * Interpret a yes/no cell. Includes the German values, as Excel translates TRUE and FALSE when saving.
	 *
	 * @param string $value Cell.
	 * @return int|null 1, 0 or null if the value is unknown.
	 */
	private static function parse_flag( $value ) {
		$value = strtolower( $value );
		if ( in_array( $value, array( '1', 'yes', 'true', 'ja', 'wahr' ), true ) ) {
			return 1;
		}
		return in_array( $value, array( '0', 'no', 'false', 'nein', 'falsch' ), true ) ? 0 : null;
	}

	/**
	 * Split the file into rows. Detects encoding and delimiter.
	 *
	 * @param string $csv File contents.
	 * @return array[]|WP_Error Non-empty rows, keyed by the row number a spreadsheet program shows.
	 */
	private static function parse( $csv ) {
		if ( 0 === strpos( $csv, "PK\x03\x04" ) ) {
			return new WP_Error( 'format', __( 'This is an Excel or ZIP file. Please save the table as CSV first.', 'tinypath' ) );
		}
		if ( 0 === strpos( $csv, "\xEF\xBB\xBF" ) ) {
			$csv = substr( $csv, 3 );
		}
		// Excel on Windows saves plain "CSV" files in the ANSI code page.
		if ( ! mb_check_encoding( $csv, 'UTF-8' ) ) {
			$csv = mb_convert_encoding( $csv, 'UTF-8', 'Windows-1252' );
		}
		$csv = str_replace( array( "\r\n", "\r" ), "\n", $csv );

		// The header contains only column names, so the most frequent candidate is the delimiter.
		$first     = strtok( $csv, "\n" );
		$delimiter = ',';
		foreach ( array( ';', "\t" ) as $candidate ) {
			if ( substr_count( (string) $first, $candidate ) > substr_count( (string) $first, $delimiter ) ) {
				$delimiter = $candidate;
			}
		}

		// phpcs:disable WordPress.WP.AlternativeFunctions -- in-memory stream.
		$stream = fopen( 'php://temp', 'w+' );
		fwrite( $stream, $csv );
		rewind( $stream );
		$rows   = array();
		$number = 0;
		$cells  = fgetcsv( $stream, 0, $delimiter, '"', '' );
		while ( false !== $cells ) {
			++$number;
			$cells = array_map( 'strval', $cells );
			if ( '' !== trim( implode( '', $cells ) ) ) {
				$rows[ $number ] = $cells;
			}
			$cells = fgetcsv( $stream, 0, $delimiter, '"', '' );
		}
		fclose( $stream );
		// phpcs:enable

		return $rows ? $rows : new WP_Error( 'empty', __( 'The file contains no links.', 'tinypath' ) );
	}
}
