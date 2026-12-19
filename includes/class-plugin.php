<?php
/**
 * Plugin core: hooks, provider registry and delivery.
 *
 * @package LeanMail
 */

namespace LeanMail;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's public API.

/**
 * Wires everything up and delivers messages.
 */
final class Plugin {

	/**
	 * Instance.
	 *
	 * @var self|null
	 */
	private static $instance;

	/**
	 * Provider registry cache.
	 *
	 * @var array|null
	 */
	private $providers;

	/**
	 * Outcome of the last delivery: status, provider, fallback, error.
	 *
	 * @var array
	 */
	public $last = array();

	/**
	 * Singleton.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers hooks.
	 */
	public function boot() {
		add_filter( 'pre_wp_mail', array( $this, 'install_mailer' ), PHP_INT_MAX );
		add_filter( 'wp_mail_from', array( $this, 'default_from_email' ), 1 );
		add_filter( 'wp_mail_from_name', array( $this, 'default_from_name' ), 1 );
		add_action( 'init', array( $this, 'init' ) );
		add_action(
			Log::CRON_HOOK,
			static function () {
				Log::purge();
			}
		);
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'privacy_exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'privacy_erasers' ) );

		if ( is_admin() ) {
			( new Admin() )->boot();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			CLI::register();
		}
	}

	/**
	 * Init: translations and table upgrades.
	 */
	public function init() {
		load_plugin_textdomain( 'lean-mail', false, dirname( plugin_basename( LEAN_MAIL_FILE ) ) . '/languages' );
		Log::maybe_install();
	}

	/**
	 * Registered providers: id => class name or instance.
	 *
	 * @return array
	 */
	public function providers() {
		if ( null === $this->providers ) {
			/**
			 * Filters the available providers. Add your own: $providers['my_api'] = My_Provider::class;
			 * The class must extend \LeanMail\Provider.
			 *
			 * @param array $providers ID => class name or Provider instance.
			 */
			$this->providers = (array) apply_filters(
				'lean_mail_providers',
				array(
					'mail'      => Providers\Mail::class,
					'smtp'      => Providers\SMTP::class,
					'resend'    => Providers\Resend::class,
					'postmark'  => Providers\Postmark::class,
					'sendgrid'  => Providers\SendGrid::class,
					'mailgun'   => Providers\Mailgun::class,
					'brevo'     => Providers\Brevo::class,
					'ses'       => Providers\SES::class,
					'mailjet'   => Providers\Mailjet::class,
					'sparkpost' => Providers\SparkPost::class,
				)
			);
		}
		return $this->providers;
	}

	/**
	 * A provider loaded with its settings.
	 *
	 * @param string      $id   Provider ID.
	 * @param string|null $role 'primary' or 'fallback'; null = from settings.
	 * @return Provider|null
	 */
	public function provider( $id, $role = null ) {
		$providers = $this->providers();
		if ( ! isset( $providers[ $id ] ) ) {
			return null;
		}
		$provider = is_string( $providers[ $id ] ) && class_exists( $providers[ $id ] ) ? new $providers[ $id ]() : $providers[ $id ];
		if ( ! $provider instanceof Provider ) {
			return null;
		}
		return $provider->setup( null === $role ? Settings::role_of( $id ) : $role );
	}

	/**
	 * Readable provider.
	 *
	 * @param string $id       Provider ID.
	 * @param bool   $fallback Whether it was the fallback.
	 * @return string
	 */
	public function provider_label( $id, $fallback = false ) {
		if ( '' === $id ) {
			return '—';
		}
		$provider = $this->provider( $id );
		$label    = $provider ? $provider->label() : $id;
		/* translators: %s: provider name. */
		return $fallback ? sprintf( __( '%s (fallback)', 'lean-mail' ), $label ) : $label;
	}

	/**
	 * Puts a Lean Mail mailer in the global $phpmailer right before core wp_mail() fills it.
	 *
	 * @param null|bool $result Short-circuit value from other plugins.
	 * @return null|bool
	 */
	public function install_mailer( $result ) {
		global $phpmailer;
		if ( null === $result && ! $phpmailer instanceof Mailer ) {
			$phpmailer             = new Mailer( true ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core reuses this global; this is the supported way to swap transports.
			$phpmailer::$validator = static function ( $email ) {
				return (bool) is_email( $email );
			};
		}
		return $result;
	}

	/**
	 * Delivers the message core wp_mail() put into $mailer.
	 *
	 * @param Mailer $mailer Populated mailer.
	 * @return bool
	 * @throws \PHPMailer\PHPMailer\Exception When every provider failed (core turns it into `wp_mail_failed`).
	 */
	public function dispatch( Mailer $mailer ) {
		$message = Message::from_phpmailer( $mailer );
		$this->apply_from( $message );

		/**
		 * Filters a message before delivery.
		 *
		 * @param Message $message Message.
		 */
		$filtered = apply_filters( 'lean_mail_message', $message );
		$message  = $filtered instanceof Message ? $filtered : $message;

		if ( Settings::delivery_disabled() ) {
			$this->record( $message, 'skipped', '', false, __( 'Delivery is disabled (LEAN_MAIL_DISABLE_DELIVERY).', 'lean-mail' ) );
			return true;
		}

		/**
		 * Filters the provider used for one message, e.g. by recipient.
		 *
		 * @param string  $provider Provider ID.
		 * @param Message $message  Message.
		 */
		$primary = (string) apply_filters( 'lean_mail_provider', Settings::get( 'provider' ), $message );
		$chain   = array_values( array_unique( array_filter( array( '' !== $primary ? $primary : 'mail', Settings::get( 'fallback' ) ) ) ) );
		$errors  = array();

		foreach ( $chain as $index => $id ) {
			$provider = $this->provider( $id );
			if ( ! $provider ) {
				/* translators: %s: provider ID. */
				$errors[ $id ] = sprintf( __( 'Unknown provider "%s".', 'lean-mail' ), $id );
				continue;
			}
			if ( ! $provider->is_configured() ) {
				$errors[ $id ] = $provider->label() . ': ' . __( 'not configured.', 'lean-mail' );
				continue;
			}
			try {
				$result = $provider->send( $message );
			} catch ( \Throwable $e ) {
				$result = Result::fail( $e->getMessage() );
			}
			if ( $result->ok ) {
				$this->record( $message, 'sent', $id, $index > 0, implode( "\n", $errors ) );
				/**
				 * Fires after a message was delivered.
				 *
				 * @param Message $message  Message.
				 * @param string  $provider Provider ID that delivered it.
				 * @param Result  $result   Result (with the provider's message ID when available).
				 */
				do_action( 'lean_mail_sent', $message, $id, $result );
				return true;
			}
			$errors[ $id ] = $provider->label() . ': ' . $result->error;
		}

		$error = implode( "\n", $errors );
		$this->record( $message, 'failed', (string) end( $chain ), count( $chain ) > 1, $error );
		/**
		 * Fires after every provider failed.
		 *
		 * @param Message $message Message.
		 * @param array   $errors  Provider ID => error message.
		 */
		do_action( 'lean_mail_failed', $message, $errors );

		$mailer->ErrorInfo = $error;
		if ( $mailer->throws() ) {
			throw new \PHPMailer\PHPMailer\Exception( $error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output; core passes it to wp_mail_failed.
		}
		return false;
	}

	/**
	 * Replaces core's wordpress@{host} default early (core rejects it on hosts without a dot).
	 * Plugins that set their own sender later on this filter keep it unless "force" is on.
	 *
	 * @param string $email Sender email.
	 * @return string
	 */
	public function default_from_email( $email ) {
		$host = (string) wp_parse_url( network_home_url(), PHP_URL_HOST );
		$core = 'wordpress@' . ( 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host );
		$from = Settings::get( 'from_email' );
		return is_email( $from ) && ( '' === (string) $email || 0 === strcasecmp( $core, (string) $email ) ) ? $from : $email;
	}

	/**
	 * Replaces core's "WordPress" default sender name.
	 *
	 * @param string $name Sender name.
	 * @return string
	 */
	public function default_from_name( $name ) {
		$from = Settings::get( 'from_name' );
		return '' !== $from && ( '' === (string) $name || 'WordPress' === $name ) ? $from : $name;
	}

	/**
	 * Applies the forced sender, after every plugin had its say.
	 *
	 * @param Message $message Message.
	 */
	private function apply_from( Message $message ) {
		$email = Settings::get( 'from_email' );
		$name  = Settings::get( 'from_name' );
		if ( is_email( $email ) && Settings::get( 'force_from_email' ) ) {
			$message->from_email = $email;
		}
		if ( '' !== $name && Settings::get( 'force_from_name' ) ) {
			$message->from_name = $name;
		}
	}

	/**
	 * Remembers the outcome and writes the log row.
	 *
	 * @param Message $message  Message.
	 * @param string  $status   sent|failed|skipped.
	 * @param string  $provider Provider ID.
	 * @param bool    $fallback Whether the fallback delivered / was tried.
	 * @param string  $error    Errors.
	 */
	private function record( Message $message, $status, $provider, $fallback, $error ) {
		$this->last = compact( 'status', 'provider', 'fallback', 'error' );

		/**
		 * Filters whether to log a message.
		 *
		 * @param bool    $enabled Whether logging is on.
		 * @param Message $message Message.
		 */
		if ( apply_filters( 'lean_mail_log_enabled', Settings::get( 'log' ), $message ) ) {
			$this->last['log_id'] = Log::add( $message, $status, $provider, $fallback, $error );
		}
	}

	/**
	 * Registers the personal data exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function privacy_exporters( $exporters ) {
		$exporters['lean-mail'] = array(
			'exporter_friendly_name' => __( 'Email log', 'lean-mail' ),
			'callback'               => array( Log::class, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Registers the personal data eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function privacy_erasers( $erasers ) {
		$erasers['lean-mail'] = array(
			'eraser_friendly_name' => __( 'Email log', 'lean-mail' ),
			'callback'             => array( Log::class, 'erase' ),
		);
		return $erasers;
	}
}
