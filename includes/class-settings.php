<?php
/**
 * Settings storage and constant overrides.
 *
 * @package LeanMail
 */

namespace LeanMail;

defined( 'ABSPATH' ) || exit;

/**
 * Reads settings: wp-config.php constants win over saved options, which win over defaults.
 */
final class Settings {

	const OPTION  = 'lean_mail_settings';
	const SECRETS = 'lean_mail_secrets';

	/**
	 * Decrypted secrets for this request.
	 *
	 * @var array|null
	 */
	private static $secrets = null;

	/**
	 * Secrets that failed to decrypt.
	 *
	 * @var string[]
	 */
	private static $unreadable = array();

	/**
	 * General settings: key => array( default, constant names (first defined wins) ).
	 *
	 * @var array
	 */
	const GENERAL = array(
		'provider'         => array( 'mail', array( 'LEAN_MAIL_PROVIDER' ) ),
		'fallback'         => array( '', array( 'LEAN_MAIL_FALLBACK_PROVIDER' ) ),
		'from_email'       => array( '', array( 'LEAN_MAIL_FROM' ) ),
		'from_name'        => array( '', array( 'LEAN_MAIL_FROM_NAME' ) ),
		'force_from_email' => array( false, array( 'LEAN_MAIL_FORCE_FROM' ) ),
		'force_from_name'  => array( false, array( 'LEAN_MAIL_FORCE_FROM_NAME', 'LEAN_MAIL_FORCE_FROM' ) ),
		'return_path'      => array( true, array( 'LEAN_MAIL_RETURN_PATH' ) ),
		'log'              => array( true, array( 'LEAN_MAIL_LOG' ) ),
		'log_days'         => array( 30, array( 'LEAN_MAIL_LOG_DAYS' ) ),
		'log_body'         => array( true, array( 'LEAN_MAIL_LOG_BODY' ) ),
	);

	/**
	 * Saved (non-secret) settings.
	 *
	 * @return array
	 */
	public static function stored() {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Saved secrets (not autoloaded).
	 *
	 * @return array
	 */
	public static function secrets() {
		if ( null !== self::$secrets ) {
			return self::$secrets;
		}
		$stored = get_option( self::SECRETS, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$plain  = array();
		$legacy = false;
		foreach ( $stored as $id => $fields ) {
			foreach ( (array) $fields as $key => $value ) {
				$legacy = $legacy || ( '' !== (string) $value && ! Crypto::is_stored_form( $value ) );
				$value  = Crypto::decrypt( $value );
				if ( null === $value ) {
					self::$unreadable[] = $id . '.' . $key;
					continue;
				}
				$plain[ $id ][ $key ] = $value;
			}
		}
		self::$secrets = $plain;
		if ( $legacy ) {
			self::save_secrets( $plain ); // Plain text from an older version: encrypt it now.
		}
		return $plain;
	}

	/**
	 * Saves secrets encrypted (not autoloaded).
	 *
	 * @param array $secrets Provider ID => field => plain value.
	 */
	public static function save_secrets( array $secrets ) {
		$stored = array();
		foreach ( $secrets as $id => $fields ) {
			foreach ( (array) $fields as $key => $value ) {
				if ( '' !== (string) $value ) {
					$stored[ $id ][ $key ] = Crypto::encrypt( $value );
				}
			}
		}
		update_option( self::SECRETS, $stored, false );
		self::$secrets    = $secrets;
		self::$unreadable = array();
	}

	/**
	 * Saved secrets that can no longer be decrypted (the salts changed), as "provider.field".
	 *
	 * @return string[]
	 */
	public static function unreadable_secrets() {
		self::secrets();
		return self::$unreadable;
	}

	/**
	 * The constant that overrides a general setting, if one is defined.
	 *
	 * @param string $key Setting key.
	 * @return string Constant name or ''.
	 */
	public static function constant_for( $key ) {
		foreach ( self::GENERAL[ $key ][1] as $name ) {
			if ( defined( $name ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * A general setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$default  = self::GENERAL[ $key ][0];
		$constant = self::constant_for( $key );
		if ( $constant ) {
			$value = constant( $constant );
		} else {
			$stored = self::stored();
			$value  = array_key_exists( $key, $stored ) ? $stored[ $key ] : $default;
		}
		if ( is_bool( $default ) ) {
			return self::to_bool( $value );
		}
		return is_int( $default ) ? (int) $value : (string) $value;
	}

	/**
	 * Whether delivery is switched off (log only), e.g. on staging.
	 *
	 * @return bool
	 */
	public static function delivery_disabled() {
		return defined( 'LEAN_MAIL_DISABLE_DELIVERY' ) && self::to_bool( LEAN_MAIL_DISABLE_DELIVERY );
	}

	/**
	 * Whether a provider runs as the primary or the fallback (decides generic constants).
	 *
	 * @param string $id Provider ID.
	 * @return string 'primary' or 'fallback'.
	 */
	public static function role_of( $id ) {
		return ( self::get( 'fallback' ) === $id && self::get( 'provider' ) !== $id ) ? 'fallback' : 'primary';
	}

	/**
	 * The constant that overrides a provider field, if one is defined.
	 *
	 * LEAN_MAIL_{PROVIDER}_{FIELD} always applies. Fields marked "generic" also read
	 * LEAN_MAIL_{FIELD} for the primary provider and LEAN_MAIL_FALLBACK_{FIELD} for the fallback.
	 *
	 * @param string $id    Provider ID.
	 * @param string $key   Field key.
	 * @param array  $field Field definition.
	 * @param string $role  'primary' or 'fallback'.
	 * @return string Constant name or ''.
	 */
	public static function provider_constant( $id, $key, array $field, $role ) {
		$names = array( 'LEAN_MAIL_' . strtoupper( $id . '_' . $key ) );
		if ( ! empty( $field['generic'] ) ) {
			$names[] = 'fallback' === $role ? 'LEAN_MAIL_FALLBACK_' . strtoupper( $key ) : 'LEAN_MAIL_' . strtoupper( $key );
		}
		foreach ( $names as $name ) {
			if ( defined( $name ) ) {
				return $name;
			}
		}
		return '';
	}

	/**
	 * A provider field value.
	 *
	 * @param string $id    Provider ID.
	 * @param string $key   Field key.
	 * @param array  $field Field definition.
	 * @param string $role  'primary' or 'fallback'.
	 * @return mixed
	 */
	public static function provider_value( $id, $key, array $field, $role ) {
		$constant = self::provider_constant( $id, $key, $field, $role );
		$default  = isset( $field['default'] ) ? $field['default'] : '';
		if ( $constant ) {
			$value = constant( $constant );
		} else {
			$stored = ! empty( $field['secret'] ) ? self::secrets() : self::stored();
			$stored = ! empty( $field['secret'] ) ? $stored : ( isset( $stored['providers'] ) ? $stored['providers'] : array() );
			$value  = isset( $stored[ $id ][ $key ] ) ? $stored[ $id ][ $key ] : $default;
		}
		if ( isset( $field['type'] ) && 'checkbox' === $field['type'] ) {
			return self::to_bool( $value );
		}
		return is_string( $value ) ? trim( $value ) : $value;
	}

	/**
	 * Loose boolean: true, 1, '1', 'yes', 'on', 'true'.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function to_bool( $value ) {
		return is_bool( $value ) ? $value : filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}
}
