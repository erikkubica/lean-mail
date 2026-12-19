<?php
/**
 * Email log list table.
 *
 * @package LeanMail
 */

namespace LeanMail;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table', false ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Lists logged emails.
 */
class Log_Table extends \WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'email',
				'plural'   => 'emails',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox">',
			'subject'    => __( 'Subject', 'lean-mail' ),
			'recipients' => __( 'To', 'lean-mail' ),
			'provider'   => __( 'Provider', 'lean-mail' ),
			'status'     => __( 'Status', 'lean-mail' ),
			'created_at' => __( 'Date', 'lean-mail' ),
		);
	}

	/**
	 * Status filter links.
	 *
	 * @return array
	 */
	protected function get_views() {
		$counts  = Log::counts();
		$current = $this->status();
		$views   = array();
		foreach ( array( '' => __( 'All', 'lean-mail' ) ) + array_fill_keys( array( 'sent', 'failed', 'skipped' ), '' ) as $status => $label ) {
			$count = '' === $status ? array_sum( $counts ) : ( isset( $counts[ $status ] ) ? (int) $counts[ $status ] : 0 );
			if ( '' !== $status && ! $count ) {
				continue;
			}
			$views[ '' === $status ? 'all' : $status ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url(
					Admin::url(
						array_filter(
							array(
								'tab'    => 'log',
								'status' => $status,
							)
						)
					)
				),
				$current === $status ? ' class="current" aria-current="page"' : '',
				esc_html( '' === $status ? $label : Log::status_label( $status ) ),
				esc_html( number_format_i18n( $count ) )
			);
		}
		return $views;
	}

	/**
	 * Requested status filter.
	 *
	 * @return string
	 */
	private function status() {
		return isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filter only.
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete', 'lean-mail' ) );
	}

	/**
	 * Loads rows.
	 */
	public function prepare_items() {
		$per_page                    = (int) apply_filters( 'lean_mail_log_per_page', 20 );
		list( $this->items, $total ) = Log::query(
			array(
				'status'   => $this->status(),
				'search'   => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Search only.
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);
		$this->_column_headers       = array( $this->get_columns(), array(), array(), 'subject' );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Empty state.
	 */
	public function no_items() {
		esc_html_e( 'No emails logged yet.', 'lean-mail' );
	}

	/**
	 * Checkbox column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return '<input type="checkbox" name="email[]" value="' . absint( $item->id ) . '">';
	}

	/**
	 * Subject column with row actions.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_subject( $item ) {
		$view    = Admin::url(
			array(
				'tab'  => 'log',
				'view' => $item->id,
			)
		);
		$actions = array( 'view' => '<a href="' . esc_url( $view ) . '">' . esc_html__( 'View', 'lean-mail' ) . '</a>' );
		if ( $item->has_body ) {
			$actions['resend'] = '<a href="' . esc_url( Admin::action_url( 'resend', $item->id ) ) . '">' . esc_html_x( 'Resend', 'action: send the email again', 'lean-mail' ) . '</a>';
		}
		$actions['delete'] = '<a class="submitdelete" href="' . esc_url( Admin::action_url( 'delete', $item->id ) ) . '">' . esc_html__( 'Delete', 'lean-mail' ) . '</a>';

		$subject = '' !== $item->subject ? $item->subject : __( '(no subject)', 'lean-mail' );
		$clip    = '' !== $item->attachments ? ' <span class="dashicons dashicons-paperclip" title="' . esc_attr( $item->attachments ) . '"></span>' : '';
		return '<strong><a class="row-title" href="' . esc_url( $view ) . '">' . esc_html( $subject ) . '</a></strong>' . $clip . $this->row_actions( $actions );
	}

	/**
	 * Status column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$html = esc_html( Log::status_label( $item->status ) );
		if ( 'failed' === $item->status && '' !== $item->error ) {
			$html .= '<br><span class="description">' . esc_html( wp_html_excerpt( $item->error, 120, '…' ) ) . '</span>';
		}
		return $html;
	}

	/**
	 * Provider column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_provider( $item ) {
		return esc_html( Plugin::instance()->provider_label( $item->provider, (bool) $item->fallback && 'sent' === $item->status ) );
	}

	/**
	 * Date column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_created_at( $item ) {
		return esc_html( get_date_from_gmt( $item->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) );
	}

	/**
	 * Other columns.
	 *
	 * @param object $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return isset( $item->$column_name ) ? esc_html( $item->$column_name ) : '';
	}
}
