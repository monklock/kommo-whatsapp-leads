<?php
/**
 * Administration of the lead report.
 */

defined( 'ABSPATH' ) || exit;

class KWC_Admin {

	private function woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' );
	}

	private function capability(): string {
		return $this->woocommerce_active() ? 'manage_woocommerce' : 'manage_options';
	}

	private function base_url(): string {
		return admin_url( $this->woocommerce_active() ? 'admin.php' : 'tools.php' );
	}

	private function check_access(): void {
		if ( ! current_user_can( $this->capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to view this report.', 'kommo-whatsapp-conversions' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Register the report under WooCommerce or Tools.
	 */
	public function add_menu(): void {
		add_submenu_page(
			$this->woocommerce_active() ? 'woocommerce' : 'tools.php',
			__( 'Kommo WhatsApp Leads', 'kommo-whatsapp-conversions' ),
			__( 'Kommo WhatsApp Leads', 'kommo-whatsapp-conversions' ),
			$this->capability(),
			'kommo-whatsapp-leads',
			array( $this, 'render_page' )
		);
	}

	public function render_page(): void {
		$this->check_access();
		wp_enqueue_style( 'kwc-admin-report', plugins_url( 'admin/css/kwc-admin.css', KWC_PLUGIN_FILE ), array( 'dashicons' ), KWC_VERSION );
		wp_enqueue_script( 'kwc-admin-report', plugins_url( 'admin/js/kwc-admin.js', KWC_PLUGIN_FILE ), array(), KWC_VERSION, true );

		$report         = new KWC_Report( $_GET );
		$filter_args    = $report->filter_args();
		$schema_ready   = $report->schema_ready();
		$date_from      = $filter_args['date_from'];
		$date_to        = $filter_args['date_to'];
		$status_filter  = $filter_args['status'];
		$quality_filter = $filter_args['quality'];
		$metrics        = $report->metrics();
		$series         = $report->series();
		$statistics_errors = $report->statistics_errors();

		$page_result          = $report->page();
		$leads                = $page_result['leads'];
		$total                = $page_result['total'];
		$total_pages          = $page_result['total_pages'];
		$page_num             = $page_result['page_num'];
		$filter_args['paged'] = $page_num;

		$code_query   = KWC_Report::read_value( $_GET, 'code' );
		$search       = $report->search( $code_query );
		$search_lead  = $search['lead'];
		$search_error = $search['error'];
		$base_url     = $this->base_url();
		$csv_url      = add_query_arg(
			array_merge( $filter_args, array( 'action' => 'kwc_export_csv', '_wpnonce' => wp_create_nonce( 'kwc_export_csv' ) ) ),
			admin_url( 'admin-post.php' )
		);
		$quality_notice = KWC_Report::read_value( $_GET, 'quality_notice' );
		if ( ! in_array( $quality_notice, array( 'saved', 'conflict', 'invalid' ), true ) ) {
			$quality_notice = '';
		}
		$delete_notice = KWC_Report::read_value( $_GET, 'delete_notice' );
		$deleted_count = min( KWC_Report::PAGE_SIZE, max( 0, (int) KWC_Report::read_value( $_GET, 'deleted_count' ) ) );

		require KWC_PLUGIN_DIR . 'admin/partials/kwc-admin-display.php';
	}

	/**
	 * Permanently remove explicitly selected intent IDs after confirmation.
	 */
	public function delete_leads(): void {
		global $wpdb;
		$this->check_access();
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Invalid request.', 'kommo-whatsapp-conversions' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'kwc_delete_leads' );

		$notice = 'invalid';
		$count = 0;
		$ids = $this->read_delete_ids();
		if ( '1' === KWC_Report::read_value( $_POST, 'delete_confirmed' ) && $ids ) {
			$table = $wpdb->prefix . 'kwc_intents';
			$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", $ids ) );
			if ( false === $deleted ) {
				$notice = 'error';
			} else {
				$notice = 'deleted';
				$count = (int) $deleted;
			}
		}

		$report = new KWC_Report( $_POST );
		$args = $report->filter_args();
		$args['code'] = rawurlencode( KWC_Report::read_value( $_POST, 'code' ) );
		$args['delete_notice'] = $notice;
		$args['deleted_count'] = $count;
		wp_safe_redirect( add_query_arg( $args, $this->base_url() ) );
		exit;
	}

	/** @return int[] Validated IDs from a single row or the selected page. */
	private function read_delete_ids(): array {
		if ( isset( $_POST['delete_id'] ) ) {
			$values = array( $_POST['delete_id'] );
		} elseif ( '1' === KWC_Report::read_value( $_POST, 'delete_selected' ) ) {
			$values = $_POST['delete_ids'] ?? array();
		} else {
			return array();
		}
		if ( ! is_array( $values ) || count( $values ) > KWC_Report::PAGE_SIZE ) {
			return array();
		}
		$ids = array();
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) || ! ctype_digit( $value ) ) {
				return array();
			}
			$id = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
			if ( false === $id ) {
				return array();
			}
			$ids[] = $id;
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Save a confirmed lead's classification with an optimistic state check.
	 */
	public function update_quality(): void {
		global $wpdb;
		$this->check_access();
		check_admin_referer( 'kwc_update_quality' );
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( 'Invalid request.', 'kommo-whatsapp-conversions' ), '', array( 'response' => 405 ) );
		}

		$id_value = KWC_Report::read_value( $_POST, 'lead_id' );
		$lead_id  = ctype_digit( $id_value ) ? (int) $id_value : 0;
		$quality  = KWC_Report::read_value( $_POST, 'lead_quality' );
		$previous = KWC_Report::read_value( $_POST, 'previous_quality' );
		$allowed  = array( 'qualified', 'irrelevant', 'unchecked' );
		$notice   = 'invalid';

		if ( KWC_Activator::schema_ready() && $lead_id > 0 && in_array( $quality, $allowed, true ) && in_array( $previous, $allowed, true ) ) {
			$table = $wpdb->prefix . 'kwc_intents';
			$new_value = 'unchecked' === $quality ? null : $quality;
			$old_value = 'unchecked' === $previous ? null : $previous;
			// WordPress uses IS NULL for a null WHERE value.
			$changed = $wpdb->update(
				$table,
				array( 'lead_quality' => $new_value ),
				array( 'id' => $lead_id, 'status' => 'converted', 'lead_quality' => $old_value ),
				array( '%s' ),
				array( '%d', '%s', '%s' )
			);
			$notice = false === $changed ? 'invalid' : 'conflict';
			if ( 1 === $changed ) {
				$notice = 'saved';
			} elseif ( 0 === $changed && $quality === $previous ) {
				$row = $wpdb->get_row( $wpdb->prepare( "SELECT status, lead_quality FROM {$table} WHERE id = %d", $lead_id ), ARRAY_A );
				if ( is_array( $row ) && 'converted' === $row['status'] && $row['lead_quality'] === $new_value ) {
					$notice = 'saved';
				}
			}
		}

		$report = new KWC_Report( $_POST );
		$args   = $report->filter_args();
		$args['code'] = rawurlencode( KWC_Report::read_value( $_POST, 'code' ) );
		$args['quality_notice'] = $notice;
		wp_safe_redirect( add_query_arg( $args, $this->base_url() ) );
		exit;
	}

	/**
	 * Export the filtered cohort as a streamed CSV attachment.
	 */
	public function export_csv(): void {
		$this->check_access();
		check_admin_referer( 'kwc_export_csv' );
		$report = new KWC_Report( $_GET );
		$output = fopen( 'php://output', 'wb' );
		if ( false === $output ) {
			wp_die( esc_html__( 'Unable to open the CSV output.', 'kommo-whatsapp-conversions' ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="kommo-whatsapp-leads.csv"' );
		KWC_CSV::stream( $report, $output );
		fclose( $output );
		exit;
	}
}
