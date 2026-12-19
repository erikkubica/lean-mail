<?php
/**
 * Email log storage.
 *
 * @package LeanMail
 */

namespace LeanMail;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom log table; rows are read once, caching would not help.

/**
 * The email log table: create, write, query, purge, privacy.
 */
final class Log {

	const DB_VERSION = '1';
	const CRON_HOOK  = 'lean_mail_purge';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'lean_mail_log';
	}

	/**
	 * Creates or upgrades the table and schedules the purge (activation).
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			status varchar(20) NOT NULL DEFAULT '',
			provider varchar(40) NOT NULL DEFAULT '',
			fallback tinyint(1) NOT NULL DEFAULT 0,
			recipients text NOT NULL,
			subject text NOT NULL,
			error text NOT NULL,
			headers text NOT NULL,
			body longtext NOT NULL,
			attachments text NOT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY status (status)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'lean_mail_db_version', self::DB_VERSION );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Installs on version change (updates, or activation that was skipped).
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION !== get_option( 'lean_mail_db_version' ) ) {
			self::install();
		}
	}

	/**
	 * Clears the purge schedule (deactivation).
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Writes a row for a message.
	 *
	 * @param Message $message  Message.
	 * @param string  $status   sent|failed|skipped.
	 * @param string  $provider Provider ID.
	 * @param bool    $fallback Whether the fallback provider was used.
	 * @param string  $error    Error message(s).
	 * @return int Row ID.
	 */
	public static function add( Message $message, $status, $provider, $fallback, $error ) {
		global $wpdb;
		$body = '';
		if ( Settings::get( 'log_body' ) ) {
			$body  = '' !== $message->html ? $message->html : $message->text;
			$limit = (int) apply_filters( 'lean_mail_log_body_limit', 256 * KB_IN_BYTES );
			if ( strlen( $body ) > $limit ) {
				$body = substr( $body, 0, $limit );
			}
		}
		$wpdb->insert(
			self::table(),
			array(
				'created_at'  => current_time( 'mysql', true ),
				'status'      => $status,
				'provider'    => $provider,
				'fallback'    => $fallback ? 1 : 0,
				'recipients'  => Message::format_list( $message->to ),
				'subject'     => $message->subject,
				'error'       => $error,
				'headers'     => implode( "\n", $message->header_lines() ),
				'body'        => $body,
				'attachments' => implode( ', ', wp_list_pluck( $message->attachments, 'name' ) ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Readable status.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'sent'    => __( 'Sent', 'lean-mail' ),
			'failed'  => __( 'Failed', 'lean-mail' ),
			'skipped' => __( 'Not sent (delivery disabled)', 'lean-mail' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * One row.
	 *
	 * @param int $id Row ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ) );
	}

	/**
	 * Paged rows without bodies.
	 *
	 * @param array $args status, search, per_page, page.
	 * @return array array( rows, total ).
	 */
	public static function query( array $args ) {
		global $wpdb;
		$args  = wp_parse_args(
			$args,
			array(
				'status'   => '',
				'search'   => '',
				'per_page' => 20,
				'page'     => 1,
			)
		);
		$where = $wpdb->prepare( 'WHERE 1=%d', 1 );
		if ( '' !== $args['status'] ) {
			$where .= $wpdb->prepare( ' AND status = %s', $args['status'] );
		}
		if ( '' !== $args['search'] ) {
			$like   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where .= $wpdb->prepare( ' AND ( recipients LIKE %s OR subject LIKE %s )', $like, $like );
		}
		$table  = self::table();
		$limit  = max( 1, (int) $args['per_page'] );
		$offset = ( max( 1, (int) $args['page'] ) - 1 ) * $limit;
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is built with prepare() above.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, status, provider, fallback, recipients, subject, error, attachments, ( body <> '' ) AS has_body FROM %i {$where} ORDER BY id DESC LIMIT %d OFFSET %d", $table, $limit, $offset ) );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i {$where}", $table ) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array( $rows, $total );
	}

	/**
	 * Row counts per status.
	 *
	 * @return array status => count.
	 */
	public static function counts() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', self::table() ) );
		return wp_list_pluck( $rows, 'n', 'status' );
	}

	/**
	 * Deletes rows.
	 *
	 * @param int[] $ids Row IDs.
	 * @return int Rows deleted.
	 */
	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$sql          = "DELETE FROM %i WHERE id IN ({$placeholders})";
		return (int) $wpdb->query( $wpdb->prepare( $sql, array_merge( array( self::table() ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql holds only placeholders.
	}

	/**
	 * Deletes rows older than N days.
	 *
	 * @param int|null $days Days to keep. Null uses the setting (where 0 = keep forever);
	 *                       an explicit 0 deletes everything.
	 * @return int Rows deleted.
	 */
	public static function purge( $days = null ) {
		global $wpdb;
		if ( null === $days ) {
			$days = Settings::get( 'log_days' );
			if ( $days <= 0 ) {
				return 0;
			}
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 0, (int) $days ) * DAY_IN_SECONDS + ( $days ? 0 : 1 ) );
		return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), $cutoff ) );
	}

	/**
	 * Rows that mention an email address (privacy tools).
	 *
	 * @param string $email Email address.
	 * @param int    $limit Max rows.
	 * @return array
	 */
	public static function find_by_email( $email, $limit = 500 ) {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $email ) . '%';
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, created_at, status, subject, recipients FROM %i WHERE recipients LIKE %s OR headers LIKE %s ORDER BY id LIMIT %d', self::table(), $like, $like, $limit ) );
	}

	/**
	 * Personal data exporter.
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public static function export( $email ) {
		$items = array();
		foreach ( self::find_by_email( $email ) as $row ) {
			$items[] = array(
				'group_id'    => 'lean-mail',
				'group_label' => __( 'Email log', 'lean-mail' ),
				'item_id'     => 'lean-mail-' . $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Date', 'lean-mail' ),
						'value' => $row->created_at . ' UTC',
					),
					array(
						'name'  => __( 'Subject', 'lean-mail' ),
						'value' => $row->subject,
					),
					array(
						'name'  => __( 'To', 'lean-mail' ),
						'value' => $row->recipients,
					),
					array(
						'name'  => __( 'Status', 'lean-mail' ),
						'value' => $row->status,
					),
				),
			);
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	/**
	 * Personal data eraser.
	 *
	 * @param string $email Email address.
	 * @return array
	 */
	public static function erase( $email ) {
		$rows    = self::find_by_email( $email );
		$deleted = self::delete( wp_list_pluck( $rows, 'id' ) );
		return array(
			'items_removed'  => $deleted,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $rows ) < 500,
		);
	}
}
