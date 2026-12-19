<?php
/**
 * PHP mail() provider (WordPress default).
 *
 * @package LeanMail
 */

namespace LeanMail\Providers;

use LeanMail\Mailer;
use LeanMail\Message;
use LeanMail\Provider;
use LeanMail\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Sends with PHPMailer's PHP mail() transport, like WordPress does out of the box.
 */
class Mail extends Provider {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'mail';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'PHP mail() (WordPress default)', 'lean-mail' );
	}

	/**
	 * Fields.
	 *
	 * @return array
	 */
	public function fields() {
		return array();
	}

	/**
	 * Sends with PHPMailer, reusing the instance core wp_mail() filled.
	 *
	 * @param Message $message Message.
	 * @return Result
	 */
	public function send( Message $message ) {
		$mailer = $message->mailer() instanceof Mailer ? $message->mailer() : new Mailer( true );
		try {
			$message->apply_to( $mailer );
			$this->configure( $mailer, $message );
			$mailer->send_native();
			return Result::ok( $mailer->getLastMessageID() );
		} catch ( \Exception $e ) {
			return Result::fail( $e->getMessage() );
		}
	}

	/**
	 * Sets the transport.
	 *
	 * @param Mailer  $mailer  Mailer.
	 * @param Message $message Message.
	 */
	protected function configure( Mailer $mailer, Message $message ) {
		$mailer->isMail();
	}
}
