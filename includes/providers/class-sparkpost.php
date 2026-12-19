<?php
/**
 * SparkPost provider.
 *
 * @package LeanMail
 */

namespace LeanMail\Providers;

use LeanMail\Message;
use LeanMail\Provider;
use LeanMail\Result;

defined( 'ABSPATH' ) || exit;

/**
 * SparkPost (Bird) Transmissions API with the full RFC 822 message.
 */
class SparkPost extends Provider {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'sparkpost';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'SparkPost', 'lean-mail' );
	}

	/**
	 * Help text.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Use an API key with the "Transmissions: Read/Write" permission.', 'lean-mail' );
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
				'default' => 'us',
				'options' => array(
					'us' => __( 'US', 'lean-mail' ),
					'eu' => __( 'EU', 'lean-mail' ),
				),
			),
		);
	}

	/**
	 * Sends through POST /api/v1/transmissions.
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

		$payload = array(
			'options'    => array( 'transactional' => true ),
			'recipients' => array_map(
				static function ( $email ) {
					return array( 'address' => array( 'email' => $email ) );
				},
				$message->recipients()
			),
			'content'    => array( 'email_rfc822' => $mime ),
		);

		$host     = 'eu' === $this->get( 'region' ) ? 'https://api.eu.sparkpost.com' : 'https://api.sparkpost.com';
		$response = $this->post( $host . '/api/v1/transmissions', $payload, array( 'Authorization' => (string) $this->get( 'api_key' ) ) );
		$data     = $this->json( $response );
		return $this->finish(
			$response,
			$this->pick( $data, array( 'results.id' ) ),
			trim( $this->pick( $data, array( 'errors.0.message' ) ) . ' ' . $this->pick( $data, array( 'errors.0.description' ) ) )
		);
	}
}
