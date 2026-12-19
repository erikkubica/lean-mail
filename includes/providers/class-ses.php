<?php
/**
 * Amazon SES provider.
 *
 * @package LeanMail
 */

namespace LeanMail\Providers;

use LeanMail\Message;
use LeanMail\Provider;
use LeanMail\Result;

defined( 'ABSPATH' ) || exit;

/**
 * Amazon SES API v2 SendEmail with raw MIME content, signed with AWS Signature Version 4.
 */
class SES extends Provider {

	/**
	 * ID.
	 *
	 * @return string
	 */
	public function id() {
		return 'ses';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Amazon SES', 'lean-mail' );
	}

	/**
	 * Help text.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Use an IAM access key allowed to call ses:SendEmail (and ses:SendRawEmail).', 'lean-mail' );
	}

	/**
	 * Fields.
	 *
	 * @return array
	 */
	public function fields() {
		return array(
			'access_key' => array(
				'label'    => __( 'Access key ID', 'lean-mail' ),
				'required' => true,
			),
			'secret_key' => array(
				'label'    => __( 'Secret access key', 'lean-mail' ),
				'type'     => 'password',
				'secret'   => true,
				'required' => true,
			),
			'region'     => array(
				'label'       => __( 'Region', 'lean-mail' ),
				'generic'     => true,
				'required'    => true,
				'default'     => 'us-east-1',
				'description' => __( 'For example eu-central-1.', 'lean-mail' ),
			),
		);
	}

	/**
	 * Sends through POST /v2/email/outbound-emails.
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
			'Content'     => array( 'Raw' => array( 'Data' => base64_encode( $mime ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- API payload.
			'Destination' => array_filter(
				array(
					'ToAddresses'  => wp_list_pluck( $message->to, 'email' ),
					'CcAddresses'  => wp_list_pluck( $message->cc, 'email' ),
					'BccAddresses' => wp_list_pluck( $message->bcc, 'email' ),
				)
			),
		);

		$region   = preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $this->get( 'region' ) ) );
		$host     = 'email.' . $region . '.amazonaws.com';
		$path     = '/v2/email/outbound-emails';
		$body     = wp_json_encode( $payload );
		$response = $this->post( 'https://' . $host . $path, $body, $this->sign( $host, $path, $region, $body ) );
		$data     = $this->json( $response );
		return $this->finish( $response, $this->pick( $data, array( 'MessageId' ) ), $this->pick( $data, array( 'message', 'Message' ) ) );
	}

	/**
	 * AWS Signature Version 4 headers for a JSON POST.
	 *
	 * @param string $host   Host.
	 * @param string $path   Path.
	 * @param string $region Region.
	 * @param string $body   Request body.
	 * @return array Headers.
	 */
	public function sign( $host, $path, $region, $body ) {
		$time    = time();
		$date    = gmdate( 'Ymd', $time );
		$stamp   = gmdate( 'Ymd\THis\Z', $time );
		$scope   = $date . '/' . $region . '/ses/aws4_request';
		$headers = array(
			'content-type' => 'application/json',
			'host'         => $host,
			'x-amz-date'   => $stamp,
		);

		$canonical = "POST\n{$path}\n\n";
		foreach ( $headers as $name => $value ) {
			$canonical .= $name . ':' . $value . "\n";
		}
		$signed     = implode( ';', array_keys( $headers ) );
		$canonical .= "\n" . $signed . "\n" . hash( 'sha256', $body );
		$to_sign    = "AWS4-HMAC-SHA256\n{$stamp}\n{$scope}\n" . hash( 'sha256', $canonical );

		$key = 'AWS4' . $this->get( 'secret_key' );
		foreach ( array( $date, $region, 'ses', 'aws4_request' ) as $part ) {
			$key = hash_hmac( 'sha256', $part, $key, true );
		}

		return array(
			'Content-Type'  => 'application/json',
			'X-Amz-Date'    => $stamp,
			'Authorization' => sprintf(
				'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
				$this->get( 'access_key' ),
				$scope,
				$signed,
				hash_hmac( 'sha256', $to_sign, $key )
			),
		);
	}
}
