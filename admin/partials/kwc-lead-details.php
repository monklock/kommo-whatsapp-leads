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

$context = json_decode( (string) ( $lead['capture_context'] ?? '' ), true, 4 );
$context = is_array( $context ) ? $context : array();
$historical = __( 'Причина отсутствия данных не зафиксирована при записи клика.', 'kommo-whatsapp-conversions' );
$marketing_reason = '';
if ( 'denied' === ( $context['marketing'] ?? '' ) ) {
	$marketing_reason = __( 'При клике не было согласия на маркетинговые cookies.', 'kommo-whatsapp-conversions' );
} elseif ( 'partial' === ( $context['storage'] ?? '' ) ) {
	$marketing_reason = __( 'Расширенные данные не удалось сохранить при клике.', 'kommo-whatsapp-conversions' );
} elseif ( ! $context ) {
	$marketing_reason = $historical;
}

$entry_reason = $marketing_reason ?: ( 'invalid' === ( $context['entry'] ?? '' )
	? __( 'Сведения о первом входе не прошли проверку.', 'kommo-whatsapp-conversions' )
	: __( 'Сведения о первом входе недоступны при клике.', 'kommo-whatsapp-conversions' ) );
$referrer_reason = $marketing_reason ?: ( 'received' === ( $context['entry'] ?? '' ) || ! empty( $lead['landing_path'] )
	? __( 'Внешний источник входа не передан или не сохранён.', 'kommo-whatsapp-conversions' )
	: $entry_reason );

$device_reason = static function ( string $field ) use ( $context, $historical ): string {
	if ( ! isset( $context['user_agent'] ) ) {
		return $historical;
	}
	if ( 'missing' === $context['user_agent'] ) {
		return __( 'Заголовок User-Agent не получен при клике.', 'kommo-whatsapp-conversions' );
	}
	if ( 'partial' === ( $context['storage'] ?? '' ) ) {
		return __( 'Часть технических данных не удалось определить или сохранить при клике.', 'kommo-whatsapp-conversions' );
	}
	$reasons = array(
		'device_type' => __( 'Не удалось определить устройство по User-Agent.', 'kommo-whatsapp-conversions' ),
		'browser'     => __( 'Не удалось определить браузер по User-Agent.', 'kommo-whatsapp-conversions' ),
		'os'          => __( 'Не удалось определить ОС по User-Agent.', 'kommo-whatsapp-conversions' ),
	);
	return $reasons[$field];
};

$confirmation_reason = 'expired' === $lead['status']
	? __( 'Срок подтверждения истёк, сообщение с кодом не подтверждено.', 'kommo-whatsapp-conversions' )
	: __( 'Сообщение с кодом ещё не подтверждено в Kommo.', 'kommo-whatsapp-conversions' );
$converted_missing = __( 'Данные отсутствуют в сохранённой записи подтверждения.', 'kommo-whatsapp-conversions' );
$kommo_reason = 'converted' === $lead['status'] ? $converted_missing : $confirmation_reason;

$ga4_reason = $confirmation_reason;
if ( 'converted' === $lead['status'] ) {
	$sending_reasons = array(
		'pending' => __( 'Событие ожидает отправки в GA4.', 'kommo-whatsapp-conversions' ),
		'failed'  => __( 'При отправке события в GA4 произошла ошибка.', 'kommo-whatsapp-conversions' ),
		'skipped' => __( 'Отправка пропущена из-за отсутствия GA4 Client ID.', 'kommo-whatsapp-conversions' ),
		'sent'    => __( 'Время отправки отсутствует в сохранённой записи.', 'kommo-whatsapp-conversions' ),
	);
	$ga4_reason = $sending_reasons[ $lead['ga4_status'] ?? '' ] ?? $historical;
}

$ad_id_reason = __( 'Идентификатор не получен из URL или cookies при клике.', 'kommo-whatsapp-conversions' );
$reasons = array(
	'created_at_display'   => $historical,
	'converted_at_display' => $kommo_reason,
	'expires_at_display'   => $historical,
	'source'               => __( 'Источник клика не сохранился в записи.', 'kommo-whatsapp-conversions' ),
	'source_url'           => __( 'Адрес страницы сайта не получен из Referer.', 'kommo-whatsapp-conversions' ),
	'landing_path'         => $entry_reason,
	'entry_referrer'       => $referrer_reason,
	'device_type'          => $device_reason( 'device_type' ),
	'browser'              => $device_reason( 'browser' ),
	'os'                   => $device_reason( 'os' ),
	'gclid'                => $ad_id_reason,
	'gbraid'               => $ad_id_reason,
	'wbraid'               => $ad_id_reason,
	'ga_client_id'         => __( 'GA4 Client ID не получен из cookies при клике.', 'kommo-whatsapp-conversions' ),
	'ga_session_id'        => __( 'GA4 Session ID не сохранён при клике.', 'kommo-whatsapp-conversions' ),
	'channel_origin'       => 'converted' === $lead['status'] ? __( 'Канал не передан или не сохранён при подтверждении Kommo.', 'kommo-whatsapp-conversions' ) : $confirmation_reason,
	'provider_message_id' => $kommo_reason,
	'sender_hash'          => $kommo_reason,
	'ga4_sent_at_display'  => $ga4_reason,
);

$campaign_reason = static function ( string $campaign ) use ( $context, $marketing_reason ): string {
	if ( $marketing_reason ) {
		return $marketing_reason;
	}
	if ( 'invalid' === ( $context[$campaign] ?? '' ) ) {
		return __( 'Полученные рекламные метки не прошли проверку или устарели.', 'kommo-whatsapp-conversions' );
	}
	return __( 'Сведения об этой рекламной кампании не получены при клике.', 'kommo-whatsapp-conversions' );
};

$campaign_field_reasons = array(
	'captured_at_display' => __( 'Время входа в сохранённой кампании недоступно.', 'kommo-whatsapp-conversions' ),
	'landing_path'        => __( 'Посадочная страница не сохранена в данных кампании.', 'kommo-whatsapp-conversions' ),
	'referrer'            => __( 'Внешний источник не передан или не сохранён при входе.', 'kommo-whatsapp-conversions' ),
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
						<dd><?php $detail_value( (string) ( $lead[$field] ?? '' ), $label, $reasons[$field] ?? $historical ); ?></dd>
					<?php endforeach; ?>
				</dl>
			</section>
		<?php endforeach; ?>
		<?php foreach ( array( 'first_campaign_data' => __( 'Первая рекламная кампания', 'kommo-whatsapp-conversions' ), 'last_campaign_data' => __( 'Последняя рекламная кампания', 'kommo-whatsapp-conversions' ) ) as $field => $heading ) : ?>
			<section class="kwc-detail-section">
				<h4><?php echo esc_html( $heading ); ?></h4>
				<?php if ( empty( $lead[$field] ) ) : ?>
					<p class="kwc-no-data"><?php echo esc_html( $campaign_reason( 'first_campaign_data' === $field ? 'first_campaign' : 'last_campaign' ) ); ?></p>
				<?php else : ?>
					<dl>
						<?php foreach ( $campaign_fields as $key => $label ) : ?>
							<dt><?php echo esc_html( $label ); ?></dt>
							<dd><?php $detail_value( (string) ( $lead[$field][$key] ?? '' ), $label, $campaign_field_reasons[$key] ?? __( 'Метка не передана или не сохранена при входе.', 'kommo-whatsapp-conversions' ) ); ?></dd>
						<?php endforeach; ?>
					</dl>
				<?php endif; ?>
			</section>
		<?php endforeach; ?>
	</div>
</article>
