<?php
/**
 * Import page. Rendered by Tinypath_Admin::render_import().
 *
 * @package Tinypath
 *
 * @var array|WP_Error|false $result Result of the last import, see Tinypath_Importer::import().
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included inside a method.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tinypath_columns    = Tinypath_Importer::columns();
$tinypath_rows       = Tinypath_Importer::sample_rows();
$tinypath_sample_url = self::url( self::PAGE_IMPORT, array( 'sample' => 1 ) );
$tinypath_max_errors = 100;
?>
<div class="wrap">
	<?php
	WPB_Admin_UI::header(
		array(
			'title'    => __( 'Import Links', 'tinypath' ),
			'subtitle' => __( 'Create or update many short links with a CSV file', 'tinypath' ),
			'icon'     => 'dashicons-admin-links',
			'actions'  => array(
				array(
					'label' => __( 'All Links', 'tinypath' ),
					'url'   => self::url( self::PAGE_LIST ),
				),
			),
		)
	);
	$this->permalink_notice();

	if ( is_wp_error( $result ) ) {
		$this->notice( $result->get_error_message(), 'error' );
	} elseif ( $result ) {
		$this->notice(
			sprintf(
				/* translators: 1: number of created links, 2: number of updated links, 3: number of skipped links, 4: number of rows with errors */
				__( 'Import finished. Created: %1$s, updated: %2$s, skipped because they already exist: %3$s, rows with errors: %4$s.', 'tinypath' ),
				number_format_i18n( $result['created'] ),
				number_format_i18n( $result['updated'] ),
				number_format_i18n( $result['skipped'] ),
				number_format_i18n( count( $result['errors'] ) )
			),
			$result['errors'] ? 'warning' : 'success'
		);
		if ( $result['ignored'] ) {
			/* translators: %s: list of column names */
			$this->notice( sprintf( __( 'Unknown columns were ignored: %s', 'tinypath' ), implode( ', ', $result['ignored'] ) ), 'warning' );
		}
	}
	?>

	<div class="wpb-stack">
		<?php if ( is_array( $result ) && $result['errors'] ) : ?>
			<?php
			WPB_Admin_UI::card_start(
				array(
					'title'       => __( 'Rows with errors', 'tinypath' ),
					'description' => __( 'These rows were not imported. Correct them and import them again.', 'tinypath' ),
					'flush'       => true,
				)
			);
			?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Row', 'tinypath' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Error', 'tinypath' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( array_slice( $result['errors'], 0, $tinypath_max_errors, true ) as $tinypath_row => $tinypath_error ) : ?>
						<tr>
							<td><?php echo esc_html( $tinypath_row ); ?></td>
							<td class="tinypath-wrap"><?php echo esc_html( $tinypath_error ); ?></td>
						</tr>
					<?php endforeach; ?>
					<?php if ( count( $result['errors'] ) > $tinypath_max_errors ) : ?>
						<tr>
							<td colspan="2">
								<?php
								/* translators: %s: number of rows */
								echo esc_html( sprintf( __( 'Further rows with errors: %s', 'tinypath' ), number_format_i18n( count( $result['errors'] ) - $tinypath_max_errors ) ) );
								?>
							</td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>
			<?php WPB_Admin_UI::card_end(); ?>
		<?php endif; ?>

		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( self::url( self::PAGE_IMPORT ) ); ?>">
			<?php
			wp_nonce_field( 'tinypath_import' );
			WPB_Admin_UI::card_start( array( 'title' => __( 'CSV File', 'tinypath' ) ) );
			?>
			<div class="wpb-field">
				<label class="wpb-field__label" for="tinypath-file"><?php esc_html_e( 'File', 'tinypath' ); ?></label>
				<input type="file" id="tinypath-file" name="tinypath_file" accept=".csv,.txt,text/csv" required aria-describedby="tinypath-file-help" />
				<p class="wpb-field__help" id="tinypath-file-help">
					<?php
					/* translators: %s: file size, e.g. 8 MB */
					echo esc_html( sprintf( __( 'Delimiter (semicolon, comma or tab) and encoding are detected automatically. Maximum size: %s.', 'tinypath' ), size_format( wp_max_upload_size() ) ) );
					?>
				</p>
			</div>
			<div class="wpb-field">
				<?php echo WPB_Admin_UI::toggle( 'tinypath_update', false, __( 'Update existing links', 'tinypath' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the helper. ?>
				<p class="wpb-field__help"><?php esc_html_e( 'Overwrite links whose short link already exists. Empty cells keep the current value, clicks are not changed. If disabled, existing links are skipped.', 'tinypath' ); ?></p>
			</div>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Import Links', 'tinypath' ); ?></button></p>
			<?php WPB_Admin_UI::card_end(); ?>
		</form>

		<?php
		WPB_Admin_UI::card_start(
			array(
				'title'       => __( 'File Structure', 'tinypath' ),
				'description' => __( 'The first row contains the column names. Only target_url is required, the order of the columns does not matter.', 'tinypath' ),
				'actions'     => '<a class="button" href="' . esc_url( $tinypath_sample_url ) . '">' . esc_html__( 'Download Sample CSV', 'tinypath' ) . '</a>',
				'flush'       => true,
			)
		);
		?>
		<div class="tinypath-scroll">
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Column', 'tinypath' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Content', 'tinypath' ); ?></th>
						<th scope="col"><?php esc_html_e( 'If empty (new link)', 'tinypath' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Example', 'tinypath' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( array_keys( $tinypath_columns ) as $tinypath_index => $tinypath_column ) : ?>
						<tr>
							<th scope="row"><code><?php echo esc_html( $tinypath_column ); ?></code></th>
							<td><?php echo esc_html( $tinypath_columns[ $tinypath_column ]['content'] ); ?></td>
							<td><?php echo esc_html( $tinypath_columns[ $tinypath_column ]['empty'] ); ?></td>
							<td class="tinypath-wrap"><?php echo esc_html( $tinypath_rows[0][ $tinypath_index ] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php WPB_Admin_UI::card_end(); ?>
	</div>
</div>
