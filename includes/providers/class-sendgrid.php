<?php
/**
 * SendGrid provider.
 *
 * @package LeanMail
 */

namespace LeanMail\Providers;

use LeanMail\Message;
use LeanMail\Provider;
use LeanMail\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Twilio SendGrid v3 Mail Send API.
 */
class SendGrid extends Provider {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'sendgrid';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'SendGrid', 'lean-mail' );
	}

	/**
	 * Help text.
	 *
	 * @return string
	 */
	public function description() {
		/* translators: %s: link to the provider's dashboard. */
		return sprintf( __( 'Create an API key at %s.', 'lean-mail' ), '<a href="https://app.sendgrid.com/settings/api_keys" target="_blank" rel="noopener noreferrer">app.sendgrid.com</a>' );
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
			'region'  => array(
				'label'   => __( 'Region', 'lean-mail' ),
				'type'    => 'select',
				'generic' => true,
				'default' => 'global',
				'options' => array(
					'global' => __( 'Global', 'lean-mail' ),
					'eu'     => __( 'EU (regional subuser)', 'lean-mail' ),
				),
			),
		);
	}

	/**
	 * Sends through POST /v3/mail/send.
	 *
	 * @param Message $message Message.
	 * @return Result
	 */
	public function send( Message $message ) {
		$address = static function ( $item ) {
			return '' === $item['name'] ? array( 'email' => $item['email'] ) : $item;
		};

		$personalization = array( 'to' => array_map( $address, $message->to ) );
		foreach ( array( 'cc', 'bcc' ) as $list ) {
			if ( $message->$list ) {
				$personalization[ $list ] = array_map( $address, $message->$list );
			}
		}
		$payload = array(
			'personalizations' => array( $personalization ),
			'from'             => $address( $message->from() ),
			'subject'          => $message->subject,
			'content'          => array(),
		);
		if ( 1 === count( $message->reply_to ) ) {
			$payload['reply_to'] = $address( $message->reply_to[0] );
		} elseif ( $message->reply_to ) {
			$payload['reply_to_list'] = array_map( $address, $message->reply_to );
		}
		if ( '' !== $message->text || '' === $message->html ) {
			$payload['content'][] = array(
				'type'  => 'text/plain',
				'value' => '' !== $message->text ? $message->text : ' ',
			);
		}
		if ( '' !== $message->html ) {
			$payload['content'][] = array(
				'type'  => 'text/html',
				'value' => $message->html,
			);
		}
		if ( $message->headers ) {
			$payload['headers'] = $this->header_map( $message );
		}
		foreach ( $this->encoded_attachments( $message ) as $item ) {
			$attachment = array(
				'content'     => $item['content'],
				'filename'    => $item['name'],
				'type'        => $item['type'],
				'disposition' => $item['inline'] ? 'inline' : 'attachment',
			);
			if ( $item['inline'] ) {
				$attachment['content_id'] = $item['cid'];
			}
			$payload['attachments'][] = $attachment;
		}

		$host     = 'eu' === $this->get( 'region' ) ? 'https://api.eu.sendgrid.com' : 'https://api.sendgrid.com';
		$response = $this->post( $host . '/v3/mail/send', $payload, array( 'Authorization' => 'Bearer ' . $this->get( 'api_key' ) ) );
		$data     = $this->json( $response );
		$errors   = isset( $data['errors'] ) && is_array( $data['errors'] ) ? wp_list_pluck( $data['errors'], 'message' ) : array();
		return $this->finish( $response, (string) wp_remote_retrieve_header( $response, 'x-message-id' ), implode( ' ', $errors ) );
	}
}
