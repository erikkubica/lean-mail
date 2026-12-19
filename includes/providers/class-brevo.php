<?php
/**
 * Brevo provider.
 *
 * @package LeanMail
 */

namespace LeanMail\Providers;

use LeanMail\Message;
use LeanMail\Provider;
use LeanMail\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Brevo (ex-Sendinblue) transactional email API v3.
 */
class Brevo extends Provider {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'brevo';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Brevo', 'lean-mail' );
	}

	/**
	 * Help text.
	 *
	 * @return string
	 */
	public function description() {
		/* translators: %s: link to the provider's dashboard. */
		return sprintf( __( 'Create an API key at %s.', 'lean-mail' ), '<a href="https://app.brevo.com/settings/keys/api" target="_blank" rel="noopener noreferrer">app.brevo.com</a>' );
	}

	/**
	 * Fields.
	 *
	 * @return array
	 */
	public function fields() {
		return array(
			'api_key' => array(
				'label'    => __( 'API key', 'lean-mail' ),
				'type'     => 'password',
				'secret'   => true,
				'generic'  => true,
				'required' => true,
			),
		);
	}

	/**
	 * Sends through POST /v3/smtp/email.
	 *
	 * @param Message $message Message.
	 * @return Result
	 */
	public function send( Message $message ) {
		$address = static function ( $item ) {
			return '' === $item['name'] ? array( 'email' => $item['email'] ) : $item;
		};

		$payload = array(
			'sender'  => $address( $message->from() ),
			'to'      => array_map( $address, $message->to ),
			'subject' => $message->subject,
		);
		foreach ( array( 'cc', 'bcc' ) as $list ) {
			if ( $message->$list ) {
				$payload[ $list ] = array_map( $address, $message->$list );
			}
		}
		if ( $message->reply_to ) {
			$payload['replyTo'] = $address( $message->reply_to[0] ); // Brevo accepts a single Reply-To.
		}
		if ( '' !== $message->html ) {
			$payload['htmlContent'] = $message->html;
		}
		if ( '' !== $message->text || '' === $message->html ) {
			$payload['textContent'] = '' !== $message->text ? $message->text : ' ';
		}
		if ( $message->headers ) {
			$payload['headers'] = $this->header_map( $message );
		}
		foreach ( $this->encoded_attachments( $message ) as $item ) {
			$payload['attachment'][] = array(
				'name'    => $item['name'],
				'content' => $item['content'],
			);
		}

		$response = $this->post( 'https://api.brevo.com/v3/smtp/email', $payload, array( 'api-key' => $this->get( 'api_key' ) ) );
		$data     = $this->json( $response );
		return $this->finish( $response, $this->pick( $data, array( 'messageId' ) ), $this->pick( $data, array( 'message', 'code' ) ) );
	}
}
