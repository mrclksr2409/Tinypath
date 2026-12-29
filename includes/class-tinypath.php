<?php
/**
 * Plugin bootstrap.
 *
 * @package Tinypath
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires all components together.
 */
final class Tinypath {

	/**
	 * Instance.
	 *
	 * @var Tinypath|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return Tinypath
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( 'Tinypath_Installer', 'maybe_install' ) );
		add_action( 'init', array( 'Tinypath_Redirector', 'maybe_redirect' ), 5 );
		add_action( 'init', array( $this, 'init' ) );
		add_action( 'wp_abilities_api_categories_init', array( 'Tinypath_Abilities', 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( 'Tinypath_Abilities', 'register' ) );

		if ( is_admin() ) {
			require_once TINYPATH_DIR . 'includes/class-tinypath-admin.php';
			new Tinypath_Admin();
		}
	}

	/**
	 * Load translations, register the category taxonomy and the shortcode.
	 *
	 * @return void
	 */
	public function init() {
		load_plugin_textdomain( 'tinypath', false, dirname( plugin_basename( TINYPATH_FILE ) ) . '/languages' );
		self::register_taxonomy();
		add_shortcode( 'tinypath', array( $this, 'shortcode' ) );
	}

	/**
	 * Link categories use the core term tables; the "objects" are rows of the links table.
	 *
	 * @return void
	 */
	public static function register_taxonomy() {
		register_taxonomy(
			Tinypath_Links::TAXONOMY,
			'tinypath_link',
			array(
				'labels'       => array(
					'name'          => __( 'Link Categories', 'tinypath' ),
					'singular_name' => __( 'Link Category', 'tinypath' ),
					'search_items'  => __( 'Search Categories', 'tinypath' ),
					'popular_items' => null,
					'all_items'     => __( 'All Categories', 'tinypath' ),
					'edit_item'     => __( 'Edit Category', 'tinypath' ),
					'update_item'   => __( 'Update Category', 'tinypath' ),
					'add_new_item'  => __( 'Add New Category', 'tinypath' ),
					'new_item_name' => __( 'New Category Name', 'tinypath' ),
					'not_found'     => __( 'No categories found.', 'tinypath' ),
					'back_to_items' => __( '&larr; Go to Categories', 'tinypath' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => false,
				'rewrite'      => false,
				'capabilities' => array(
					'manage_terms' => 'manage_options',
					'edit_terms'   => 'manage_options',
					'delete_terms' => 'manage_options',
					'assign_terms' => 'manage_options',
				),
			)
		);
	}

	/**
	 * Shortcode [tinypath id="1"]Text[/tinypath] or [tinypath slug="download/file"].
	 *
	 * @param array|string $atts    Attributes.
	 * @param string|null  $content Link text.
	 * @return string
	 */
	public function shortcode( $atts, $content = null ) {
		$atts = shortcode_atts(
			array(
				'id'   => 0,
				'slug' => '',
			),
			$atts,
			'tinypath'
		);
		$link = $atts['id'] ? Tinypath_Links::get( absint( $atts['id'] ) ) : Tinypath_Links::get_by_slug( trim( $atts['slug'], '/' ) );

		// Unknown link: keep the text, drop the link.
		return $link ? Tinypath_Links::html( $link, (string) $content ) : wp_kses_post( (string) $content );
	}
}
