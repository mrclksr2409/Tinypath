<?php
/**
 * WordPress Abilities API.
 *
 * @package Tinypath
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the abilities that let AI clients manage short links, e.g. through an MCP plugin.
 *
 * The hooks only fire on WordPress 6.9 and higher, older versions ignore this class.
 * Labels are translated for the admin; descriptions are read by the AI and stay in English.
 */
class Tinypath_Abilities {

	const CATEGORY   = 'tinypath';
	const CAPABILITY = 'manage_options';
	const FLAGS      = array( 'new_window', 'nofollow', 'forward_params', 'no_referrer' );

	/**
	 * Register the ability category.
	 *
	 * @return void
	 */
	public static function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => 'Tinypath',
				'description' => __( 'Create and manage short links.', 'tinypath' ),
			)
		);
	}

	/**
	 * Register all abilities.
	 *
	 * @return void
	 */
	public static function register() {
		$id = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => 'Link ID from tinypath/links-query.',
		);

		self::add(
			'links-query',
			__( 'Find short links', 'tinypath' ),
			'Find short links and read their target, options, categories and click count. Without arguments it returns the newest links. Sort by clicks to get the most used links.',
			array(
				'search'      => array(
					'type'        => 'string',
					'description' => 'Text in the short link (without the domain), target URL, title or anchor text.',
				),
				'category_id' => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'description' => 'Only links in this category, see tinypath/categories-query.',
				),
				'orderby'     => array(
					'type'    => 'string',
					'enum'    => Tinypath_Links::ORDERBY,
					'default' => 'created_at',
				),
				'order'       => array(
					'type'    => 'string',
					'enum'    => array( 'asc', 'desc' ),
					'default' => 'desc',
				),
				'page'        => array(
					'type'    => 'integer',
					'minimum' => 1,
					'default' => 1,
				),
				'per_page'    => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => 100,
					'default' => 20,
				),
			),
			array(),
			array(
				'links' => array(
					'type'  => 'array',
					'items' => self::link_schema(),
				),
				'total' => array(
					'type'        => 'integer',
					'description' => 'Number of matching links on all pages.',
				),
			),
			array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		self::add(
			'categories-query',
			__( 'List link categories', 'tinypath' ),
			'List all categories of short links with the number of links in each.',
			array(),
			array(),
			array(
				'categories' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'    => array( 'type' => 'integer' ),
							'name'  => array( 'type' => 'string' ),
							'links' => array( 'type' => 'integer' ),
						),
					),
				),
			),
			array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			)
		);

		// No "destructive" value: MCP plugins may enable abilities marked as not destructive without asking.
		self::add(
			'link-create',
			__( 'Create a short link', 'tinypath' ),
			'Create a short link on this site that redirects to a target URL. It is live immediately. Options that are left out use the defaults from the plugin settings.',
			self::link_input( false ),
			array( 'target_url' ),
			self::saved_output(),
			array(
				'readonly'   => false,
				'idempotent' => false,
			)
		);

		self::add(
			'link-update',
			__( 'Change a short link', 'tinypath' ),
			'Change a short link. Only the submitted fields change, live immediately. A new slug breaks every place where the old short link is printed or shared, so only change it when the user asks for that.',
			array( 'id' => $id ) + self::link_input( true ),
			array( 'id' ),
			self::saved_output(),
			array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => true,
			)
		);

		self::add(
			'link-delete',
			__( 'Delete a short link', 'tinypath' ),
			'Delete a short link and its click count permanently. There is no trash; the short link stops working immediately.',
			array( 'id' => $id ),
			array( 'id' ),
			array(
				'deleted' => array( 'type' => 'boolean' ),
				'link'    => self::link_schema(),
			),
			array(
				'readonly'    => false,
				'destructive' => true,
				'idempotent'  => true,
			)
		);
	}

	/**
	 * Register one ability. "link-create" is handled by the method link_create().
	 *
	 * @param string   $name        Name without the namespace.
	 * @param string   $label       Translated label.
	 * @param string   $description Description for the AI.
	 * @param array    $input       Input properties.
	 * @param string[] $required    Required input properties.
	 * @param array    $output      Output properties.
	 * @param array    $annotations Behavior hints.
	 * @return void
	 */
	private static function add( $name, $label, $description, array $input, array $required, array $output, array $annotations ) {
		$args = array(
			'label'               => $label,
			'description'         => $description,
			'category'            => self::CATEGORY,
			'output_schema'       => array(
				'type'       => 'object',
				'properties' => $output,
			),
			'execute_callback'    => array( __CLASS__, str_replace( '-', '_', $name ) ),
			'permission_callback' => array( __CLASS__, 'can_manage' ),
			'meta'                => array( 'annotations' => $annotations ),
		);

		if ( $input ) {
			$args['input_schema'] = array(
				'type'                 => 'object',
				'properties'           => $input,
				'additionalProperties' => false,
			);
			if ( $required ) {
				$args['input_schema']['required'] = $required;
			} else {
				$args['input_schema']['default'] = array();
			}
		}

		wp_register_ability( 'tinypath/' . $name, $args );
	}

	/**
	 * Same capability as the admin pages.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::CAPABILITY );
	}

	// Callbacks. The Abilities API has already checked the input against the schema.

	/**
	 * Find links.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function links_query( $input = array() ) {
		$input    = (array) $input;
		$search   = isset( $input['search'] ) ? sanitize_text_field( $input['search'] ) : '';
		$category = isset( $input['category_id'] ) ? (int) $input['category_id'] : 0;
		$per_page = isset( $input['per_page'] ) ? (int) $input['per_page'] : 20;
		$page     = isset( $input['page'] ) ? (int) $input['page'] : 1;

		$links = Tinypath_Links::find(
			$search,
			$category,
			isset( $input['orderby'] ) ? $input['orderby'] : 'created_at',
			isset( $input['order'] ) ? $input['order'] : 'desc',
			$per_page,
			( $page - 1 ) * $per_page
		);

		return array(
			'links' => self::format( $links ),
			'total' => Tinypath_Links::count( $search, $category ),
		);
	}

	/**
	 * List the categories.
	 *
	 * @return array|WP_Error
	 */
	public static function categories_query() {
		$terms = get_terms(
			array(
				'taxonomy'   => Tinypath_Links::TAXONOMY,
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		$categories = array();
		foreach ( $terms as $term ) {
			$categories[] = array(
				'id'    => (int) $term->term_id,
				'name'  => self::text( $term->name ),
				'links' => (int) $term->count,
			);
		}
		return array( 'categories' => $categories );
	}

	/**
	 * Create a link.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function link_create( $input ) {
		return self::save( (array) $input, Tinypath_Links::default_values(), 0 );
	}

	/**
	 * Change a link.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function link_update( $input ) {
		$input = (array) $input;
		$link  = Tinypath_Links::get( (int) $input['id'] );
		return $link ? self::save( $input, (array) $link, (int) $link->id ) : self::not_found();
	}

	/**
	 * Delete a link.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function link_delete( $input ) {
		$input = (array) $input;
		$link  = Tinypath_Links::get( (int) $input['id'] );
		if ( ! $link ) {
			return self::not_found();
		}

		// Read before deleting, so the reply still contains the categories.
		$deleted = self::format( array( $link ) )[0];
		if ( ! Tinypath_Links::delete( (int) $link->id ) ) {
			return new WP_Error( 'tinypath_delete_failed', __( 'The link could not be deleted from the database.', 'tinypath' ) );
		}
		return array(
			'deleted' => true,
			'link'    => $deleted,
		);
	}

	/**
	 * Save a link and its categories.
	 *
	 * @param array $input   Submitted fields.
	 * @param array $current Values of the fields that were not submitted.
	 * @param int   $id      Link ID, 0 creates a new link.
	 * @return array|WP_Error
	 */
	private static function save( array $input, array $current, $id ) {
		$saved = Tinypath_Links::save( array_merge( $current, $input ), $id );
		if ( is_wp_error( $saved ) ) {
			// MCP clients only see the first message, so join them all.
			return new WP_Error( 'tinypath_invalid_link', implode( ' ', $saved->get_error_messages() ) );
		}

		if ( isset( $input['categories'] ) ) {
			wp_set_object_terms( $saved, Tinypath_Links::category_ids( implode( ',', $input['categories'] ) ), Tinypath_Links::TAXONOMY );
		}

		$link = Tinypath_Links::get( $saved );
		return array(
			'link'           => self::format( array( $link ) )[0],
			'hidden_content' => self::text( Tinypath_Links::shadowed_content( $link ) ),
		);
	}

	/**
	 * Error for an unknown ID.
	 *
	 * @return WP_Error
	 */
	private static function not_found() {
		return new WP_Error( 'tinypath_not_found', __( 'This short link does not exist (anymore).', 'tinypath' ) );
	}

	/**
	 * Link rows as ability output.
	 *
	 * @param object[] $links Link rows.
	 * @return array[]
	 */
	private static function format( array $links ) {
		$categories = array();
		$terms      = $links ? wp_get_object_terms( wp_list_pluck( $links, 'id' ), Tinypath_Links::TAXONOMY, array( 'fields' => 'all_with_object_id' ) ) : array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$categories[ $term->object_id ][] = self::text( $term->name );
		}

		$output = array();
		foreach ( $links as $link ) {
			$data = array(
				'id'            => (int) $link->id,
				'short_url'     => Tinypath_Links::url( $link ),
				'slug'          => $link->slug,
				'target_url'    => $link->target_url,
				'redirect_type' => $link->redirect_type,
				'title'         => $link->title,
				'anchor_text'   => $link->anchor_text,
				'categories'    => isset( $categories[ $link->id ] ) ? $categories[ $link->id ] : array(),
				'clicks'        => (int) $link->clicks,
				'created_at'    => self::date( $link->created_at ),
				'updated_at'    => self::date( $link->updated_at ),
			);
			foreach ( self::FLAGS as $flag ) {
				$data[ $flag ] = (bool) $link->$flag;
			}
			$output[] = $data;
		}
		return $output;
	}

	/**
	 * Plain text of a term name or post title, which can contain HTML entities.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function text( $text ) {
		return html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * UTC database date as ISO 8601.
	 *
	 * @param string $date Date.
	 * @return string
	 */
	private static function date( $date ) {
		return str_replace( ' ', 'T', $date ) . 'Z';
	}

	// Schemas.

	/**
	 * Input fields for creating or changing a link.
	 *
	 * @param bool $update Whether an existing link is changed.
	 * @return array
	 */
	private static function link_input( $update ) {
		$slug = array(
			'type'        => 'string',
			'description' => 'Short link without the domain, e.g. "download/brochure". Letters, numbers and - _ . / are allowed.',
		);
		if ( $update ) {
			$slug['pattern'] = '\S';
		} else {
			$slug['description'] .= ' Leave it out for a random one.';
		}

		$fields = array(
			'slug'          => $slug,
			'target_url'    => array(
				'type'        => 'string',
				'description' => 'Absolute http(s) URL or a path on this site such as "/contact".',
			),
			'redirect_type' => array(
				'type'        => 'string',
				'enum'        => self::redirect_types(),
				'description' => 'HTTP status code of the redirect, or "meta" for an HTML meta refresh.',
			),
			'title'         => array(
				'type'        => 'string',
				'description' => 'Title attribute of the link.',
			),
			'anchor_text'   => array(
				'type'        => 'string',
				'description' => 'Default link text of the shortcode.',
			),
			'categories'    => array(
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'description' => 'Category names without commas. Missing categories are created.' . ( $update ? ' Replaces all current categories; an empty list removes them.' : '' ),
			),
		);
		return $fields + self::flag_schema();
	}

	/**
	 * Output of a link.
	 *
	 * @return array
	 */
	private static function link_schema() {
		$text = array( 'type' => 'string' );
		return array(
			'type'       => 'object',
			'properties' => array(
				'id'            => array( 'type' => 'integer' ),
				'short_url'     => $text,
				'slug'          => $text,
				'target_url'    => $text,
				'redirect_type' => $text,
				'title'         => $text,
				'anchor_text'   => $text,
				'categories'    => array(
					'type'  => 'array',
					'items' => $text,
				),
				'clicks'        => array( 'type' => 'integer' ),
				'created_at'    => $text,
				'updated_at'    => $text,
			) + self::flag_schema(),
		);
	}

	/**
	 * Output after saving.
	 *
	 * @return array
	 */
	private static function saved_output() {
		return array(
			'link'           => self::link_schema(),
			'hidden_content' => array(
				'type'        => 'string',
				'description' => 'Title of a published page or post that visitors can no longer reach because the short link has the same address. Empty if there is none. Tell the user if it is set.',
			),
		);
	}

	/**
	 * The boolean link options.
	 *
	 * @return array
	 */
	private static function flag_schema() {
		$descriptions = array(
			'new_window'     => 'Open the link in a new tab.',
			'nofollow'       => 'Add rel="nofollow".',
			'forward_params' => 'Pass query parameters of the short link on to the target.',
			'no_referrer'    => 'Do not send the referrer to the target.',
		);

		$schema = array();
		foreach ( self::FLAGS as $flag ) {
			$schema[ $flag ] = array(
				'type'        => 'boolean',
				'description' => $descriptions[ $flag ],
			);
		}
		return $schema;
	}

	/**
	 * Redirect types as strings; PHP turns numeric array keys into integers.
	 *
	 * @return string[]
	 */
	private static function redirect_types() {
		return array_map( 'strval', array_keys( Tinypath_Options::redirect_types() ) );
	}
}
