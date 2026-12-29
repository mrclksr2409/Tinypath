<?php
/**
 * Edit form of a short link. Rendered by Tinypath_Admin::render_edit().
 *
 * @package Tinypath
 *
 * @var int         $id           Link ID, 0 for a new link.
 * @var object|null $link         Saved link.
 * @var array       $values       Form values.
 * @var int[]       $selected     Selected category IDs.
 * @var string      $new_category Submitted new category.
 * @var WP_Term[]   $categories   All categories.
 * @var string      $message      Message key after saving.
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included inside a method.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tinypath_options = array(
	'new_window'     => array( __( 'New Window', 'tinypath' ), __( 'Open the link in a new window or tab.', 'tinypath' ) ),
	'nofollow'       => array( __( 'Nofollow Link', 'tinypath' ), __( 'Add rel="nofollow" to the link, so search engines do not follow it.', 'tinypath' ) ),
	'forward_params' => array( __( 'Forward Parameters', 'tinypath' ), __( 'Pass GET parameters of the short link on to the target URL.', 'tinypath' ) ),
	'no_referrer'    => array( __( 'Remove Referrer', 'tinypath' ), __( 'Add rel="noreferrer" to the link and send the redirect with the "no-referrer" policy.', 'tinypath' ) ),
);
?>
<div class="wrap">
	<?php
	$tinypath_actions = array(
		array(
			'label' => __( 'All Links', 'tinypath' ),
			'url'   => self::url( self::PAGE_LIST ),
		),
	);
	if ( $link ) {
		$tinypath_actions[] = array(
			'label' => __( 'Add New Link', 'tinypath' ),
			'url'   => self::url( self::PAGE_EDIT ),
		);
	}
	WPB_Admin_UI::header(
		array(
			'title'    => $link ? __( 'Edit Short Link', 'tinypath' ) : __( 'Add New Short Link', 'tinypath' ),
			'subtitle' => $link ? '/' . $link->slug : '',
			'icon'     => 'dashicons-admin-links',
			'actions'  => $tinypath_actions,
		)
	);

	$this->permalink_notice();
	if ( null !== $this->errors ) {
		foreach ( $this->errors->get_error_messages() as $tinypath_error ) {
			$this->notice( $tinypath_error, 'error' );
		}
	}
	if ( $link && in_array( $message, array( 'created', 'updated' ), true ) ) {
		$this->notice( 'created' === $message ? __( 'Short link created.', 'tinypath' ) : __( 'Short link updated.', 'tinypath' ), 'success' );
	}
	$tinypath_shadowed = $link ? Tinypath_Links::shadowed_content( $link ) : '';
	if ( '' !== $tinypath_shadowed ) {
		/* translators: %s: title of a post or page */
		$this->notice( sprintf( __( 'This short link has the same address as "%s". The short link takes precedence, that content can no longer be reached here.', 'tinypath' ), $tinypath_shadowed ), 'warning' );
	}
	?>

	<form method="post" action="<?php echo esc_url( self::url( self::PAGE_EDIT, $id ? array( 'id' => $id ) : array() ) ); ?>">
		<?php wp_nonce_field( 'tinypath_save_' . $id ); ?>

		<div class="wpb-grid wpb-grid--sidebar">
			<div>
				<nav class="nav-tab-wrapper wpb-tabs" data-wpb-tabs aria-label="<?php esc_attr_e( 'Link settings', 'tinypath' ); ?>">
					<a href="#tinypath-redirection" class="nav-tab nav-tab-active"><?php esc_html_e( 'Redirection', 'tinypath' ); ?></a>
					<a href="#tinypath-advanced" class="nav-tab"><?php esc_html_e( 'Advanced', 'tinypath' ); ?></a>
				</nav>

				<div id="tinypath-redirection" class="wpb-tab-panel">
					<?php WPB_Admin_UI::card_start(); ?>
					<div class="wpb-field">
						<label class="wpb-field__label" for="tinypath-slug"><?php esc_html_e( 'Short Link', 'tinypath' ); ?></label>
						<div class="tinypath-slug">
							<span class="tinypath-slug__base"><?php echo esc_html( home_url( '/' ) ); ?></span>
							<input type="text" id="tinypath-slug" name="tinypath[slug]" value="<?php echo esc_attr( $values['slug'] ); ?>" maxlength="191" autocomplete="off" spellcheck="false" aria-describedby="tinypath-slug-help" />
							<?php if ( $link ) : ?>
								<button type="button" class="button" data-wpb-copy="<?php echo esc_attr( Tinypath_Links::url( $link ) ); ?>"><?php esc_html_e( 'Copy', 'tinypath' ); ?></button>
							<?php endif; ?>
						</div>
						<p class="wpb-field__help" id="tinypath-slug-help"><?php esc_html_e( 'Slashes are allowed, e.g. download/brochure. Leave empty to create a random short link.', 'tinypath' ); ?></p>
					</div>
					<div class="wpb-field">
						<label class="wpb-field__label" for="tinypath-target"><?php esc_html_e( 'Redirect To', 'tinypath' ); ?></label>
						<input type="text" inputmode="url" class="large-text" id="tinypath-target" name="tinypath[target_url]" value="<?php echo esc_attr( $values['target_url'] ); ?>" placeholder="https://" required autocomplete="off" spellcheck="false" aria-describedby="tinypath-target-help" />
						<p class="wpb-field__help" id="tinypath-target-help"><?php esc_html_e( 'The short link redirects to this URL.', 'tinypath' ); ?></p>
					</div>
					<div class="wpb-field">
						<label class="wpb-field__label" for="tinypath-type"><?php esc_html_e( 'Redirection Method', 'tinypath' ); ?></label>
						<select id="tinypath-type" name="tinypath[redirect_type]">
							<?php foreach ( Tinypath_Options::redirect_types() as $tinypath_type => $tinypath_label ) : ?>
								<option value="<?php echo esc_attr( $tinypath_type ); ?>" <?php selected( (string) $values['redirect_type'], (string) $tinypath_type ); ?>><?php echo esc_html( $tinypath_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<?php WPB_Admin_UI::card_end(); ?>
				</div>

				<div id="tinypath-advanced" class="wpb-tab-panel" hidden>
					<?php WPB_Admin_UI::card_start(); ?>
					<div class="wpb-field">
						<label class="wpb-field__label" for="tinypath-title"><?php esc_html_e( 'Title', 'tinypath' ); ?></label>
						<input type="text" class="regular-text" id="tinypath-title" name="tinypath[title]" value="<?php echo esc_attr( $values['title'] ); ?>" maxlength="255" />
						<p class="wpb-field__help"><?php esc_html_e( 'Title attribute of the link.', 'tinypath' ); ?></p>
					</div>
					<div class="wpb-field">
						<label class="wpb-field__label" for="tinypath-anchor"><?php esc_html_e( 'Anchor Text', 'tinypath' ); ?></label>
						<input type="text" class="regular-text" id="tinypath-anchor" name="tinypath[anchor_text]" value="<?php echo esc_attr( $values['anchor_text'] ); ?>" maxlength="255" />
						<p class="wpb-field__help"><?php esc_html_e( 'Link text when the shortcode is used without its own text.', 'tinypath' ); ?></p>
					</div>
					<?php foreach ( $tinypath_options as $tinypath_key => $tinypath_option ) : ?>
						<div class="wpb-field">
							<?php echo WPB_Admin_UI::toggle( 'tinypath[' . $tinypath_key . ']', ! empty( $values[ $tinypath_key ] ), $tinypath_option[0] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper. ?>
							<p class="wpb-field__help"><?php echo esc_html( $tinypath_option[1] ); ?></p>
						</div>
					<?php endforeach; ?>
					<?php WPB_Admin_UI::card_end(); ?>
				</div>
			</div>

			<div class="wpb-stack">
				<?php WPB_Admin_UI::card_start( array( 'title' => __( 'Publish', 'tinypath' ) ) ); ?>
				<?php if ( $link ) : ?>
					<dl class="wpb-kv">
						<dt><?php esc_html_e( 'Clicks', 'tinypath' ); ?></dt>
						<dd><?php echo esc_html( number_format_i18n( $link->clicks ) ); ?></dd>
						<dt><?php esc_html_e( 'Created', 'tinypath' ); ?></dt>
						<dd><?php echo esc_html( get_date_from_gmt( $link->created_at, get_option( 'date_format' ) ) ); ?></dd>
					</dl>
				<?php endif; ?>
				<p><button type="submit" class="button button-primary"><?php echo $link ? esc_html__( 'Update', 'tinypath' ) : esc_html__( 'Create Link', 'tinypath' ); ?></button></p>
				<?php WPB_Admin_UI::card_end(); ?>

				<?php WPB_Admin_UI::card_start( array( 'title' => __( 'Categories', 'tinypath' ) ) ); ?>
				<?php if ( $categories ) : ?>
					<fieldset class="tinypath-categories">
						<legend class="screen-reader-text"><?php esc_html_e( 'Categories', 'tinypath' ); ?></legend>
						<?php foreach ( $categories as $tinypath_term ) : ?>
							<label><input type="checkbox" name="tinypath_categories[]" value="<?php echo esc_attr( $tinypath_term->term_id ); ?>" <?php checked( in_array( $tinypath_term->term_id, $selected, true ) ); ?> /> <?php echo esc_html( $tinypath_term->name ); ?></label>
						<?php endforeach; ?>
					</fieldset>
				<?php endif; ?>
				<div class="wpb-field">
					<label class="wpb-field__label" for="tinypath-new-category"><?php esc_html_e( 'Add New Category', 'tinypath' ); ?></label>
					<input type="text" class="widefat" id="tinypath-new-category" name="tinypath_new_category" value="<?php echo esc_attr( $new_category ); ?>" />
					<p class="wpb-field__help"><?php esc_html_e( 'Created when saving. Separate several with commas.', 'tinypath' ); ?></p>
				</div>
				<?php WPB_Admin_UI::card_end(); ?>
			</div>
		</div>
	</form>
</div>
