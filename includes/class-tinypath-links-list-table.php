<?php
/**
 * Link list table.
 *
 * @package Tinypath
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists short links with search, category filter and bulk delete.
 */
class Tinypath_Links_List_Table extends WP_List_Table {

	/**
	 * Category names per link ID.
	 *
	 * @var array
	 */
	private $categories = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'tinypath_link',
				'plural'   => 'tinypath_links',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'slug'       => __( 'Short Link', 'tinypath' ),
			'copy'       => __( 'Copy Link', 'tinypath' ),
			'target_url' => __( 'Target URL', 'tinypath' ),
			'category'   => __( 'Categories', 'tinypath' ),
			'clicks'     => __( 'Clicks', 'tinypath' ),
			'created_at' => __( 'Date', 'tinypath' ),
		);
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'slug'       => array( 'slug', false ),
			'target_url' => array( 'target_url', false ),
			'clicks'     => array( 'clicks', true ),
			'created_at' => array( 'created_at', true ),
		);
	}

	/**
	 * Primary column.
	 *
	 * @return string
	 */
	protected function get_default_primary_column_name() {
		return 'slug';
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete', 'tinypath' ) );
	}

	/**
	 * Load items.
	 *
	 * @return void
	 */
	public function prepare_items() {
		global $wpdb;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$category = isset( $_GET['category'] ) ? absint( $_GET['category'] ) : 0;
		$orderby  = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$order    = isset( $_GET['order'] ) && 'asc' === sanitize_key( wp_unslash( $_GET['order'] ) ) ? 'ASC' : 'DESC';
		// phpcs:enable

		if ( ! in_array( $orderby, array( 'slug', 'target_url', 'clicks', 'created_at' ), true ) ) {
			$orderby = 'created_at';
		}

		$where  = array( '1=1' );
		$params = array();
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( ltrim( $search, '/' ) ) . '%';
			$where[] = '(slug LIKE %s OR target_url LIKE %s OR title LIKE %s OR anchor_text LIKE %s)';
			$params  = array_fill( 0, 4, $like );
		}
		if ( $category ) {
			$where[]  = "id IN (SELECT tr.object_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = %s AND tt.term_id = %d)";
			$params[] = Tinypath_Links::TAXONOMY;
			$params[] = $category;
		}

		$per_page = $this->get_items_per_page( Tinypath_Admin::PER_PAGE, 20 );
		$from     = Tinypath_Links::table() . ' WHERE ' . implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- fixed fragments with placeholders.
		$count = "SELECT COUNT(*) FROM {$from}";
		$total = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count, $params ) : $count );

		// Before the query: redirects to the last page if the requested one does not exist (e.g. after deleting).
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);

		$this->items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$from} ORDER BY {$orderby} {$order}, id {$order} LIMIT %d OFFSET %d",
				array_merge( $params, array( $per_page, ( $this->get_pagenum() - 1 ) * $per_page ) )
			)
		);
		// phpcs:enable

		if ( $this->items ) {
			$terms = wp_get_object_terms( wp_list_pluck( $this->items, 'id' ), Tinypath_Links::TAXONOMY, array( 'fields' => 'all_with_object_id' ) );
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$this->categories[ $term->object_id ][] = $term;
			}
		}
	}

	/**
	 * Category filter above the table.
	 *
	 * @param string $which top|bottom.
	 * @return void
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}

		echo '<div class="alignleft actions">';
		echo '<label class="screen-reader-text" for="tinypath-category">' . esc_html__( 'Filter by category', 'tinypath' ) . '</label>';
		wp_dropdown_categories(
			array(
				'taxonomy'        => Tinypath_Links::TAXONOMY,
				'name'            => 'category',
				'id'              => 'tinypath-category',
				'show_option_all' => __( 'All link categories', 'tinypath' ),
				'hide_empty'      => false,
				'hide_if_empty'   => false,
				'orderby'         => 'name',
				'selected'        => isset( $_GET['category'] ) ? absint( $_GET['category'] ) : 0, // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filter only.
			)
		);
		submit_button( __( 'Filter', 'tinypath' ), '', 'filter_action', false );
		echo '</div>';
	}

	/**
	 * Empty list.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No short links found.', 'tinypath' );
		printf( ' <a href="%s">%s</a>', esc_url( Tinypath_Admin::url( Tinypath_Admin::PAGE_EDIT ) ), esc_html__( 'Add New Link', 'tinypath' ) );
	}

	/**
	 * Checkbox column.
	 *
	 * @param object $item Link row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf(
			'<label class="screen-reader-text" for="tinypath-cb-%1$d">%2$s</label><input type="checkbox" id="tinypath-cb-%1$d" name="links[]" value="%1$d" />',
			(int) $item->id,
			/* translators: %s: slug */
			esc_html( sprintf( __( 'Select /%s', 'tinypath' ), $item->slug ) )
		);
	}

	/**
	 * Slug column.
	 *
	 * @param object $item Link row.
	 * @return string
	 */
	protected function column_slug( $item ) {
		return sprintf(
			'<strong><a class="row-title" href="%1$s">/%2$s</a></strong> <a class="tinypath-visit" href="%3$s" target="_blank" rel="noopener"><span class="dashicons dashicons-external" aria-hidden="true"></span><span class="screen-reader-text">%4$s</span></a>',
			esc_url( $this->edit_url( $item ) ),
			esc_html( $item->slug ),
			esc_url( Tinypath_Links::url( $item ) ),
			esc_html__( 'Open short link in a new tab', 'tinypath' )
		);
	}

	/**
	 * Row actions below the slug.
	 *
	 * @param object $item        Link row.
	 * @param string $column_name Current column.
	 * @param string $primary     Primary column.
	 * @return string
	 */
	protected function handle_row_actions( $item, $column_name, $primary ) {
		if ( $primary !== $column_name ) {
			return '';
		}

		$delete = wp_nonce_url(
			Tinypath_Admin::url(
				Tinypath_Admin::PAGE_LIST,
				array(
					'action' => 'delete',
					'id'     => $item->id,
				)
			),
			'tinypath_delete_' . $item->id
		);

		return $this->row_actions(
			array(
				'type'   => esc_html( $item->redirect_type ),
				'edit'   => '<a href="' . esc_url( $this->edit_url( $item ) ) . '">' . esc_html__( 'Edit', 'tinypath' ) . '</a>',
				'delete' => sprintf(
					'<a href="%1$s" class="submitdelete" data-wpb-confirm="%2$s">%3$s</a>',
					esc_url( $delete ),
					/* translators: %s: slug */
					esc_attr( sprintf( __( 'Delete the short link /%s permanently?', 'tinypath' ), $item->slug ) ),
					esc_html__( 'Delete', 'tinypath' )
				),
			)
		);
	}

	/**
	 * Edit URL of a link.
	 *
	 * @param object $item Link row.
	 * @return string
	 */
	private function edit_url( $item ) {
		return Tinypath_Admin::url( Tinypath_Admin::PAGE_EDIT, array( 'id' => $item->id ) );
	}

	/**
	 * Copy field. The format button cycles through URL, HTML and shortcode.
	 *
	 * @param object $item Link row.
	 * @return string
	 */
	protected function column_copy( $item ) {
		$formats = array(
			'url'       => Tinypath_Links::url( $item ),
			'html'      => Tinypath_Links::html( $item ),
			'shortcode' => '[tinypath id="' . (int) $item->id . '"]',
		);
		$labels  = Tinypath_Options::previews();
		$current = Tinypath_Options::get( 'preview' );
		$input   = 'tinypath-copy-' . (int) $item->id;
		$data    = array();
		foreach ( $formats as $key => $value ) {
			$data[] = array(
				'key'   => $key,
				'label' => $labels[ $key ],
				'value' => $value,
			);
		}

		return sprintf(
			'<div class="tinypath-copy" data-formats="%1$s" data-current="%2$s">
				<label class="tinypath-copy__label" for="%3$s">%4$s</label>
				<div class="tinypath-copy__row">
					<input type="text" id="%3$s" class="wpb-mono" value="%5$s" readonly />
					<button type="button" class="button tinypath-copy__format" title="%6$s"><span class="dashicons dashicons-editor-code" aria-hidden="true"></span><span class="screen-reader-text">%6$s</span></button>
					<button type="button" class="button" data-wpb-copy-target="%3$s" title="%7$s"><span class="dashicons dashicons-clipboard" aria-hidden="true"></span><span class="screen-reader-text">%7$s</span></button>
				</div>
			</div>',
			// Not esc_attr(): it keeps existing entities, which would corrupt the HTML format. esc_textarea() encodes everything.
			esc_textarea( wp_json_encode( $data ) ),
			esc_attr( $current ),
			esc_attr( $input ),
			esc_html( $labels[ $current ] ),
			esc_textarea( $formats[ $current ] ),
			esc_attr__( 'Switch between URL, HTML and shortcode', 'tinypath' ),
			esc_attr__( 'Copy to clipboard', 'tinypath' )
		);
	}

	/**
	 * Target column.
	 *
	 * @param object $item Link row.
	 * @return string
	 */
	protected function column_target_url( $item ) {
		return sprintf(
			'<a class="tinypath-target" href="%1$s" title="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url( $item->target_url ),
			esc_html( preg_replace( '#^https?://(www\.)?#i', '', $item->target_url ) )
		);
	}

	/**
	 * Category column.
	 *
	 * @param object $item Link row.
	 * @return string
	 */
	protected function column_category( $item ) {
		if ( empty( $this->categories[ $item->id ] ) ) {
			return '<span aria-hidden="true">—</span>';
		}
		$links = array();
		foreach ( $this->categories[ $item->id ] as $term ) {
			$links[] = sprintf( '<a href="%s">%s</a>', esc_url( Tinypath_Admin::url( Tinypath_Admin::PAGE_LIST, array( 'category' => $term->term_id ) ) ), esc_html( $term->name ) );
		}
		return implode( ', ', $links );
	}

	/**
	 * Click column.
	 *
	 * @param object $item Link row.
	 * @return string
	 */
	protected function column_clicks( $item ) {
		return esc_html( number_format_i18n( $item->clicks ) );
	}

	/**
	 * Date column in the site's timezone.
	 *
	 * @param object $item Link row.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		return esc_html( get_date_from_gmt( $item->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) );
	}
}
