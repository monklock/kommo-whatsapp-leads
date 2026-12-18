<?php
/**
 * Detail card for an exact code match.
 *
 * @var array $search_lead Matched intent.
 */

defined( 'ABSPATH' ) || exit;

$lead = $search_lead;
$fields = array(
	'created_at_display' => __( 'Дата клика', 'kommo-whatsapp-conversions' ),
	'converted_at_display' => __( 'Дата конверсии', 'kommo-whatsapp-conversions' ),
	'expires_at_display' => __( 'Срок подтверждения', 'kommo-whatsapp-conversions' ),
	'source' => __( 'Кнопка', 'kommo-whatsapp-conversions' ),
	'source_url' => __( 'Страница клика', 'kommo-whatsapp-conversions' ),
	'landing_path' => __( 'Первая страница посещения', 'kommo-whatsapp-conversions' ),
	'entry_referrer' => __( 'Внешний источник входа', 'kommo-whatsapp-conversions' ),
	'device_type' => __( 'Устройство', 'kommo-whatsapp-conversions' ),
	'browser' => __( 'Браузер', 'kommo-whatsapp-conversions' ),
	'os' => __( 'Операционная система', 'kommo-whatsapp-conversions' ),
);
$tracking = array(
	'gclid' => 'GCLID',
	'gbraid' => 'gbraid',
	'wbraid' => 'wbraid',
	'ga_client_id' => 'GA4 Client ID',
	'ga_session_id' => 'GA4 Session ID',
	'channel_origin' => __( 'Канал Kommo', 'kommo-whatsapp-conversions' ),
	'provider_message_id' => __( 'ID сообщения Kommo', 'kommo-whatsapp-conversions' ),
	'sender_hash' => __( 'Хеш отправителя', 'kommo-whatsapp-conversions' ),
	'ga4_sent_at_display' => __( 'Время отправки в GA4', 'kommo-whatsapp-conversions' ),
);
$campaign_fields = array(
	'captured_at_display' => __( 'Время входа', 'kommo-whatsapp-conversions' ),
	'landing_path' => __( 'Посадочная страница', 'kommo-whatsapp-conversions' ),
	'referrer' => __( 'Источник входа', 'kommo-whatsapp-conversions' ),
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
?>
<article class="kwc-detail" aria-labelledby="kwc-detail-title">
	<div class="kwc-detail-header">
		<div>
			<p class="kwc-muted"><?php echo esc_html( sprintf( __( 'Обращение по коду · ID %s', 'kommo-whatsapp-conversions' ), $lead['id'] ) ); ?></p>
			<h3 id="kwc-detail-title"><?php $copy( $lead['code'], __( 'код обращения', 'kommo-whatsapp-conversions' ) ); ?></h3>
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
				<label for="kwc-lead-quality"><?php esc_html_e( 'Оценка обращения', 'kommo-whatsapp-conversions' ); ?>
					<select id="kwc-lead-quality" name="lead_quality">
						<?php foreach ( array( 'qualified', 'irrelevant', 'unchecked' ) as $quality ) : ?>
							<option value="<?php echo esc_attr( $quality ); ?>" <?php selected( $lead['quality'], $quality ); ?>><?php echo esc_html( $quality_labels[$quality] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<button class="button button-primary kwc-primary" type="submit"><?php esc_html_e( 'Сохранить', 'kommo-whatsapp-conversions' ); ?></button>
			</form>
		<?php endif; ?>
		<button class="button kwc-danger" type="submit" form="kwc-delete-form" name="delete_id" value="<?php echo esc_attr( (string) $lead['id'] ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span><?php esc_html_e( 'Удалить запись', 'kommo-whatsapp-conversions' ); ?></button>
	</div>
	<div class="kwc-detail-grid">
		<?php foreach ( array( __( 'Данные клика', 'kommo-whatsapp-conversions' ) => $fields, __( 'Рекламные идентификаторы и отправка', 'kommo-whatsapp-conversions' ) => $tracking ) as $heading => $group ) : ?>
			<section class="kwc-detail-section">
				<h4><?php echo esc_html( $heading ); ?></h4>
				<dl>
					<?php foreach ( $group as $field => $label ) : ?>
						<dt><?php echo esc_html( $label ); ?></dt>
						<dd><?php $copy( (string) ( $lead[$field] ?? '' ), $label ); ?></dd>
					<?php endforeach; ?>
				</dl>
			</section>
		<?php endforeach; ?>
		<?php foreach ( array( 'first_campaign_data' => __( 'Первая рекламная кампания', 'kommo-whatsapp-conversions' ), 'last_campaign_data' => __( 'Последняя рекламная кампания', 'kommo-whatsapp-conversions' ) ) as $field => $heading ) : ?>
			<section class="kwc-detail-section">
				<h4><?php echo esc_html( $heading ); ?></h4>
				<?php if ( empty( $lead[$field] ) ) : ?>
					<p class="kwc-no-data"><?php echo esc_html( $empty_label ); ?></p>
				<?php else : ?>
					<dl>
						<?php foreach ( $campaign_fields as $key => $label ) : ?>
							<dt><?php echo esc_html( $label ); ?></dt>
							<dd><?php $copy( (string) ( $lead[$field][$key] ?? '' ), $label ); ?></dd>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>
</article>
