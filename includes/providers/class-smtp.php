<?php
/**
 * SMTP provider.
 *
 * @package LeanMail
 */

namespace LeanMail\Providers;

use LeanMail\Mailer;
use LeanMail\Message;
use LeanMail\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's public API.

/**
 * Any SMTP server, through core PHPMailer. Optional DKIM signing via LEAN_MAIL_DKIM_* constants.
 */
class SMTP extends Mail {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'smtp';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'SMTP', 'lean-mail' );
	}

	/**
	 * Fields.
	 *
	 * @return array
	 */
	public function fields() {
		return array(
			'host'       => array(
				'label'    => __( 'Host', 'lean-mail' ),
				'required' => true,
			),
			'port'       => array(
				'label'   => __( 'Port', 'lean-mail' ),
				'type'    => 'number',
				'default' => 587,
			),
			'encryption' => array(
				'label'   => __( 'Encryption', 'lean-mail' ),
				'type'    => 'select',
				'default' => 'tls',
				'options' => array(
					'none' => __( 'None', 'lean-mail' ),
					'ssl'  => __( 'SSL (usually port 465)', 'lean-mail' ),
					'tls'  => __( 'STARTTLS (usually port 587)', 'lean-mail' ),
				),
			),
			'autotls'    => array(
				'label'       => __( 'Auto TLS', 'lean-mail' ),
				'type'        => 'checkbox',
				'default'     => true,
				'description' => __( 'With encryption "None", upgrade to TLS when the server offers it.', 'lean-mail' ),
			),
			'auth'       => array(
				'label'   => __( 'Authentication', 'lean-mail' ),
				'type'    => 'checkbox',
				'default' => true,
			),
			'user'       => array( 'label' => __( 'Username', 'lean-mail' ) ),
			'pass'       => array(
				'label'  => __( 'Password', 'lean-mail' ),
				'type'   => 'password',
				'secret' => true,
			),
		);
	}

	/**
	 * Sets SMTP transport, return path and DKIM.
	 *
	 * @param Mailer  $mailer  Mailer.
	 * @param Message $message Message.
	 */
	protected function configure( Mailer $mailer, Message $message ) {
		$encryption = (string) $this->get( 'encryption' );
		$user       = (string) $this->get( 'user' );

		$mailer->isSMTP();
		$mailer->Host        = (string) $this->get( 'host' );
		$mailer->Port        = (int) $this->get( 'port' ) ? (int) $this->get( 'port' ) : ( 'ssl' === $encryption ? 465 : 587 );
		$mailer->SMTPSecure  = in_array( $encryption, array( 'ssl', 'tls' ), true ) ? $encryption : '';
		$mailer->SMTPAutoTLS = 'none' !== $encryption || $this->get( 'autotls' );
		$mailer->SMTPAuth    = $this->get( 'auth' ) && '' !== $user;
		$mailer->Username    = $user;
		$mailer->Password    = (string) $this->get( 'pass' );
		$mailer->Timeout     = (int) apply_filters( 'lean_mail_http_timeout', 30, $this->id() );

		if ( Settings::get( 'return_path' ) ) {
			$mailer->Sender = $message->from_email;
		}

		if ( defined( 'LEAN_MAIL_DKIM_DOMAIN' ) && defined( 'LEAN_MAIL_DKIM_SELECTOR' ) && defined( 'LEAN_MAIL_DKIM_PRIVATE_KEY' ) ) {
			$key                     = (string) LEAN_MAIL_DKIM_PRIVATE_KEY;
			$mailer->DKIM_domain     = (string) LEAN_MAIL_DKIM_DOMAIN;
			$mailer->DKIM_selector   = (string) LEAN_MAIL_DKIM_SELECTOR;
			$mailer->DKIM_passphrase = defined( 'LEAN_MAIL_DKIM_PASSPHRASE' ) ? (string) LEAN_MAIL_DKIM_PASSPHRASE : '';
			$mailer->DKIM_identity   = $message->from_email;
			if ( false === strpos( $key, '-----BEGIN' ) ) {
				$mailer->DKIM_private = $key;
			} else {
				$mailer->DKIM_private_string = $key;
			}
		}
	}
}
