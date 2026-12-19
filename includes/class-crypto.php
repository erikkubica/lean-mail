<?php
/**
 * Encryption of stored credentials.
 *
 * @package LeanMail
 */

namespace LeanMail;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts secrets at rest with AES-256-GCM, keyed from the WordPress salts.
 *
 * Stored form: "lm1:" . base64( iv . tag . ciphertext ). Without OpenSSL the value is only
 * obfuscated ("lm0:" . base64), never stored as plain text. This protects database dumps,
 * backups and leaks, not someone who can also read wp-config.php.
 */
final class Crypto {

	const CIPHER = 'aes-256-gcm';

	/**
	 * Whether real encryption is available.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'openssl_encrypt' ) && function_exists( 'hash_hkdf' ) && in_array( self::CIPHER, openssl_get_cipher_methods(), true );
	}

	/**
	 * Encrypts a value for storage.
	 *
	 * @param string $value Plain value.
	 * @return string
	 */
	public static function encrypt( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return '';
		}
		if ( self::available() ) {
			$iv     = random_bytes( 12 );
			$tag    = '';
			$cipher = openssl_encrypt( $value, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag );
			if ( false !== $cipher ) {
				return 'lm1:' . base64_encode( $iv . $tag . $cipher ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary to text.
			}
		}
		return 'lm0:' . base64_encode( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Marked obfuscation, never plain text.
	}

	/**
	 * Decrypts a stored value.
	 *
	 * @param string $stored Stored value.
	 * @return string|null Plain value, or null when it can't be decrypted (e.g. the salts changed).
	 */
	public static function decrypt( $stored ) {
		$stored = (string) $stored;
		if ( '' === $stored || ! self::is_stored_form( $stored ) ) {
			return $stored; // Empty, or plain text from an older version (migrated on load).
		}
		$raw = base64_decode( substr( $stored, 4 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Text to binary.
		if ( false === $raw ) {
			return null;
		}
		if ( 0 === strpos( $stored, 'lm0:' ) ) {
			return $raw;
		}
		if ( ! self::available() || strlen( $raw ) < 29 ) {
			return null;
		}
		$plain = openssl_decrypt( substr( $raw, 28 ), self::CIPHER, self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) );
		return false === $plain ? null : $plain;
	}

	/**
	 * Whether a value is in the stored (encrypted or obfuscated) form.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function is_stored_form( $value ) {
		return 0 === strpos( (string) $value, 'lm1:' ) || 0 === strpos( (string) $value, 'lm0:' );
	}

	/**
	 * 256-bit key derived from the site's salts.
	 *
	 * @return string
	 */
	private static function key() {
		/**
		 * Filters the key material the encryption key is derived from (default: the auth salts).
		 *
		 * @param string $material Key material.
		 */
		$material = (string) apply_filters( 'lean_mail_key_material', wp_salt( 'auth' ) . wp_salt( 'secure_auth' ) );
		return hash_hkdf( 'sha256', $material, 32, 'lean-mail-secrets' );
	}
}
