<?php
/**
 * Provider base class.
 *
 * @package LeanMail
 */

namespace LeanMail;

defined( 'ABSPATH' ) || exit;

/**
 * A delivery provider. Register your own with the `lean_mail_providers` filter.
 *
 * Field definitions returned by fields(): key => array(
 *     'label'       => string,
 *     'type'        => 'text'|'password'|'number'|'select'|'checkbox',
 *     'options'     => array( value => label ) for selects,
 *     'default'     => mixed,
 *     'required'    => bool,
 *     'secret'      => bool, stored apart (not autoloaded) and never printed back,
 *     'generic'     => bool, also read from LEAN_MAIL_{KEY} / LEAN_MAIL_FALLBACK_{KEY},
 *     'description' => string,
 * )
 */
abstract class Provider {

	/**
	 * Resolved field values.
	 *
	 * @var array
	 */
	protected $config = array();

	/**
	 * Unique ID (lowercase, a-z0-9_).
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Human-readable name.
	 *
	 * @return string
	 */
	abstract public function label();

	/**
	 * Settings fields.
	 *
	 * @return array
	 */
	abstract public function fields();

	/**
	 * Delivers a message.
	 *
	 * @param Message $message Message.
	 * @return Result
	 */
	abstract public function send( Message $message );

	/**
	 * Short help shown above the provider's settings (may contain links).
	 *
	 * @return string
	 */
	public function description() {
		return '';
	}

	/**
	 * Loads field values for a role.
	 *
	 * @param string $role 'primary' or 'fallback'.
	 * @return $this
	 */
	public function setup( $role = 'primary' ) {
		foreach ( $this->fields() as $key => $field ) {
			$this->config[ $key ] = Settings::provider_value( $this->id(), $key, $field, $role );
		}
		return $this;
	}

	/**
	 * A field value.
	 *
	 * @param string $key Field key.
	 * @return mixed
	 */
	public function get( $key ) {
		return isset( $this->config[ $key ] ) ? $this->config[ $key ] : '';
	}

	/**
	 * Whether all required fields have a value.
	 *
	 * @return bool
	 */
	public function is_configured() {
		foreach ( $this->fields() as $key => $field ) {
			if ( ! empty( $field['required'] ) && '' === (string) $this->get( $key ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * POSTs to an API. Arrays are sent as JSON.
	 *
	 * @param string       $url     Endpoint.
	 * @param array|string $body    Payload.
	 * @param array        $headers Request headers.
	 * @return array|\WP_Error
	 */
	protected function post( $url, $body, array $headers = array() ) {
		if ( is_array( $body ) ) {
			$body                    = wp_json_encode( $body );
			$headers['Content-Type'] = 'application/json';
		}
		$headers['Accept'] = 'application/json';
		return wp_remote_post(
			$url,
			array(
				'timeout' => (int) apply_filters( 'lean_mail_http_timeout', 15, $this->id() ),
				'headers' => $headers,
				'body'    => $body,
			)
		);
	}

	/**
	 * Decoded JSON response body.
	 *
	 * @param array|\WP_Error $response Response.
	 * @return array
	 */
	protected function json( $response ) {
		$data = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Turns an HTTP response into a Result.
	 *
	 * @param array|\WP_Error $response Response.
	 * @param string          $id       Message ID from the body (success).
	 * @param string          $error    Error message from the body (failure).
	 * @return Result
	 */
	protected function finish( $response, $id = '', $error = '' ) {
		if ( is_wp_error( $response ) ) {
			return Result::fail( $response->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			return Result::ok( $id );
		}
		if ( '' === (string) $error ) {
			$error = wp_remote_retrieve_response_message( $response );
		}
		/* translators: 1: HTTP status code, 2: error message from the API. */
		return Result::fail( sprintf( __( 'HTTP %1$d: %2$s', 'lean-mail' ), $code, $error ) );
	}

	/**
	 * Base64 attachments as a list of array( name, type, content, inline, cid ).
	 *
	 * @param Message $message Message.
	 * @return array
	 */
	protected function encoded_attachments( Message $message ) {
		$list = array();
		foreach ( $message->attachments as $item ) {
			$list[] = array(
				'name'    => $item['name'],
				'type'    => Message::attachment_type( $item ),
				'content' => base64_encode( Message::attachment_content( $item ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- API payload.
				'inline'  => $item['inline'],
				'cid'     => $item['cid'],
			);
		}
		return $list;
	}

	/**
	 * Custom headers as a name => value map.
	 *
	 * @param Message $message Message.
	 * @return array
	 */
	protected function header_map( Message $message ) {
		$map = array();
		foreach ( $message->headers as $header ) {
			$map[ $header[0] ] = $header[1];
		}
		return $map;
	}

	/**
	 * First error message found in a decoded body, by a list of keys (dot paths allowed).
	 *
	 * @param array    $data  Decoded body.
	 * @param string[] $paths Paths such as 'message' or 'errors.0.message'.
	 * @return string
	 */
	protected function pick( array $data, array $paths ) {
		foreach ( $paths as $path ) {
			$value = $data;
			foreach ( explode( '.', $path ) as $part ) {
				$value = is_array( $value ) && isset( $value[ $part ] ) ? $value[ $part ] : null;
			}
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				return (string) $value;
			}
		}
		return '';
	}
}
