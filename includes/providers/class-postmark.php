<?php
/**
 * Postmark provider.
 *
 * @package LeanMail
 */

namespace LeanMail\Providers;

use LeanMail\Message;
use LeanMail\Provider;
use LeanMail\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Postmark (postmarkapp.com) email API.
 */
class Postmark extends Provider {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'postmark';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Postmark', 'lean-mail' );
	}

	/**
	 * Help text.
	 *
	 * @return string
	 */
	public function description() {
		/* translators: %s: link to the provider's dashboard. */
		return sprintf( __( 'Create an API key at %s.', 'lean-mail' ), '<a href="https://account.postmarkapp.com/servers" target="_blank" rel="noopener noreferrer">account.postmarkapp.com</a>' );
	}

	/**
	 * Fields.
	 *
	 * @return array
	 */
	public function fields() {
		return array(
			'api_key' => array(
				'label'    => __( 'Server API token', 'lean-mail' ),
				'type'     => 'password',
				'secret'   => true,
				'generic'  => true,
				'required' => true,
			),
			'stream'  => array(
				'label'       => __( 'Message stream', 'lean-mail' ),
				'description' => __( 'Optional. Defaults to "outbound" (transactional).', 'lean-mail' ),
			),
		);
	}

	/**
	 * Sends through POST /email.
	 *
	 * @param Message $message Message.
	 * @return Result
	 */
	public function send( Message $message ) {
		$payload = array(
			'From'    => Message::format( $message->from() ),
			'To'      => Message::format_list( $message->to ),
			'Subject' => $message->subject,
		);
		foreach ( array(
			'Cc'      => $message->cc,
			'Bcc'     => $message->bcc,
			'ReplyTo' => $message->reply_to,
		) as $key => $list ) {
			if ( $list ) {
				$payload[ $key ] = Message::format_list( $list );
			}
		}
		if ( '' !== $message->html ) {
			$payload['HtmlBody'] = $message->html;
		}
		if ( '' !== $message->text || '' === $message->html ) {
			$payload['TextBody'] = $message->text;
		}
		foreach ( $message->headers as $header ) {
			$payload['Headers'][] = array(
				'Name'  => $header[0],
				'Value' => $header[1],
			);
		}
		foreach ( $this->encoded_attachments( $message ) as $item ) {
			$attachment = array(
				'Name'        => $item['name'],
				'Content'     => $item['content'],
				'ContentType' => $item['type'],
			);
			if ( $item['inline'] ) {
				$attachment['ContentID'] = 'cid:' . $item['cid'];
			}
			$payload['Attachments'][] = $attachment;
		}
		if ( '' !== (string) $this->get( 'stream' ) ) {
			$payload['MessageStream'] = $this->get( 'stream' );
		}

		$response = $this->post( 'https://api.postmarkapp.com/email', $payload, array( 'X-Postmark-Server-Token' => $this->get( 'api_key' ) ) );
		$data     = $this->json( $response );
		return $this->finish( $response, $this->pick( $data, array( 'MessageID' ) ), $this->pick( $data, array( 'Message' ) ) );
	}
}
