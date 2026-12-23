<?php
/**
 * Settings page. Rendered by Tinypath_Admin::render_settings().
 *
 * @package Tinypath
 *
 * @var array $settings Current settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tinypath_toggle = static function ( $key, $label, $help ) use ( $settings ) {
	echo WPB_Admin_UI::toggle( Tinypath_Options::OPTION . '[' . $key . ']', ! empty( $settings[ $key ] ), $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper.
	echo '<p class="description">' . esc_html( $help ) . '</p>';
};

$tinypath_select = static function ( $key, $choices, $help ) use ( $settings ) {
	printf( '<select id="tinypath-%1$s" name="%2$s[%1$s]">', esc_attr( $key ), esc_attr( Tinypath_Options::OPTION ) );
	foreach ( $choices as $value => $label ) {
		printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( (string) $settings[ $key ], (string) $value, false ), esc_html( $label ) );
	}
	echo '</select><p class="description">' . esc_html( $help ) . '</p>';
};
?>
<div class="wrap">
	<?php
	WPB_Admin_UI::header(
		array(
			'title'    => __( 'Tinypath Settings', 'tinypath' ),
			'subtitle' => __( 'Defaults for new links, click counting and updates', 'tinypath' ),
			'icon'     => 'dashicons-admin-links',
			'version'  => TINYPATH_VERSION,
		)
	);
	settings_errors();
	?>
	<form method="post" action="options.php">
		<?php settings_fields( Tinypath_Options::OPTION ); ?>
		<div class="wpb-stack">
			<?php
			WPB_Admin_UI::card_start(
				array(
					'title'       => __( 'Link Defaults', 'tinypath' ),
					'description' => __( 'Preselected options for new short links. They can be changed for each link.', 'tinypath' ),
				)
			);
			?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="tinypath-redirect_type"><?php esc_html_e( 'Redirection Method', 'tinypath' ); ?></label></th>
					<td><?php $tinypath_select( 'redirect_type', Tinypath_Options::redirect_types(), __( 'Default redirection method for new links.', 'tinypath' ) ); ?></td>
				</tr>
				<tr>
					<th scope="row" id="tinypath-options-label"><?php esc_html_e( 'Link Options', 'tinypath' ); ?></th>
					<td>
						<div class="wpb-stack" role="group" aria-labelledby="tinypath-options-label">
							<div><?php $tinypath_toggle( 'new_window', __( 'New Window', 'tinypath' ), __( 'Open the link in a new window or tab.', 'tinypath' ) ); ?></div>
							<div><?php $tinypath_toggle( 'nofollow', __( 'Nofollow Link', 'tinypath' ), __( 'Add rel="nofollow" to the link, so search engines do not follow it.', 'tinypath' ) ); ?></div>
							<div><?php $tinypath_toggle( 'forward_params', __( 'Forward Parameters', 'tinypath' ), __( 'Pass GET parameters of the short link on to the target URL.', 'tinypath' ) ); ?></div>
							<div><?php $tinypath_toggle( 'no_referrer', __( 'Remove Referrer', 'tinypath' ), __( 'Add rel="noreferrer" to the link and send the redirect with the "no-referrer" policy.', 'tinypath' ) ); ?></div>
						</div>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="tinypath-preview"><?php esc_html_e( 'Link Preview', 'tinypath' ); ?></label></th>
					<td><?php $tinypath_select( 'preview', Tinypath_Options::previews(), __( 'Format shown first in the copy field of the link list.', 'tinypath' ) ); ?></td>
				</tr>
			</table>
			<?php
			WPB_Admin_UI::card_end();
			WPB_Admin_UI::card_start( array( 'title' => __( 'General', 'tinypath' ) ) );
			?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Click Counting', 'tinypath' ); ?></th>
					<td><?php $tinypath_toggle( 'ignore_bots', __( 'Ignore bots', 'tinypath' ), __( 'Do not count search engines, link previews and other automated requests.', 'tinypath' ) ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="tinypath-update_channel"><?php esc_html_e( 'Update Channel', 'tinypath' ); ?></label></th>
					<td>
						<?php
						$tinypath_select(
							'update_channel',
							array(
								'stable' => __( 'Stable (GitHub releases)', 'tinypath' ),
								'beta'   => __( 'Beta (beta branch)', 'tinypath' ),
							),
							__( 'The beta channel offers updates from the current state of the beta branch. These versions may be unstable. Switching back to stable does not downgrade: the next stable release is installed once its version is higher.', 'tinypath' )
						);
						?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Uninstall', 'tinypath' ); ?></th>
					<td><?php $tinypath_toggle( 'delete_data', __( 'Delete all data', 'tinypath' ), __( 'Remove all short links, categories and settings when the plugin is deleted.', 'tinypath' ) ); ?></td>
				</tr>
			</table>
			<?php WPB_Admin_UI::card_end(); ?>
		</div>
		<?php submit_button(); ?>
	</form>
</div>
