<?php
/**
 * Kommo WhatsApp Leads report markup.
 *
 * @var array<string, int|float>            $metrics Report metrics.
 * @var array<int, array<string, mixed>>    $leads Recent leads.
 * @var string|null                         $date_from Start date.
 * @var string|null                         $date_to End date.
 * @var string                              $last_webhook Last webhook UTC time.
 * @var string                              $last_origin Last converted origin.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Kommo WhatsApp Leads', 'kommo-whatsapp-conversions' ); ?></h1>

	<form method="get">
		<input type="hidden" name="page" value="kommo-whatsapp-leads">
		<label for="kwc-date-from"><?php echo esc_html__( 'From', 'kommo-whatsapp-conversions' ); ?></label>
		<input id="kwc-date-from" type="date" name="date_from" value="<?php echo esc_attr( (string) $date_from ); ?>">
		<label for="kwc-date-to"><?php echo esc_html__( 'To', 'kommo-whatsapp-conversions' ); ?></label>
		<input id="kwc-date-to" type="date" name="date_to" value="<?php echo esc_attr( (string) $date_to ); ?>">
		<?php submit_button( __( 'Filter', 'kommo-whatsapp-conversions' ), 'secondary', 'submit', false ); ?>
	</form>

	<table class="widefat striped" style="max-width: 760px; margin-top: 16px;">
		<tbody>
			<tr><th scope="row"><?php echo esc_html__( 'Intents', 'kommo-whatsapp-conversions' ); ?></th><td><?php echo esc_html( number_format_i18n( $metrics['intents'] ) ); ?></td></tr>
			<tr><th scope="row"><?php echo esc_html__( 'Confirmed conversations', 'kommo-whatsapp-conversions' ); ?></th><td><?php echo esc_html( number_format_i18n( $metrics['converted'] ) ); ?></td></tr>
			<tr><th scope="row"><?php echo esc_html__( 'Unique senders', 'kommo-whatsapp-conversions' ); ?></th><td><?php echo esc_html( number_format_i18n( $metrics['unique_senders'] ) ); ?></td></tr>
			<tr><th scope="row"><?php echo esc_html__( 'Conversion rate', 'kommo-whatsapp-conversions' ); ?></th><td><?php echo esc_html( number_format_i18n( $metrics['conversion_rate'], 2 ) ); ?>%</td></tr>
			<tr><th scope="row"><?php echo esc_html__( 'GA4 sent', 'kommo-whatsapp-conversions' ); ?></th><td><?php echo esc_html( number_format_i18n( $metrics['ga4_sent'] ) ); ?></td></tr>
			<tr><th scope="row"><?php echo esc_html__( 'GA4 failed', 'kommo-whatsapp-conversions' ); ?></th><td><?php echo esc_html( number_format_i18n( $metrics['ga4_failed'] ) ); ?></td></tr>
			<tr><th scope="row"><?php echo esc_html__( 'GA4 skipped', 'kommo-whatsapp-conversions' ); ?></th><td><?php echo esc_html( number_format_i18n( $metrics['ga4_skipped'] ) ); ?></td></tr>
			<tr><th scope="row"><?php echo esc_html__( 'Last webhook received (UTC)', 'kommo-whatsapp-conversions' ); ?></th><td><?php echo esc_html( '' !== $last_webhook ? $last_webhook : '-' ); ?></td></tr>
			<tr><th scope="row"><?php echo esc_html__( 'Last accepted origin', 'kommo-whatsapp-conversions' ); ?></th><td><?php echo esc_html( '' !== $last_origin ? $last_origin : '-' ); ?></td></tr>
		</tbody>
	</table>

	<h2><?php echo esc_html__( 'Latest confirmed conversations', 'kommo-whatsapp-conversions' ); ?></h2>
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php echo esc_html__( 'Created (UTC)', 'kommo-whatsapp-conversions' ); ?></th>
				<th scope="col"><?php echo esc_html__( 'Converted', 'kommo-whatsapp-conversions' ); ?></th>
				<th scope="col"><?php echo esc_html__( 'Source', 'kommo-whatsapp-conversions' ); ?></th>
				<th scope="col"><?php echo esc_html__( 'Source path', 'kommo-whatsapp-conversions' ); ?></th>
				<th scope="col"><?php echo esc_html__( 'Ad ID', 'kommo-whatsapp-conversions' ); ?></th>
				<th scope="col"><?php echo esc_html__( 'Origin', 'kommo-whatsapp-conversions' ); ?></th>
				<th scope="col"><?php echo esc_html__( 'GA4 status', 'kommo-whatsapp-conversions' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( ! $leads ) : ?>
				<tr><td colspan="7"><?php echo esc_html__( 'No confirmed conversations found.', 'kommo-whatsapp-conversions' ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $leads as $lead ) : ?>
					<?php
					$converted_at  = (string) ( $lead['converted_at_display'] ?? '' );
					$gclid         = (string) ( $lead['gclid'] ?? '' );
					$gclid_preview = substr( $gclid, 0, 8 );
					?>
					<tr>
						<td><?php echo esc_html( (string) $lead['created_at'] ); ?></td>
						<td>
							<?php if ( '' !== $converted_at ) : ?>
								<button
									type="button"
									class="button-link kwc-copy-value"
									data-kwc-copy="<?php echo esc_attr( $converted_at ); ?>"
									data-kwc-copied-label="<?php echo esc_attr( __( 'Copied', 'kommo-whatsapp-conversions' ) ); ?>"
									title="<?php echo esc_attr( $converted_at ); ?>"
									aria-label="<?php echo esc_attr( __( 'Copy converted date', 'kommo-whatsapp-conversions' ) ); ?>"
								><?php echo esc_html( $converted_at ); ?></button>
							<?php else : ?>
								&mdash;
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( (string) $lead['source'] ); ?></td>
						<td><?php echo esc_html( (string) $lead['source_url'] ); ?></td>
						<td>
							<?php if ( '' !== $gclid ) : ?>
								<button
									type="button"
									class="button-link kwc-copy-value"
									data-kwc-copy="<?php echo esc_attr( $gclid ); ?>"
									data-kwc-copied-label="<?php echo esc_attr( __( 'Copied', 'kommo-whatsapp-conversions' ) ); ?>"
									title="<?php echo esc_attr( $gclid ); ?>"
									aria-label="<?php echo esc_attr( __( 'Copy full GCLID', 'kommo-whatsapp-conversions' ) ); ?>"
								><?php echo esc_html( $gclid_preview ); ?></button>
							<?php else : ?>
								&mdash;
							<?php endif; ?>
						</td>
						<td><?php echo esc_html( (string) $lead['channel_origin'] ); ?></td>
						<td><?php echo esc_html( (string) $lead['ga4_status'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>
</div>
