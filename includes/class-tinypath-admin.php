<?php
/**
 * Admin screens.
 *
 * @package Tinypath
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Menu, link list, edit form and settings.
 */
class Tinypath_Admin {

	const PAGE_LIST     = 'tinypath';
	const PAGE_EDIT     = 'tinypath-edit';
	const PAGE_IMPORT   = 'tinypath-import';
	const PAGE_SETTINGS = 'tinypath-settings';
	const CAPABILITY    = 'manage_options';
	const PER_PAGE      = 'tinypath_links_per_page';

	/**
	 * List table, created on load so Screen Options know the columns.
	 *
	 * @var Tinypath_Links_List_Table|null
	 */
	private $table = null;

	/**
	 * Validation errors of the last submit.
	 *
	 * @var WP_Error|null
	 */
	private $errors = null;

	/**
	 * Submitted values, shown again after a validation error.
	 *
	 * @var array|null
	 */
	private $submitted = null;

	/**
	 * Register hooks.
	 */
	public function __construct() {
		$taxonomy = Tinypath_Links::TAXONOMY;

		wpb_admin_ui_register(
			array(
				'pages'   => array( self::PAGE_LIST, self::PAGE_EDIT, self::PAGE_IMPORT, self::PAGE_SETTINGS ),
				'screens' => array( 'edit-' . $taxonomy ),
			)
		);

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'update_option_' . Tinypath_Options::OPTION, array( $this, 'settings_updated' ), 10, 2 );
		add_filter( 'set_screen_option_' . self::PER_PAGE, array( $this, 'save_per_page' ), 10, 3 );
		add_filter( 'plugin_action_links_' . plugin_basename( TINYPATH_FILE ), array( $this, 'action_links' ) );
		add_filter( 'parent_file', array( $this, 'highlight_menu' ) );
		add_filter( "manage_edit-{$taxonomy}_columns", array( $this, 'category_columns' ) );
		add_filter( "manage_edit-{$taxonomy}_sortable_columns", array( $this, 'category_sortable_columns' ) );
		add_filter( "manage_{$taxonomy}_custom_column", array( $this, 'category_column' ), 10, 3 );
	}

	/**
	 * URL of an admin page.
	 *
	 * @param string $page Page slug.
	 * @param array  $args Extra query arguments.
	 * @return string
	 */
	public static function url( $page, array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Register the menu.
	 *
	 * @return void
	 */
	public function register_menu() {
		$list = add_menu_page( 'Tinypath', 'Tinypath', self::CAPABILITY, self::PAGE_LIST, array( $this, 'render_list' ), 'dashicons-admin-links', 58 );
		add_submenu_page( self::PAGE_LIST, __( 'Short Links', 'tinypath' ), __( 'All Links', 'tinypath' ), self::CAPABILITY, self::PAGE_LIST, array( $this, 'render_list' ) );
		$edit   = add_submenu_page( self::PAGE_LIST, __( 'Short Link', 'tinypath' ), __( 'Add New', 'tinypath' ), self::CAPABILITY, self::PAGE_EDIT, array( $this, 'render_edit' ) );
		$import = add_submenu_page( self::PAGE_LIST, __( 'Import Links', 'tinypath' ), __( 'Import', 'tinypath' ), self::CAPABILITY, self::PAGE_IMPORT, array( $this, 'render_import' ) );
		add_submenu_page( self::PAGE_LIST, __( 'Link Categories', 'tinypath' ), __( 'Categories', 'tinypath' ), self::CAPABILITY, 'edit-tags.php?taxonomy=' . Tinypath_Links::TAXONOMY );
		add_submenu_page( self::PAGE_LIST, __( 'Tinypath Settings', 'tinypath' ), __( 'Settings', 'tinypath' ), self::CAPABILITY, self::PAGE_SETTINGS, array( $this, 'render_settings' ) );

		add_action( 'load-' . $list, array( $this, 'load_list' ) );
		add_action( 'load-' . $edit, array( $this, 'load_edit' ) );
		add_action( 'load-' . $import, array( $this, 'load_import' ) );
	}

	/**
	 * Highlight the right menu item on the category screens and when editing an existing link.
	 *
	 * @param string $parent_file Parent menu file.
	 * @return string
	 */
	public function highlight_menu( $parent_file ) {
		global $submenu_file, $plugin_page;

		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- core has no other way to change the current submenu item.
		$screen = get_current_screen();
		if ( $screen && Tinypath_Links::TAXONOMY === $screen->taxonomy ) {
			$submenu_file = 'edit-tags.php?taxonomy=' . Tinypath_Links::TAXONOMY;
			return self::PAGE_LIST;
		}
		if ( self::PAGE_EDIT === $plugin_page && $this->current_link_id() ) {
			$submenu_file = self::PAGE_LIST;
		}
		// phpcs:enable

		return $parent_file;
	}

	/**
	 * Settings link in the plugin list.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( self::PAGE_SETTINGS ) ) . '">' . esc_html__( 'Settings', 'tinypath' ) . '</a>' );
		return $links;
	}

	/**
	 * Enqueue plugin assets on the own pages.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( ! in_array( $page, array( self::PAGE_LIST, self::PAGE_EDIT, self::PAGE_IMPORT ), true ) ) {
			return;
		}

		wp_enqueue_style( 'tinypath-admin', TINYPATH_URL . 'assets/css/admin.css', array(), TINYPATH_VERSION );
		wp_enqueue_script( 'tinypath-admin', TINYPATH_URL . 'assets/js/admin.js', array(), TINYPATH_VERSION, true );
		wp_localize_script(
			'tinypath-admin',
			'tinypathAdmin',
			array( 'confirmBulk' => __( 'Delete the selected short links permanently?', 'tinypath' ) )
		);
	}

	// Link list.

	/**
	 * Save the "links per page" screen option.
	 *
	 * @param mixed  $status Unused default.
	 * @param string $option Option name.
	 * @param mixed  $value  Submitted value.
	 * @return int
	 */
	public function save_per_page( $status, $option, $value ) {
		return min( 200, max( 1, (int) $value ) );
	}

	/**
	 * Prepare the list and handle delete actions before output starts.
	 *
	 * @return void
	 */
	public function load_list() {
		require_once TINYPATH_DIR . 'includes/class-tinypath-links-list-table.php';

		add_screen_option(
			'per_page',
			array(
				'label'   => __( 'Links per page', 'tinypath' ),
				'default' => 20,
				'option'  => self::PER_PAGE,
			)
		);
		$this->table = new Tinypath_Links_List_Table();

		if ( 'delete' === $this->table->current_action() && current_user_can( self::CAPABILITY ) ) {
			if ( isset( $_GET['links'] ) ) {
				check_admin_referer( 'bulk-tinypath_links' );
				$ids = array_map( 'absint', (array) wp_unslash( $_GET['links'] ) );
			} else {
				$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
				check_admin_referer( $id ? 'tinypath_delete_' . $id : 'bulk-tinypath_links' );
				$ids = array_filter( array( $id ) );
			}

			$deleted = count( array_filter( array_map( array( 'Tinypath_Links', 'delete' ), $ids ) ) );
			wp_safe_redirect( add_query_arg( 'deleted', $deleted, $this->clean_list_url() ) );
			exit;
		}

		// Filter and search submits: drop the form fields WordPress adds to the URL.
		if ( ! empty( $_GET['_wp_http_referer'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- redirect only.
			wp_safe_redirect( $this->clean_list_url() );
			exit;
		}

		$this->table->prepare_items();
	}

	/**
	 * Current list URL with filters, without actions.
	 *
	 * @return string
	 */
	private function clean_list_url() {
		$args = array();
		foreach ( array( 's', 'category', 'orderby', 'order', 'paged' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filters.
			$value = isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
			if ( '' !== $value && '0' !== $value ) {
				$args[ $key ] = rawurlencode( $value );
			}
		}
		return self::url( self::PAGE_LIST, $args );
	}

	/**
	 * Render the link list.
	 *
	 * @return void
	 */
	public function render_list() {
		?>
		<div class="wrap">
			<?php
			WPB_Admin_UI::header(
				array(
					'title'    => __( 'Short Links', 'tinypath' ),
					/* translators: %s: site URL */
					'subtitle' => sprintf( __( 'Short links on %s', 'tinypath' ), preg_replace( '#^https?://#', '', home_url() ) ),
					'icon'     => 'dashicons-admin-links',
					'version'  => TINYPATH_VERSION,
					'actions'  => array(
						array(
							'label' => __( 'Import', 'tinypath' ),
							'url'   => self::url( self::PAGE_IMPORT ),
						),
						array(
							'label'   => __( 'Add New Link', 'tinypath' ),
							'url'     => self::url( self::PAGE_EDIT ),
							'primary' => true,
						),
					),
				)
			);
			$this->permalink_notice();

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			$deleted = isset( $_GET['deleted'] ) ? absint( $_GET['deleted'] ) : 0;
			if ( $deleted ) {
				/* translators: %s: number of links */
				$this->notice( sprintf( _n( '%s link deleted.', '%s links deleted.', $deleted, 'tinypath' ), number_format_i18n( $deleted ) ), 'success' );
			}
			?>
			<form method="get" id="tinypath-list">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_LIST ); ?>" />
				<?php
				$this->table->search_box( __( 'Search links', 'tinypath' ), 'tinypath-search' );
				$this->table->display();
				?>
			</form>
		</div>
		<?php
	}

	// Edit form.

	/**
	 * Handle the submitted form before output starts.
	 *
	 * @return void
	 */
	public function load_edit() {
		$id = $this->current_link_id();
		if ( $id && ! Tinypath_Links::get( $id ) ) {
			wp_die( esc_html__( 'This short link does not exist (anymore).', 'tinypath' ), '', array( 'back_link' => true ) );
		}

		if ( ! isset( $_POST['tinypath'] ) ) {
			return;
		}

		check_admin_referer( 'tinypath_save_' . $id );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to edit short links.', 'tinypath' ), '', array( 'response' => 403 ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitized in Tinypath_Links::save().
		$input = (array) wp_unslash( $_POST['tinypath'] );
		$input = array_filter( $input, 'is_scalar' );
		$data  = array();
		foreach ( array_keys( Tinypath_Links::default_values() ) as $key ) {
			$data[ $key ] = isset( $input[ $key ] ) ? (string) $input[ $key ] : '';
		}
		$categories = isset( $_POST['tinypath_categories'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['tinypath_categories'] ) ) ) : array();
		$new_names  = isset( $_POST['tinypath_new_category'] ) ? sanitize_text_field( wp_unslash( $_POST['tinypath_new_category'] ) ) : '';

		$saved = Tinypath_Links::save( $data, $id );
		if ( is_wp_error( $saved ) ) {
			$this->errors    = $saved;
			$this->submitted = array(
				'link'         => $data,
				'categories'   => $categories,
				'new_category' => $new_names,
			);
			return;
		}

		wp_set_object_terms( $saved, array_merge( $categories, Tinypath_Links::category_ids( $new_names ) ), Tinypath_Links::TAXONOMY );

		wp_safe_redirect(
			self::url(
				self::PAGE_EDIT,
				array(
					'id'      => $saved,
					'message' => $id ? 'updated' : 'created',
				)
			)
		);
		exit;
	}

	/**
	 * ID of the link being edited, 0 for a new one.
	 *
	 * @return int
	 */
	private function current_link_id() {
		return isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
	}

	/**
	 * Render the edit form.
	 *
	 * @return void
	 */
	public function render_edit() {
		$id   = $this->current_link_id();
		$link = $id ? Tinypath_Links::get( $id ) : null;

		$values       = $link ? (array) $link : Tinypath_Links::default_values();
		$selected     = $link ? wp_get_object_terms( $id, Tinypath_Links::TAXONOMY, array( 'fields' => 'ids' ) ) : array();
		$new_category = '';
		if ( null !== $this->submitted ) {
			$values       = array_merge( $values, $this->submitted['link'] );
			$selected     = $this->submitted['categories'];
			$new_category = $this->submitted['new_category'];
		}

		$categories = get_terms(
			array(
				'taxonomy'   => Tinypath_Links::TAXONOMY,
				'hide_empty' => false,
			)
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$message = isset( $_GET['message'] ) && null === $this->errors ? sanitize_key( wp_unslash( $_GET['message'] ) ) : '';

		require TINYPATH_DIR . 'includes/views/edit.php';
	}

	/**
	 * Published content that is hidden by a short link with the same path.
	 *
	 * @param object $link Link row.
	 * @return string Post title or an empty string.
	 */
	private function shadowed_content( $link ) {
		$post_id = url_to_postid( Tinypath_Links::url( $link ) );
		return $post_id ? get_the_title( $post_id ) : '';
	}

	// Import.

	/**
	 * Send the sample file or handle the upload before output starts.
	 *
	 * @return void
	 */
	public function load_import() {
		require_once TINYPATH_DIR . 'includes/class-tinypath-importer.php';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- download without side effects.
		if ( isset( $_GET['sample'] ) ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="tinypath-sample.csv"' );
			echo Tinypath_Importer::sample_csv(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file, not HTML.
			exit;
		}

		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			return;
		}

		// PHP drops the whole request, including the nonce, if it exceeds post_max_size.
		if ( empty( $_POST ) ) {
			$result = new WP_Error( 'upload', __( 'The file is too large.', 'tinypath' ) );
		} else {
			check_admin_referer( 'tinypath_import' );
			if ( ! current_user_can( self::CAPABILITY ) ) {
				wp_die( esc_html__( 'You are not allowed to edit short links.', 'tinypath' ), '', array( 'response' => 403 ) );
			}
			$csv    = $this->uploaded_csv();
			$result = is_wp_error( $csv ) ? $csv : Tinypath_Importer::import( $csv, ! empty( $_POST['tinypath_update'] ) );
		}

		// Redirect, so reloading the result page does not import the file again.
		set_transient( $this->import_transient(), $result, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( self::PAGE_IMPORT, array( 'imported' => 1 ) ) );
		exit;
	}

	/**
	 * Contents of the uploaded file. Nonce and capability are checked by load_import().
	 *
	 * @return string|WP_Error
	 */
	private function uploaded_csv() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- see above, paths are set by PHP.
		$error = isset( $_FILES['tinypath_file']['error'] ) ? $_FILES['tinypath_file']['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_NO_FILE === $error ) {
			return new WP_Error( 'upload', __( 'Please choose a CSV file.', 'tinypath' ) );
		}
		if ( UPLOAD_ERR_INI_SIZE === $error || UPLOAD_ERR_FORM_SIZE === $error ) {
			return new WP_Error( 'upload', __( 'The file is too large.', 'tinypath' ) );
		}

		$file = UPLOAD_ERR_OK === $error ? $_FILES['tinypath_file']['tmp_name'] : '';
		$csv  = is_uploaded_file( $file ) ? file_get_contents( $file ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions -- local temporary file.
		// phpcs:enable

		return false === $csv ? new WP_Error( 'upload', __( 'The file could not be uploaded.', 'tinypath' ) ) : $csv;
	}

	/**
	 * Name of the transient that holds the import result of the current user.
	 *
	 * @return string
	 */
	private function import_transient() {
		return 'tinypath_import_' . get_current_user_id();
	}

	/**
	 * Render the import page.
	 *
	 * @return void
	 */
	public function render_import() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$result = isset( $_GET['imported'] ) ? get_transient( $this->import_transient() ) : false;
		require TINYPATH_DIR . 'includes/views/import.php';
	}

	// Settings.

	/**
	 * Register the option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			Tinypath_Options::OPTION,
			Tinypath_Options::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Tinypath_Options', 'sanitize' ),
				'default'           => Tinypath_Options::defaults(),
			)
		);
	}

	/**
	 * Drop cached update data when the update channel was switched, so the next check uses the new source.
	 *
	 * @param mixed $old_value Previous settings.
	 * @param mixed $value     New settings.
	 * @return void
	 */
	public function settings_updated( $old_value, $value ) {
		$old = is_array( $old_value ) && isset( $old_value['update_channel'] ) ? $old_value['update_channel'] : 'stable';
		if ( $old === $value['update_channel'] ) {
			return;
		}

		global $tinypath_update_checker;
		if ( $tinypath_update_checker ) {
			$tinypath_update_checker->resetUpdateState();
		}
		delete_site_transient( 'update_plugins' );
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_settings() {
		$settings = Tinypath_Options::all();
		require TINYPATH_DIR . 'includes/views/settings.php';
	}

	// Categories.

	/**
	 * Replace the "Posts" column of the category screen.
	 *
	 * @param string[] $columns Columns.
	 * @return string[]
	 */
	public function category_columns( $columns ) {
		unset( $columns['posts'] );
		$columns['tinypath_links'] = __( 'Links', 'tinypath' );
		return $columns;
	}

	/**
	 * Keep the link count sortable.
	 *
	 * @param array $columns Sortable columns.
	 * @return array
	 */
	public function category_sortable_columns( $columns ) {
		$columns['tinypath_links'] = 'count';
		return $columns;
	}

	/**
	 * Link count of a category, linked to the filtered list.
	 *
	 * @param string $content Column content.
	 * @param string $column  Column name.
	 * @param int    $term_id Term ID.
	 * @return string
	 */
	public function category_column( $content, $column, $term_id ) {
		if ( 'tinypath_links' !== $column ) {
			return $content;
		}
		$term = get_term( $term_id, Tinypath_Links::TAXONOMY );
		return sprintf(
			'<a href="%s">%s</a>',
			esc_url( self::url( self::PAGE_LIST, array( 'category' => $term_id ) ) ),
			esc_html( number_format_i18n( $term->count ) )
		);
	}

	// Notices.

	/**
	 * Print an admin notice.
	 *
	 * @param string $message Plain text.
	 * @param string $type    success|warning|error|info.
	 * @return void
	 */
	private function notice( $message, $type ) {
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $type ), esc_html( $message ) );
	}

	/**
	 * Short links need URL rewriting on the server.
	 *
	 * @return void
	 */
	private function permalink_notice() {
		if ( '' === get_option( 'permalink_structure' ) ) {
			$this->notice( __( 'Short links need pretty permalinks. Please choose a structure other than "Plain" under Settings → Permalinks.', 'tinypath' ), 'warning' );
		}
	}
}
