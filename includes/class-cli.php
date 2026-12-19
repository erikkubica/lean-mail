<?php
/**
 * WP-CLI commands.
 *
 * @package LeanMail
 */

namespace LeanMail;

use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Sends test email and manages the Lean Mail log.
 */
final class CLI {

	/**
	 * Registers the commands.
	 */
	public static function register() {
		$cli = new self();
		WP_CLI::add_command( 'lean-mail test', array( $cli, 'test' ) );
		WP_CLI::add_command( 'lean-mail status', array( $cli, 'status' ) );
		WP_CLI::add_command( 'lean-mail log list', array( $cli, 'log_list' ) );
		WP_CLI::add_command( 'lean-mail log purge', array( $cli, 'log_purge' ) );
	}

	/**
	 * Sends a test email through the configured provider.
	 *
	 * ## OPTIONS
	 *
	 * <to>
	 * : Recipient address.
	 *
	 * [--subject=<subject>]
	 * : Subject line.
	 * ---
	 * default: Lean Mail test email
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp lean-mail test you@example.com
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 */
	public function test( $args, $assoc_args ) {
		$to = $args[0];
		if ( ! is_email( $to ) ) {
			WP_CLI::error( 'Invalid email address.' );
		}
		$body = '<p>This is a test email sent by Lean Mail from ' . esc_html( home_url() ) . '.</p>';
		$sent = wp_mail( $to, $assoc_args['subject'], $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
		$text = Admin::outcome( $to, $sent );
		if ( $sent ) {
			WP_CLI::success( $text );
		} else {
			WP_CLI::error( $text );
		}
	}

	/**
	 * Shows the effective configuration (secrets are never printed).
	 *
	 * ## EXAMPLES
	 *
	 *     wp lean-mail status
	 */
	public function status() {
		$plugin = Plugin::instance();
		$rows   = array();
		foreach ( array_keys( Settings::GENERAL ) as $key ) {
			$value  = Settings::get( $key );
			$rows[] = array(
				'setting' => $key,
				'value'   => is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : (string) $value,
				'source'  => Settings::constant_for( $key ) ? Settings::constant_for( $key ) : 'settings',
			);
		}
		foreach ( array_filter( array( Settings::get( 'provider' ), Settings::get( 'fallback' ) ) ) as $id ) {
			$provider = $plugin->provider( $id );
			if ( ! $provider ) {
				continue;
			}
			$rows[] = array(
				'setting' => $id . ' configured',
				'value'   => $provider->is_configured() ? 'yes' : 'no',
				'source'  => Settings::role_of( $id ),
			);
			foreach ( $provider->fields() as $key => $field ) {
				$value    = $provider->get( $key );
				$constant = Settings::provider_constant( $id, $key, $field, Settings::role_of( $id ) );
				$rows[]   = array(
					'setting' => $id . '.' . $key,
					'value'   => ! empty( $field['secret'] ) ? ( '' !== (string) $value ? '(set)' : '' ) : ( is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : (string) $value ),
					'source'  => $constant ? $constant : 'settings',
				);
			}
		}
		$rows[] = array(
			'setting' => 'delivery',
			'value'   => Settings::delivery_disabled() ? 'disabled' : 'enabled',
			'source'  => Settings::delivery_disabled() ? 'LEAN_MAIL_DISABLE_DELIVERY' : '',
		);
		WP_CLI\Utils\format_items( 'table', $rows, array( 'setting', 'value', 'source' ) );
	}

	/**
	 * Lists logged emails.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<status>]
	 * : Only this status.
	 * ---
	 * options:
	 *   - sent
	 *   - failed
	 *   - skipped
	 * ---
	 *
	 * [--search=<text>]
	 * : Search recipients and subject.
	 *
	 * [--limit=<number>]
	 * : Number of rows.
	 * ---
	 * default: 20
	 * ---
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp lean-mail log list --status=failed --limit=50
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 */
	public function log_list( $args, $assoc_args ) {
		list( $rows ) = Log::query(
			array(
				'status'   => isset( $assoc_args['status'] ) ? $assoc_args['status'] : '',
				'search'   => isset( $assoc_args['search'] ) ? $assoc_args['search'] : '',
				'per_page' => (int) $assoc_args['limit'],
			)
		);
		$items        = array_map(
			static function ( $row ) {
				return array(
					'id'       => $row->id,
					'date'     => $row->created_at,
					'status'   => $row->status,
					'provider' => $row->provider . ( $row->fallback && 'sent' === $row->status ? ' (fallback)' : '' ),
					'to'       => $row->recipients,
					'subject'  => $row->subject,
					'error'    => str_replace( "\n", ' | ', $row->error ),
				);
			},
			$rows
		);
		WP_CLI\Utils\format_items( $assoc_args['format'], $items, array( 'id', 'date', 'status', 'provider', 'to', 'subject', 'error' ) );
	}

	/**
	 * Deletes old log rows.
	 *
	 * ## OPTIONS
	 *
	 * [--days=<days>]
	 * : Keep rows newer than this many days. 0 deletes everything. Defaults to the setting.
	 *
	 * ## EXAMPLES
	 *
	 *     wp lean-mail log purge --days=7
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 */
	public function log_purge( $args, $assoc_args ) {
		$deleted = Log::purge( isset( $assoc_args['days'] ) ? absint( $assoc_args['days'] ) : null );
		WP_CLI::success( sprintf( '%d log rows deleted.', $deleted ) );
	}
}
