<?php
/**
 * Kommo WhatsApp Leads report.
 *
 * @var array $metrics Period metrics.
 * @var array $series Daily metric series.
 * @var array $leads Filtered page of leads.
 * @var array|null $search_lead Exact code result.
 */

defined( 'ABSPATH' ) || exit;

$status_labels = array(
	'pending' => __( 'Ожидание', 'kommo-whatsapp-conversions' ),
	'converted' => __( 'Подтверждён', 'kommo-whatsapp-conversions' ),
	'expired' => __( 'Истёк', 'kommo-whatsapp-conversions' ),
);
$ga4_labels = array(
	'sent' => __( 'Отправлено', 'kommo-whatsapp-conversions' ),
	'failed' => __( 'Ошибка', 'kommo-whatsapp-conversions' ),
	'skipped' => __( 'Пропущено', 'kommo-whatsapp-conversions' ),
	'pending' => __( 'Ожидание', 'kommo-whatsapp-conversions' ),
	'na' => __( 'Не применимо', 'kommo-whatsapp-conversions' ),
);
$quality_labels = array(
	'qualified' => __( 'Целевое', 'kommo-whatsapp-conversions' ),
	'irrelevant' => __( 'Не по теме', 'kommo-whatsapp-conversions' ),
	'unchecked' => __( 'Не проверено', 'kommo-whatsapp-conversions' ),
	'na' => __( 'Не применимо', 'kommo-whatsapp-conversions' ),
);
$empty_label = __( 'Нет данных', 'kommo-whatsapp-conversions' );
$list_url = add_query_arg( $filter_args, $base_url );
$cards = array(
	array( 'intents', __( 'Клики в WhatsApp', 'kommo-whatsapp-conversions' ), 'whatsapp', 'green' ),
	array( 'converted', __( 'Подтверждённые диалоги', 'kommo-whatsapp-conversions' ), 'kommo', 'blue' ),
	array( 'unique_senders', __( 'Уникальные отправители', 'kommo-whatsapp-conversions' ), 'senders', 'purple' ),
	array( 'conversion_rate', __( 'Конверсия', 'kommo-whatsapp-conversions' ), 'conversion', 'orange' ),
	array( 'ga4_sent', __( 'События в GA4', 'kommo-whatsapp-conversions' ), 'ga4', 'sky' ),
	array( 'ga4_failed', __( 'Ошибки GA4', 'kommo-whatsapp-conversions' ), 'error', 'red' ),
);

/**
 * Render a report badge.
 */
$badge = static function ( string $value, array $labels ): void {
	printf( '<span class="kwc-badge kwc-badge--%s">%s</span>', esc_attr( isset( $labels[$value] ) ? $value : 'na' ), esc_html( $labels[$value] ?? $value ) );
};

/**
 * Render a value that can be copied to the clipboard.
 */
$copy = static function ( string $value, string $label, ?string $preview = null ): void {
	if ( '' === $value ) {
		echo '<span class="kwc-no-data">' . esc_html__( 'Нет данных', 'kommo-whatsapp-conversions' ) . '</span>';
		return;
	}
	?>
	<button type="button" class="button-link kwc-copy-value" data-kwc-copy="<?php echo esc_attr( $value ); ?>" data-kwc-copied-label="<?php echo esc_attr__( 'Скопировано', 'kommo-whatsapp-conversions' ); ?>" title="<?php echo esc_attr( $value ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Копировать %s', 'kommo-whatsapp-conversions' ), $label ) ); ?>"><?php echo esc_html( $preview ?? $value ); ?></button>
	<?php
};
?>
<div class="wrap kwc-report">
	<?php require KWC_PLUGIN_DIR . 'admin/partials/kwc-admin-icons.php'; ?>
	<h1 class="screen-reader-text">Kommo WhatsApp Leads</h1>
	<header class="kwc-header">
		<div class="kwc-brand">
			<div class="kwc-brand-icon"><svg class="kwc-icon" aria-hidden="true" focusable="false"><use href="#kwc-icon-whatsapp"/></svg></div>
			<div>
				<div class="kwc-title">Kommo WhatsApp Leads</div>
				<p><?php esc_html_e( 'Отслеживание лидов с WhatsApp в Kommo и Google Analytics 4', 'kommo-whatsapp-conversions' ); ?></p>
			</div>
		</div>
	</header>
	<?php if ( ! $schema_ready ) : ?>
		<div class="notice notice-error inline"><p><?php esc_html_e( 'Обновление структуры базы не завершено. Сообщите администратору сайта. Отчёт продолжает показывать доступные данные.', 'kommo-whatsapp-conversions' ); ?></p></div>
	<?php endif; ?>
	<?php if ( ! empty( $statistics_errors ) ) : ?>
		<div class="notice notice-error inline">
			<p><?php esc_html_e( 'При расчёте статистики произошла ошибка базы данных. Доступные показатели восстановлены отдельными запросами.', 'kommo-whatsapp-conversions' ); ?></p>
			<?php foreach ( $statistics_errors as $statistics_error ) : ?><p><?php echo esc_html( $statistics_error ); ?></p><?php endforeach; ?>
		</div>
	<?php endif; ?>
	<section class="kwc-metrics" aria-label="<?php esc_attr_e( 'Показатели за выбранный период', 'kommo-whatsapp-conversions' ); ?>">
		<?php foreach ( $cards as list( $key, $label, $icon, $color ) ) : ?>
			<article class="kwc-metric kwc-tone--<?php echo esc_attr( $color ); ?>">
				<div class="kwc-metric-icon"><svg class="kwc-icon" aria-hidden="true" focusable="false"><use href="#kwc-icon-<?php echo esc_attr( $icon ); ?>"/></svg></div>
				<div class="kwc-metric-content">
					<strong class="kwc-metric-number"><?php echo isset( $metrics[$key] ) ? esc_html( number_format_i18n( $metrics[$key], 'conversion_rate' === $key ? 2 : 0 ) . ( 'conversion_rate' === $key ? '%' : '' ) ) : '—'; ?></strong>
					<div class="kwc-metric-label"><?php echo esc_html( $label ); ?></div>
					<?php if ( ! empty( $series[$key] ) ) : ?>
						<canvas class="kwc-sparkline" data-kwc-series="<?php echo esc_attr( wp_json_encode( array_values( $series[$key] ) ) ); ?>" data-kwc-chart="<?php echo 'ga4_sent' === $key ? 'bars' : 'line'; ?>" role="img" aria-label="<?php echo esc_attr( sprintf( __( '%s — динамика за последние 30 дней периода', 'kommo-whatsapp-conversions' ), $label ) ); ?>"></canvas>
					<?php endif; ?>
				</div>
			</article>
		<?php endforeach; ?>
	</section>
	<section class="kwc-quality-summary" aria-label="<?php esc_attr_e( 'Оценка подтверждённых обращений', 'kommo-whatsapp-conversions' ); ?>">
		<h2><?php esc_html_e( 'Качество обращений', 'kommo-whatsapp-conversions' ); ?></h2>
		<?php foreach ( array( 'qualified', 'irrelevant', 'unchecked' ) as $quality ) : ?>
			<div class="kwc-quality-item"><?php $badge( $quality, $quality_labels ); ?><strong><?php echo isset( $metrics[$quality] ) ? esc_html( number_format_i18n( $metrics[$quality] ) ) : '—'; ?></strong></div>
		<?php endforeach; ?>
	</section>
	<section class="kwc-panel kwc-search-panel" aria-label="<?php esc_attr_e( 'Поиск по коду WhatsApp', 'kommo-whatsapp-conversions' ); ?>">
		<div class="kwc-search-heading">
			<h2><?php esc_html_e( 'Найти обращение по коду', 'kommo-whatsapp-conversions' ); ?></h2>
			<div class="kwc-search-controls">
				<form class="kwc-search" method="get" action="<?php echo esc_url( $base_url ); ?>">
					<?php foreach ( $filter_args as $name => $value ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
					<?php endforeach; ?>
					<label for="kwc-code" class="screen-reader-text"><?php esc_html_e( 'Код из WhatsApp', 'kommo-whatsapp-conversions' ); ?></label>
					<div class="kwc-search-input">
						<span class="dashicons dashicons-search" aria-hidden="true"></span>
						<input id="kwc-code" type="search" name="code" maxlength="24" autocomplete="off" spellcheck="false" placeholder="A7B2C9D1" value="<?php echo esc_attr( $code_query ); ?>">
					</div>
					<button type="submit" class="button button-primary kwc-primary"><?php esc_html_e( 'Найти', 'kommo-whatsapp-conversions' ); ?></button>
					<?php if ( '' !== $code_query ) : ?><a class="button kwc-secondary" href="<?php echo esc_url( $list_url ); ?>"><?php esc_html_e( 'Очистить', 'kommo-whatsapp-conversions' ); ?></a><?php endif; ?>
				</form>
				<form id="kwc-filters" class="kwc-period" method="get" action="<?php echo esc_url( $base_url ); ?>" aria-label="<?php esc_attr_e( 'Фильтры обращений', 'kommo-whatsapp-conversions' ); ?>">
					<input type="hidden" name="page" value="kommo-whatsapp-leads">
					<input type="hidden" name="sort" value="<?php echo esc_attr( $filter_args['sort'] ); ?>">
					<input type="hidden" name="direction" value="<?php echo esc_attr( $filter_args['direction'] ); ?>">
					<label for="kwc-date-from"><?php esc_html_e( 'Дата клика с', 'kommo-whatsapp-conversions' ); ?><input id="kwc-date-from" type="date" name="date_from" value="<?php echo esc_attr( (string) $date_from ); ?>"></label>
					<label for="kwc-date-to"><?php esc_html_e( 'Дата клика по', 'kommo-whatsapp-conversions' ); ?><input id="kwc-date-to" type="date" name="date_to" value="<?php echo esc_attr( (string) $date_to ); ?>"></label>
					<label for="kwc-status"><?php esc_html_e( 'Статус', 'kommo-whatsapp-conversions' ); ?>
						<select id="kwc-status" name="status">
							<option value="all" <?php selected( $status_filter, 'all' ); ?>><?php esc_html_e( 'Все', 'kommo-whatsapp-conversions' ); ?></option>
							<option value="converted" <?php selected( $status_filter, 'converted' ); ?>><?php esc_html_e( 'Подтверждённые', 'kommo-whatsapp-conversions' ); ?></option>
						</select>
					</label>
					<label for="kwc-quality"><?php esc_html_e( 'Качество', 'kommo-whatsapp-conversions' ); ?>
						<select id="kwc-quality" name="quality" <?php disabled( ! $schema_ready ); ?>>
							<option value="all" <?php selected( $quality_filter, 'all' ); ?>><?php esc_html_e( 'Все', 'kommo-whatsapp-conversions' ); ?></option>
							<?php foreach ( array( 'qualified', 'irrelevant', 'unchecked' ) as $quality ) : ?>
								<option value="<?php echo esc_attr( $quality ); ?>" <?php selected( $quality_filter, $quality ); ?>><?php echo esc_html( $quality_labels[$quality] ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<button class="button button-primary kwc-primary" type="submit"><?php esc_html_e( 'Фильтр', 'kommo-whatsapp-conversions' ); ?></button>
				</form>
			</div>
		</div>
		<?php if ( 'invalid' === $search_error ) : ?>
			<p class="kwc-search-message kwc-search-message--error" role="alert"><?php esc_html_e( 'Введите восемь латинских букв или цифр из сообщения WhatsApp.', 'kommo-whatsapp-conversions' ); ?></p>
		<?php elseif ( 'missing' === $search_error ) : ?>
			<p class="kwc-search-message" role="status"><?php esc_html_e( 'Обращение с таким кодом не найдено.', 'kommo-whatsapp-conversions' ); ?></p>
		<?php endif; ?>
		<?php
		$notices = array(
			'saved' => __( 'Оценка сохранена.', 'kommo-whatsapp-conversions' ),
			'conflict' => __( 'Запись была изменена. Проверьте текущую оценку и повторите действие.', 'kommo-whatsapp-conversions' ),
			'invalid' => __( 'Не удалось сохранить оценку.', 'kommo-whatsapp-conversions' ),
		);
		if ( isset( $notices[$quality_notice] ) ) :
			?>
			<p class="kwc-search-message <?php echo 'saved' === $quality_notice ? 'kwc-search-message--success' : 'kwc-search-message--error'; ?>" role="status"><?php echo esc_html( $notices[$quality_notice] ); ?></p>
		<?php endif; ?>
		<?php if ( $search_lead ) : ?>
			<?php require KWC_PLUGIN_DIR . 'admin/partials/kwc-lead-details.php'; ?>
		<?php endif; ?>
	</section>
	<section class="kwc-panel kwc-list">
		<div class="kwc-list-heading">
			<div>
				<h2><?php esc_html_e( 'Обращения', 'kommo-whatsapp-conversions' ); ?></h2>
				<p class="kwc-muted"><?php echo esc_html( sprintf( __( 'Найдено: %s', 'kommo-whatsapp-conversions' ), number_format_i18n( $total ) ) ); ?> · <?php esc_html_e( 'Время Буэнос-Айреса', 'kommo-whatsapp-conversions' ); ?></p>
			</div>
			<div class="kwc-list-tools">
				<form id="kwc-delete-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
					data-confirm-single="<?php esc_attr_e( 'Удалить запись ID %s? Действие необратимо. Уже отправленные события GA4 сохранятся.', 'kommo-whatsapp-conversions' ); ?>"
					data-confirm-bulk="<?php esc_attr_e( 'Удалить выбранные записи (%d)? Действие необратимо. Уже отправленные события GA4 сохранятся.', 'kommo-whatsapp-conversions' ); ?>">
					<input type="hidden" name="action" value="kwc_delete_leads">
					<input type="hidden" name="delete_confirmed" value="0">
					<input type="hidden" name="code" value="<?php echo esc_attr( $code_query ); ?>">
					<?php foreach ( $filter_args as $name => $value ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>">
					<?php endforeach; ?>
					<?php wp_nonce_field( 'kwc_delete_leads' ); ?>
					<button class="button kwc-danger" id="kwc-delete-selected" type="submit" name="delete_selected" value="1" disabled>
						<span class="dashicons dashicons-trash" aria-hidden="true"></span><?php esc_html_e( 'Удалить выбранные', 'kommo-whatsapp-conversions' ); ?> <span id="kwc-selected-count" aria-live="polite">(0)</span>
					</button>
				</form>
				<a class="button kwc-export" href="<?php echo esc_url( $csv_url ); ?>"><span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e( 'CSV', 'kommo-whatsapp-conversions' ); ?></a>
			</div>
		</div>
		<?php if ( 'deleted' === ( $delete_notice ?? '' ) ) : ?>
			<p class="kwc-search-message kwc-search-message--success" role="status"><?php echo esc_html( sprintf( __( 'Удалено записей — %d.', 'kommo-whatsapp-conversions' ), $deleted_count ) ); ?></p>
		<?php elseif ( in_array( $delete_notice ?? '', array( 'invalid', 'error' ), true ) ) : ?>
			<p class="kwc-search-message kwc-search-message--error" role="alert"><?php echo esc_html( 'error' === $delete_notice ? __( 'Не удалось удалить записи.', 'kommo-whatsapp-conversions' ) : __( 'Удаление требует подтверждения и выбора записей.', 'kommo-whatsapp-conversions' ) ); ?></p>
		<?php endif; ?>
		<div class="kwc-table-scroll" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Таблица обращений', 'kommo-whatsapp-conversions' ); ?>">
			<table class="kwc-table">
				<thead><tr>
					<th scope="col" class="kwc-select-cell"><input id="kwc-select-all" type="checkbox" aria-label="<?php esc_attr_e( 'Выбрать все записи на странице', 'kommo-whatsapp-conversions' ); ?>" <?php disabled( empty( $leads ) ); ?>></th>
					<?php
					$headings = array(
						'id'             => 'ID',
						'code'           => __( 'Код', 'kommo-whatsapp-conversions' ),
						'created_at'     => __( 'Дата клика', 'kommo-whatsapp-conversions' ),
						'converted_at'   => __( 'Конверсия', 'kommo-whatsapp-conversions' ),
						'status'         => __( 'Статус', 'kommo-whatsapp-conversions' ),
						'source'         => __( 'Кнопка', 'kommo-whatsapp-conversions' ),
						'source_url'     => __( 'Страница', 'kommo-whatsapp-conversions' ),
						'ad_id'          => 'Ad ID',
						'channel_origin' => __( 'Канал', 'kommo-whatsapp-conversions' ),
						'ga4_status'     => 'GA4',
						'lead_quality'   => __( 'Качество', 'kommo-whatsapp-conversions' ),
					);
					$sortable = array( 'created_at', 'converted_at', 'status', 'channel_origin', 'ga4_status', 'lead_quality' );
					foreach ( $headings as $column => $heading ) :
						if ( ! in_array( $column, $sortable, true ) ) : ?>
							<th scope="col"><?php echo esc_html( $heading ); ?></th>
						<?php else :
							$active = $filter_args['sort'] === $column;
							$ascending = 'asc' === $filter_args['direction'];
							$next = $active ? ( $ascending ? 'desc' : 'asc' ) : ( in_array( $column, array( 'created_at', 'converted_at' ), true ) ? 'desc' : 'asc' );
							$sort_url = add_query_arg( array( 'sort' => $column, 'direction' => $next, 'paged' => 1, 'code' => $code_query ), $list_url );
							$sort_label = sprintf( __( '%1$s — сортировать по %2$s', 'kommo-whatsapp-conversions' ), $heading, 'asc' === $next ? __( 'возрастанию', 'kommo-whatsapp-conversions' ) : __( 'убыванию', 'kommo-whatsapp-conversions' ) );
							?>
							<th scope="col"<?php if ( $active ) : ?> aria-sort="<?php echo $ascending ? 'ascending' : 'descending'; ?>"<?php endif; ?>>
								<a class="kwc-sort-link<?php echo $active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $sort_url ); ?>" aria-label="<?php echo esc_attr( $sort_label ); ?>" title="<?php echo esc_attr( $sort_label ); ?>">
									<?php echo esc_html( $heading ); ?><span class="kwc-sort-indicator" aria-hidden="true"><?php echo $active ? ( $ascending ? '↑' : '↓' ) : '↕'; ?></span>
								</a>
							</th>
						<?php endif; ?>
					<?php endforeach; ?>
					<th scope="col"><?php esc_html_e( 'Действия', 'kommo-whatsapp-conversions' ); ?></th>
				</tr></thead>
				<tbody>
					<?php if ( empty( $leads ) ) : ?><tr><td colspan="13" class="kwc-empty"><?php esc_html_e( 'Нет обращений за выбранный период.', 'kommo-whatsapp-conversions' ); ?></td></tr><?php endif; ?>
					<?php foreach ( $leads as $lead ) : ?>
						<tr>
							<td class="kwc-select-cell"><input type="checkbox" name="delete_ids[]" value="<?php echo esc_attr( (string) $lead['id'] ); ?>" form="kwc-delete-form" aria-label="<?php echo esc_attr( sprintf( __( 'Выбрать запись ID %s', 'kommo-whatsapp-conversions' ), $lead['id'] ) ); ?>"></td>
							<td class="kwc-id-cell"><?php echo esc_html( (string) $lead['id'] ); ?></td>
							<td><a class="kwc-code-link" href="<?php echo esc_url( add_query_arg( 'code', $lead['code'], $list_url ) ); ?>"><?php echo esc_html( $lead['code'] ); ?></a></td>
							<td class="kwc-date-cell"><?php $copy( (string) $lead['created_at_display'], __( 'дату клика', 'kommo-whatsapp-conversions' ) ); ?></td>
							<td class="kwc-date-cell"><?php if ( ! empty( $lead['converted_at_display'] ) ) : ?><span class="kwc-conversion-date"><?php $copy( $lead['converted_at_display'], __( 'дату конверсии', 'kommo-whatsapp-conversions' ) ); ?></span><?php else : ?><span class="kwc-muted">—</span><?php endif; ?></td>
							<td><?php $badge( (string) $lead['status'], $status_labels ); ?></td>
							<td><?php echo esc_html( $lead['source'] ?: $empty_label ); ?></td>
							<td class="kwc-source-cell"><?php echo esc_html( $lead['source_url'] ?: $empty_label ); ?></td>
							<td class="kwc-ad-cell"><?php
								foreach ( array( 'gclid', 'gbraid', 'wbraid' ) as $ad_key ) {
									if ( ! empty( $lead[$ad_key] ) ) {
										echo '<span class="kwc-ad-label">' . esc_html( strtoupper( $ad_key ) ) . '</span>';
										$ad_value = (string) $lead[$ad_key];
										$copy( $ad_value, strtoupper( $ad_key ), substr( $ad_value, 0, 8 ) . ( strlen( $ad_value ) > 8 ? '…' : '' ) );
										break;
									}
								}
								if ( empty( $lead['gclid'] ) && empty( $lead['gbraid'] ) && empty( $lead['wbraid'] ) ) {
									echo '<span class="kwc-muted">—</span>';
								}
							?></td>
							<td><?php echo esc_html( $lead['channel_origin'] ?: '—' ); ?></td>
							<td><?php $badge( $lead['ga4_display_status'], $ga4_labels ); ?></td>
							<td><?php $badge( $lead['quality'], $quality_labels ); ?></td>
							<td><button class="button-link kwc-delete-row" type="submit" form="kwc-delete-form" name="delete_id" value="<?php echo esc_attr( (string) $lead['id'] ); ?>" title="<?php esc_attr_e( 'Удалить запись', 'kommo-whatsapp-conversions' ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Удалить запись ID %s', 'kommo-whatsapp-conversions' ), $lead['id'] ) ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php if ( $total_pages > 1 ) : ?>
			<nav class="kwc-pagination" aria-label="<?php esc_attr_e( 'Страницы отчёта', 'kommo-whatsapp-conversions' ); ?>">
				<span class="kwc-muted"><?php echo esc_html( sprintf( __( 'Страница %1$s из %2$s', 'kommo-whatsapp-conversions' ), number_format_i18n( $page_num ), number_format_i18n( $total_pages ) ) ); ?></span>
				<div class="kwc-page-links">
					<?php
					$pages = array_unique( array_merge( array( 1 ), range( max( 1, $page_num - 2 ), min( $total_pages, $page_num + 2 ) ), array( $total_pages ) ) );
					$previous = 0;
					foreach ( $pages as $page ) :
						if ( $previous && $page - $previous > 1 ) {
							echo '<span class="kwc-page-dots">…</span>';
						}
						$previous = $page;
						if ( $page === $page_num ) :
							?>
							<span class="kwc-page-link is-current" aria-current="page"><?php echo esc_html( $page ); ?></span>
						<?php else : ?>
							<a class="kwc-page-link" href="<?php echo esc_url( add_query_arg( array( 'paged' => $page, 'code' => $code_query ), $list_url ) ); ?>"><?php echo esc_html( $page ); ?></a>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			</nav>
		<?php endif; ?>
	</section>
	<div id="kwc-copy-announcement" class="screen-reader-text" aria-live="polite"></div>
</div>
