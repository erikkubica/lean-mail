<?php
/**
 * Mailjet provider.
 *
 * @package LeanMail
 */

namespace LeanMail\Providers;

use LeanMail\Message;
use LeanMail\Provider;
use LeanMail\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Mailjet Send API v3.1.
 */
class Mailjet extends Provider {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'mailjet';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Mailjet', 'lean-mail' );
	}

	/**
	 * Help text.
	 *
	 * @return string
	 */
	public function description() {
		/* translators: %s: link to the provider's dashboard. */
		return sprintf( __( 'Find your API key and secret key at %s.', 'lean-mail' ), '<a href="https://app.mailjet.com/account/apikeys" target="_blank" rel="noopener noreferrer">app.mailjet.com</a>' );
	}

	/**
	 * Fields.
	 *
	 * @return array
	 */
	public function fields() {
		return array(
			'api_key'    => array(
				'label'    => __( 'API key', 'lean-mail' ),
				'generic'  => true,
				'required' => true,
			),
			'secret_key' => array(
				'label'    => __( 'Secret key', 'lean-mail' ),
				'type'     => 'password',
				'secret'   => true,
				'required' => true,
			),
		);
	}

	/**
	 * Sends through POST /v3.1/send.
	 *
	 * @param Message $message Message.
	 * @return Result
	 */
	public function send( Message $message ) {
		$address = static function ( $item ) {
			return '' === $item['name'] ? array( 'Email' => $item['email'] ) : array(
				'Email' => $item['email'],
				'Name'  => $item['name'],
			);
		};

		$email = array(
			'From'    => $address( $message->from() ),
			'To'      => array_map( $address, $message->to ),
			'Subject' => $message->subject,
		);
		foreach ( array(
			'Cc'  => $message->cc,
			'Bcc' => $message->bcc,
		) as $key => $list ) {
			if ( $list ) {
				$email[ $key ] = array_map( $address, $list );
			}
		}
		if ( $message->reply_to ) {
			$email['ReplyTo'] = $address( $message->reply_to[0] ); // Mailjet accepts a single Reply-To.
		}
		if ( '' !== $message->html ) {
			$email['HTMLPart'] = $message->html;
		}
		if ( '' !== $message->text || '' === $message->html ) {
			$email['TextPart'] = $message->text;
		}
		if ( $message->headers ) {
			$email['Headers'] = $this->header_map( $message );
		}
		foreach ( $this->encoded_attachments( $message ) as $item ) {
			$attachment = array(
				'ContentType'   => $item['type'],
				'Filename'      => $item['name'],
				'Base64Content' => $item['content'],
			);
			if ( $item['inline'] ) {
				$attachment['ContentID']       = $item['cid'];
				$email['InlinedAttachments'][] = $attachment;
			} else {
				$email['Attachments'][] = $attachment;
			}
		}

		$response = $this->post(
			'https://api.mailjet.com/v3.1/send',
			array( 'Messages' => array( $email ) ),
			array( 'Authorization' => 'Basic ' . base64_encode( $this->get( 'api_key' ) . ':' . $this->get( 'secret_key' ) ) ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
		);
		$data     = $this->json( $response );
		return $this->finish(
			$response,
			$this->pick( $data, array( 'Messages.0.To.0.MessageUUID' ) ),
			$this->pick( $data, array( 'Messages.0.Errors.0.ErrorMessage', 'ErrorMessage' ) )
		);
	}
}
