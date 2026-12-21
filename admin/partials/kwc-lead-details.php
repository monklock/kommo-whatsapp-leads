<?php
/**
 * Detail card for an exact code match.
 *
 * @var array $search_lead Matched intent.
 */

defined( 'ABSPATH' ) || exit;

$lead = $search_lead;
$fields = array(
	'created_at_display' => __( 'Click date', 'kommo-whatsapp-conversions' ),
	'converted_at_display' => __( 'Conversion date', 'kommo-whatsapp-conversions' ),
	'expires_at_display' => __( 'Confirmation deadline', 'kommo-whatsapp-conversions' ),
	'source' => __( 'Button', 'kommo-whatsapp-conversions' ),
	'source_url' => __( 'Click page', 'kommo-whatsapp-conversions' ),
	'landing_path' => __( 'First page visited', 'kommo-whatsapp-conversions' ),
	'entry_referrer' => __( 'External referrer', 'kommo-whatsapp-conversions' ),
	'device_type' => __( 'Device', 'kommo-whatsapp-conversions' ),
	'browser' => __( 'Browser', 'kommo-whatsapp-conversions' ),
	'os' => __( 'Operating system', 'kommo-whatsapp-conversions' ),
);
$tracking = array(
	'gclid' => 'GCLID',
	'gbraid' => 'gbraid',
	'wbraid' => 'wbraid',
	'ga_client_id' => 'GA4 Client ID',
	'ga_session_id' => 'GA4 Session ID',
	'channel_origin' => __( 'Kommo channel', 'kommo-whatsapp-conversions' ),
	'provider_message_id' => __( 'Kommo message ID', 'kommo-whatsapp-conversions' ),
	'sender_hash' => __( 'Sender hash', 'kommo-whatsapp-conversions' ),
	'ga4_sent_at_display' => __( 'GA4 event sent at', 'kommo-whatsapp-conversions' ),
);
$campaign_fields = array(
	'captured_at_display' => __( 'Visit time', 'kommo-whatsapp-conversions' ),
	'landing_path' => __( 'Landing page', 'kommo-whatsapp-conversions' ),
	'referrer' => __( 'Referrer', 'kommo-whatsapp-conversions' ),
	'utm_source' => 'utm_source',
	'utm_medium' => 'utm_medium',
	'utm_campaign' => 'utm_campaign',
	'utm_term' => 'utm_term',
	'utm_content' => 'utm_content',
	'utm_id' => 'utm_id',
	'gclid' => 'GCLID',
	'gbraid' => 'gbraid',
	'wbraid' => 'wbraid',
);

$context = json_decode( (string) ( $lead['capture_context'] ?? '' ), true, 4 );
$context = is_array( $context ) ? $context : array();
$historical = __( 'The reason for missing data was not recorded at the time of the click.', 'kommo-whatsapp-conversions' );
$marketing_reason = '';
if ( 'denied' === ( $context['marketing'] ?? '' ) ) {
	$marketing_reason = __( 'Consent for marketing cookies was not given at the time of the click.', 'kommo-whatsapp-conversions' );
} elseif ( 'partial' === ( $context['storage'] ?? '' ) ) {
	$marketing_reason = __( 'Additional data could not be saved at the time of the click.', 'kommo-whatsapp-conversions' );
} elseif ( ! $context ) {
	$marketing_reason = $historical;
}

$entry_reason = $marketing_reason ?: ( 'invalid' === ( $context['entry'] ?? '' )
	? __( 'First visit data did not pass validation.', 'kommo-whatsapp-conversions' )
	: __( 'First visit data was unavailable at the time of the click.', 'kommo-whatsapp-conversions' ) );
$referrer_reason = $marketing_reason ?: ( 'received' === ( $context['entry'] ?? '' ) || ! empty( $lead['landing_path'] )
	? __( 'The external referrer was not provided or saved.', 'kommo-whatsapp-conversions' )
	: $entry_reason );

$device_reason = static function ( string $field ) use ( $context, $historical ): string {
	if ( ! isset( $context['user_agent'] ) ) {
		return $historical;
	}
	if ( 'missing' === $context['user_agent'] ) {
		return __( 'The User-Agent header was not received at the time of the click.', 'kommo-whatsapp-conversions' );
	}
	if ( 'partial' === ( $context['storage'] ?? '' ) ) {
		return __( 'Some technical data could not be detected or saved at the time of the click.', 'kommo-whatsapp-conversions' );
	}
	$reasons = array(
		'device_type' => __( 'The device could not be detected from the User-Agent header.', 'kommo-whatsapp-conversions' ),
		'browser'     => __( 'The browser could not be detected from the User-Agent header.', 'kommo-whatsapp-conversions' ),
		'os'          => __( 'The operating system could not be detected from the User-Agent header.', 'kommo-whatsapp-conversions' ),
	);
	return $reasons[$field];
};

$confirmation_reason = 'expired' === $lead['status']
	? __( 'The confirmation deadline expired before the message with the code was confirmed.', 'kommo-whatsapp-conversions' )
	: __( 'The message with the code has not been confirmed in Kommo yet.', 'kommo-whatsapp-conversions' );
$converted_missing = __( 'This data is missing from the saved confirmation record.', 'kommo-whatsapp-conversions' );
$kommo_reason = 'converted' === $lead['status'] ? $converted_missing : $confirmation_reason;

$ga4_reason = $confirmation_reason;
if ( 'converted' === $lead['status'] ) {
	$sending_reasons = array(
		'pending' => __( 'The event is waiting to be sent to GA4.', 'kommo-whatsapp-conversions' ),
		'failed'  => __( 'An error occurred while sending the event to GA4.', 'kommo-whatsapp-conversions' ),
		'skipped' => __( 'Sending was skipped because the GA4 Client ID is missing.', 'kommo-whatsapp-conversions' ),
		'sent'    => __( 'The send time is missing from the saved record.', 'kommo-whatsapp-conversions' ),
	);
	$ga4_reason = $sending_reasons[ $lead['ga4_status'] ?? '' ] ?? $historical;
}

$ad_id_reason = __( 'The ID was not received from the URL or cookies at the time of the click.', 'kommo-whatsapp-conversions' );
$reasons = array(
	'created_at_display'   => $historical,
	'converted_at_display' => $kommo_reason,
	'expires_at_display'   => $historical,
	'source'               => __( 'The click source was not saved in the record.', 'kommo-whatsapp-conversions' ),
	'source_url'           => __( 'The page URL was not received from the Referer header.', 'kommo-whatsapp-conversions' ),
	'landing_path'         => $entry_reason,
	'entry_referrer'       => $referrer_reason,
	'device_type'          => $device_reason( 'device_type' ),
	'browser'              => $device_reason( 'browser' ),
	'os'                   => $device_reason( 'os' ),
	'gclid'                => $ad_id_reason,
	'gbraid'               => $ad_id_reason,
	'wbraid'               => $ad_id_reason,
	'ga_client_id'         => __( 'The GA4 Client ID was not received from cookies at the time of the click.', 'kommo-whatsapp-conversions' ),
	'ga_session_id'        => __( 'The GA4 Session ID was not saved at the time of the click.', 'kommo-whatsapp-conversions' ),
	'channel_origin'       => 'converted' === $lead['status'] ? __( 'The channel was not provided or saved during Kommo confirmation.', 'kommo-whatsapp-conversions' ) : $confirmation_reason,
	'provider_message_id' => $kommo_reason,
	'sender_hash'          => $kommo_reason,
	'ga4_sent_at_display'  => $ga4_reason,
);

$campaign_reason = static function ( string $campaign ) use ( $context, $marketing_reason ): string {
	if ( $marketing_reason ) {
		return $marketing_reason;
	}
	if ( 'invalid' === ( $context[$campaign] ?? '' ) ) {
		return __( 'The campaign tags did not pass validation or have expired.', 'kommo-whatsapp-conversions' );
	}
	return __( 'No data for this campaign was received at the time of the click.', 'kommo-whatsapp-conversions' );
};

$campaign_field_reasons = array(
	'captured_at_display' => __( 'The visit time is unavailable in the saved campaign data.', 'kommo-whatsapp-conversions' ),
	'landing_path'        => __( 'The landing page was not saved in the campaign data.', 'kommo-whatsapp-conversions' ),
	'referrer'            => __( 'The external referrer was not provided or saved during the visit.', 'kommo-whatsapp-conversions' ),
);

/** Render the copyable value or its non-copyable reason for absence. */
$detail_value = static function ( string $value, string $label, string $reason ) use ( $copy ): void {
	if ( '' !== $value ) {
		$copy( $value, $label );
		return;
	}
	printf( '<span class="kwc-no-data">%s</span>', esc_html( $reason ) );
};
?>
<article class="kwc-detail" aria-labelledby="kwc-detail-title">
	<div class="kwc-detail-header">
		<div>
			<p class="kwc-muted"><?php echo esc_html( sprintf( __( 'Lead found by code · ID %s', 'kommo-whatsapp-conversions' ), $lead['id'] ) ); ?></p>
			<h3 id="kwc-detail-title"><?php $copy( $lead['code'], __( 'lead code', 'kommo-whatsapp-conversions' ) ); ?></h3>
			<div class="kwc-detail-badges">
				<?php $badge( $lead['status'], $status_labels ); ?>
				<?php $badge( $lead['quality'], $quality_labels ); ?>
				<span class="kwc-muted">GA4</span>
				<?php $badge( $lead['ga4_display_status'], $ga4_labels ); ?>
			</div>
		</div>
		<?php if ( 'converted' === $lead['status'] && $schema_ready ) : ?>
			<form class="kwc-quality-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="kwc_update_quality">
				<input type="hidden" name="lead_id" value="<?php echo esc_attr( (string) $lead['id'] ); ?>">
				<input type="hidden" name="previous_quality" value="<?php echo esc_attr( $lead['quality'] ); ?>">
				<input type="hidden" name="code" value="<?php echo esc_attr( $lead['code'] ); ?>">
				<?php foreach ( $filter_args as $name => $value ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
				<?php endforeach; ?>
				<?php wp_nonce_field( 'kwc_update_quality' ); ?>
				<label for="kwc-lead-quality"><?php esc_html_e( 'Lead quality', 'kommo-whatsapp-conversions' ); ?>
					<select id="kwc-lead-quality" name="lead_quality">
						<?php foreach ( array( 'qualified', 'irrelevant', 'unchecked' ) as $quality ) : ?>
							<option value="<?php echo esc_attr( $quality ); ?>" <?php selected( $lead['quality'], $quality ); ?>><?php echo esc_html( $quality_labels[$quality] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<button class="button button-primary kwc-primary" type="submit"><?php esc_html_e( 'Save', 'kommo-whatsapp-conversions' ); ?></button>
			</form>
		<?php endif; ?>
		<button class="button kwc-danger" type="submit" form="kwc-delete-form" name="delete_id" value="<?php echo esc_attr( (string) $lead['id'] ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span><?php esc_html_e( 'Delete record', 'kommo-whatsapp-conversions' ); ?></button>
	</div>
	<div class="kwc-detail-grid">
		<?php foreach ( array( __( 'Click data', 'kommo-whatsapp-conversions' ) => $fields, __( 'Advertising IDs and event delivery', 'kommo-whatsapp-conversions' ) => $tracking ) as $heading => $group ) : ?>
			<section class="kwc-detail-section">
				<h4><?php echo esc_html( $heading ); ?></h4>
				<dl>
					<?php foreach ( $group as $field => $label ) : ?>
						<dt><?php echo esc_html( $label ); ?></dt>
						<dd><?php $detail_value( (string) ( $lead[$field] ?? '' ), $label, $reasons[$field] ?? $historical ); ?></dd>
					<?php endforeach; ?>
				</dl>
			</section>
		<?php endforeach; ?>
		<?php foreach ( array( 'first_campaign_data' => __( 'First advertising campaign', 'kommo-whatsapp-conversions' ), 'last_campaign_data' => __( 'Last advertising campaign', 'kommo-whatsapp-conversions' ) ) as $field => $heading ) : ?>
			<section class="kwc-detail-section">
				<h4><?php echo esc_html( $heading ); ?></h4>
				<?php if ( empty( $lead[$field] ) ) : ?>
					<p class="kwc-no-data"><?php echo esc_html( $campaign_reason( 'first_campaign_data' === $field ? 'first_campaign' : 'last_campaign' ) ); ?></p>
				<?php else : ?>
					<dl>
						<?php foreach ( $campaign_fields as $key => $label ) : ?>
							<dt><?php echo esc_html( $label ); ?></dt>
							<dd><?php $detail_value( (string) ( $lead[$field][$key] ?? '' ), $label, $campaign_field_reasons[$key] ?? __( 'The campaign tag was not provided or saved during the visit.', 'kommo-whatsapp-conversions' ) ); ?></dd>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>
</article>
