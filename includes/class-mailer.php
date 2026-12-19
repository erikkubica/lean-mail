<?php
/**
 * PHPMailer subclass that hands delivery to Lean Mail.
 *
 * @package LeanMail
 */

namespace LeanMail;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'PHPMailer\\PHPMailer\\PHPMailer', false ) ) {
	require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
	require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
	require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
}
if ( ! class_exists( 'WP_PHPMailer', false ) && is_readable( ABSPATH . WPINC . '/class-wp-phpmailer.php' ) ) {
	require_once ABSPATH . WPINC . '/class-wp-phpmailer.php'; // WordPress 6.8+.
}
if ( ! class_exists( __NAMESPACE__ . '\\Mailer_Base', false ) ) {
	class_alias( class_exists( 'WP_PHPMailer', false ) ? 'WP_PHPMailer' : 'PHPMailer\\PHPMailer\\PHPMailer', __NAMESPACE__ . '\\Mailer_Base' );
}

/**
 * Core wp_mail() parses headers, applies its filters, fills this mailer and runs `phpmailer_init`
 * exactly as usual; only send() is replaced. Core then fires `wp_mail_succeeded` or
 * `wp_mail_failed` itself, so other plugins see the normal events.
 */
class Mailer extends Mailer_Base {

	/**
	 * Delivers through the configured provider(s).
	 *
	 * @return bool
	 * @throws \PHPMailer\PHPMailer\Exception On failure, like core PHPMailer.
	 */
	public function send() {
		return Plugin::instance()->dispatch( $this );
	}

	/**
	 * Delivers with PHPMailer itself (SMTP or PHP mail()).
	 *
	 * @return bool
	 * @throws \PHPMailer\PHPMailer\Exception On failure.
	 */
	public function send_native() {
		return parent::send();
	}

	/**
	 * Whether this instance throws exceptions.
	 *
	 * @return bool
	 */
	public function throws() {
		return (bool) $this->exceptions;
	}
}
