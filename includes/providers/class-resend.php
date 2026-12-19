<?php
/**
 * Resend provider.
 *
 * @package LeanMail
 */

namespace LeanMail\Providers;

use LeanMail\Message;
use LeanMail\Provider;
use LeanMail\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Resend (resend.com) email API.
 */
class Resend extends Provider {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'resend';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Resend', 'lean-mail' );
	}

	/**
	 * Help text.
	 *
	 * @return string
	 */
	public function description() {
		/* translators: %s: link to the provider's dashboard. */
		return sprintf( __( 'Create an API key at %s.', 'lean-mail' ), '<a href="https://resend.com/api-keys" target="_blank" rel="noopener noreferrer">resend.com/api-keys</a>' );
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
	 * Sends through POST /emails.
	 *
	 * @param Message $message Message.
	 * @return Result
	 */
	public function send( Message $message ) {
		$payload = array(
			'from'    => Message::format( $message->from() ),
			'to'      => array_map( array( Message::class, 'format' ), $message->to ),
			'subject' => $message->subject,
		);
		foreach ( array( 'cc', 'bcc', 'reply_to' ) as $list ) {
			if ( $message->$list ) {
				$payload[ $list ] = array_map( array( Message::class, 'format' ), $message->$list );
			}
		}
		if ( '' !== $message->html ) {
			$payload['html'] = $message->html;
		}
		if ( '' !== $message->text || '' === $message->html ) {
			$payload['text'] = $message->text;
		}
		if ( $message->headers ) {
			$payload['headers'] = $this->header_map( $message );
		}
		foreach ( $this->encoded_attachments( $message ) as $item ) {
			$attachment = array(
				'filename'     => $item['name'],
				'content'      => $item['content'],
				'content_type' => $item['type'],
			);
			if ( $item['inline'] ) {
				$attachment['content_id'] = $item['cid'];
			}
			$payload['attachments'][] = $attachment;
		}

		$response = $this->post( 'https://api.resend.com/emails', $payload, array( 'Authorization' => 'Bearer ' . $this->get( 'api_key' ) ) );
		$data     = $this->json( $response );
		return $this->finish( $response, $this->pick( $data, array( 'id' ) ), $this->pick( $data, array( 'message', 'error' ) ) );
	}
}
