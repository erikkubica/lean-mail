<?php
/**
 * Delivery result.
 *
 * @package LeanMail
 */

namespace LeanMail;

defined( 'ABSPATH' ) || exit;

/**
 * What a provider returns from send().
 */
final class Result {

	/**
	 * Whether the provider accepted the message.
	 *
	 * @var bool
	 */
	public $ok = false;

	/**
	 * Readable error message on failure.
	 *
	 * @var string
	 */
	public $error = '';

	/**
	 * Provider's message ID on success, when it returns one.
	 *
	 * @var string
	 */
	public $id = '';

	/**
	 * Success.
	 *
	 * @param string $id Provider message ID.
	 * @return self
	 */
	public static function ok( $id = '' ) {
		$result     = new self();
		$result->ok = true;
		$result->id = (string) $id;
		return $result;
	}

	/**
	 * Failure.
	 *
	 * @param string $error Readable error.
	 * @return self
	 */
	public static function fail( $error ) {
		$result        = new self();
		$result->error = '' !== (string) $error ? (string) $error : __( 'Unknown error.', 'lean-mail' );
		return $result;
	}
}
