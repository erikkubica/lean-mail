<?php
/**
 * Plugin Name:       Lean Mail
 * Plugin URI:        https://github.com/erikkubica/lean-mail
 * Description:       Sends all WordPress email through SMTP or an email API (Resend, Postmark, SendGrid, Mailgun, Brevo, Amazon SES, Mailjet, SparkPost), with an optional fallback provider and a lean email log.
 * Version:           1.1.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Erik Kubica NetLime
 * Author URI:        https://erik-kubica.dev
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lean-mail
 * Domain Path:       /languages
 *
 * @package LeanMail
 */

defined( 'ABSPATH' ) || exit;

define( 'LEAN_MAIL_VERSION', '1.1.0' );
define( 'LEAN_MAIL_FILE', __FILE__ );

spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'LeanMail\\' ) ) {
			return;
		}
		$parts = explode( '\\', strtolower( str_replace( '_', '-', substr( $class_name, 9 ) ) ) );
		$file  = array_pop( $parts );
		$path  = __DIR__ . '/includes/' . ( $parts ? implode( '/', $parts ) . '/' : '' ) . 'class-' . $file . '.php';
		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

register_activation_hook( __FILE__, array( 'LeanMail\\Log', 'install' ) );
register_deactivation_hook( __FILE__, array( 'LeanMail\\Log', 'unschedule' ) );

LeanMail\Plugin::instance()->boot();
