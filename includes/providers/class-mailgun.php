<?php
/**
 * Mailgun provider.
 *
 * @package LeanMail
 */

namespace LeanMail\Providers;

use LeanMail\Message;
use LeanMail\Provider;
use LeanMail\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Mailgun Messages API. Posts the full MIME message (multipart/form-data, /messages.mime),
 * so every header, inline image and attachment arrives exactly as WordPress built it.
 */
class Mailgun extends Provider {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'mailgun';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Mailgun', 'lean-mail' );
	}

	/**
	 * Help text.
	 *
	 * @return string
	 */
	public function description() {
		/* translators: %s: link to the provider's dashboard. */
		return sprintf( __( 'Create an API key at %s.', 'lean-mail' ), '<a href="https://app.mailgun.com/settings/api_security" target="_blank" rel="noopener noreferrer">app.mailgun.com</a>' );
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
			'domain'  => array(
				'label'       => __( 'Sending domain', 'lean-mail' ),
				'generic'     => true,
				'required'    => true,
				'description' => __( 'For example mg.example.com.', 'lean-mail' ),
			),
			'region'  => array(
				'label'   => __( 'Region', 'lean-mail' ),
				'type'    => 'select',
				'generic' => true,
				'default' => 'us',
				'options' => array(
					'us' => __( 'US', 'lean-mail' ),
					'eu' => __( 'EU', 'lean-mail' ),
				),
			),
		);
	}

	/**
	 * Sends through POST /v3/{domain}/messages.mime.
	 *
	 * @param Message $message Message.
	 * @return Result
	 */
	public function send( Message $message ) {
		try {
			$mime = $message->to_mime();
		} catch ( \Exception $e ) {
			return Result::fail( $e->getMessage() );
		}

		$boundary = 'lean-mail-' . wp_generate_password( 24, false );
		$body     = "--{$boundary}\r\nContent-Disposition: form-data; name=\"to\"\r\n\r\n" . implode( ',', $message->recipients() ) . "\r\n"
			. "--{$boundary}\r\nContent-Disposition: form-data; name=\"message\"; filename=\"message.eml\"\r\nContent-Type: message/rfc822\r\n\r\n{$mime}\r\n"
			. "--{$boundary}--\r\n";

		$host     = 'eu' === $this->get( 'region' ) ? 'https://api.eu.mailgun.net' : 'https://api.mailgun.net';
		$response = $this->post(
			$host . '/v3/' . rawurlencode( (string) $this->get( 'domain' ) ) . '/messages.mime',
			$body,
			array(
				'Authorization' => 'Basic ' . base64_encode( 'api:' . $this->get( 'api_key' ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth.
				'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
			)
		);
		$data     = $this->json( $response );
		$text     = is_wp_error( $response ) ? '' : trim( wp_strip_all_tags( wp_remote_retrieve_body( $response ) ) );
		return $this->finish( $response, $this->pick( $data, array( 'id' ) ), $data ? $this->pick( $data, array( 'message' ) ) : $text );
	}
}
