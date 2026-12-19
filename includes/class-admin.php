<?php
/**
 * Settings › Mail screen: settings, test email and the email log.
 *
 * @package LeanMail
 */

namespace LeanMail;

defined( 'ABSPATH' ) || exit;

/**
 * Admin screens and actions.
 */
final class Admin {

	const PAGE = 'lean-mail';

	/**
	 * Registers hooks.
	 */
	public function boot() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_post_lean_mail_test', array( $this, 'handle_test' ) );
		add_action( 'admin_post_lean_mail_resend', array( $this, 'handle_resend' ) );
		add_action( 'admin_post_lean_mail_delete', array( $this, 'handle_delete' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( LEAN_MAIL_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Screen URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Adds Settings › Mail.
	 */
	public function menu() {
		$hook = add_options_page( __( 'Mail', 'lean-mail' ), __( 'Mail', 'lean-mail' ), 'manage_options', self::PAGE, array( $this, 'render' ) );
		add_action( 'load-' . $hook, array( $this, 'load' ) );
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'lean-mail' ) . '</a>' );
		return $links;
	}

	/**
	 * Registers the setting, sections and fields.
	 */
	public function register() {
		register_setting(
			'lean_mail',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(),
			)
		);

		$plugin  = Plugin::instance();
		$choices = array();
		foreach ( array_keys( $plugin->providers() ) as $id ) {
			$provider = $plugin->provider( $id );
			if ( $provider ) {
				$choices[ $id ] = $provider->label();
			}
		}

		$this->add_general_fields(
			array(
				'from_email'       => array( __( 'From email', 'lean-mail' ), 'email', array(), __( 'Replaces the WordPress default (wordpress@…). Plugins that set their own sender keep it unless forced.', 'lean-mail' ) ),
				'force_from_email' => array( __( 'Force from email', 'lean-mail' ), 'checkbox', array(), __( 'Always use this address, even when a plugin such as WooCommerce sets its own.', 'lean-mail' ) ),
				'from_name'        => array( __( 'From name', 'lean-mail' ), 'text', array(), '' ),
				'force_from_name'  => array( __( 'Force from name', 'lean-mail' ), 'checkbox', array(), __( 'Always use this name.', 'lean-mail' ) ),
				'return_path'      => array( __( 'Return path', 'lean-mail' ), 'checkbox', array(), __( 'Send bounces to the From address (SMTP).', 'lean-mail' ) ),
			),
			'sender'
		);
		$this->add_general_fields(
			array( 'provider' => array( __( 'Send with', 'lean-mail' ), 'select', $choices, '' ) ),
			'delivery'
		);
		$this->add_general_fields(
			array( 'fallback' => array( __( 'Fallback provider', 'lean-mail' ), 'select', array( '' => __( '— None —', 'lean-mail' ) ) + array_diff_key( $choices, array( Settings::get( 'provider' ) => true ) ), __( 'Used only when the main provider fails to send an email.', 'lean-mail' ) ) ),
			'fallback'
		);
		$this->add_general_fields(
			array(
				'log'      => array( __( 'Log email', 'lean-mail' ), 'checkbox', array(), __( 'Keep a log of every email sent.', 'lean-mail' ) ),
				'log_days' => array( __( 'Keep log for', 'lean-mail' ), 'number', array(), __( 'Days. 0 keeps the log forever.', 'lean-mail' ) ),
				'log_body' => array( __( 'Store message bodies', 'lean-mail' ), 'checkbox', array(), __( 'Needed to view and resend emails. Attachments are never stored.', 'lean-mail' ) ),
			),
			'log'
		);

		// Provider settings: rendered on the Delivery and Fallback tabs; only the selected one is visible.
		$saved = Settings::secrets();
		foreach ( array(
			'delivery' => 'provider',
			'fallback' => 'fallback',
		) as $tab => $setting ) {
			$selected = Settings::get( $setting );
			foreach ( array_keys( $choices ) as $id ) {
				$provider = $plugin->provider( $id );
				if ( ! $provider->fields() ) {
					continue;
				}
				$section = 'lean_mail_' . $tab . '_' . $id;
				add_settings_section(
					$section,
					$provider->label(),
					static function () use ( $provider ) {
						if ( $provider->description() ) {
							echo '<p>' . wp_kses(
								$provider->description(),
								array(
									'a' => array(
										'href'   => true,
										'target' => true,
										'rel'    => true,
									),
								)
							) . '</p>';
						}
					},
					self::page( $tab ),
					array(
						'before_section' => '<div class="lean-mail-provider' . ( $id === $selected ? '' : ' hidden' ) . '" data-provider="' . esc_attr( $id ) . '">',
						'after_section'  => '</div>',
					)
				);
				$role = 'fallback' === $tab ? 'fallback' : 'primary';
				foreach ( $provider->fields() as $key => $field ) {
					$field = wp_parse_args(
						$field,
						array(
							'type'        => 'text',
							'options'     => array(),
							'description' => '',
							'secret'      => false,
						)
					);
					add_settings_field(
						$id . '_' . $key,
						$field['label'],
						array( $this, 'field' ),
						self::page( $tab ),
						$section,
						array(
							'label_for'   => 'lean-mail-' . $id . '-' . $key,
							'name'        => Settings::OPTION . '[providers][' . $id . '][' . $key . ']',
							'type'        => $field['type'],
							'options'     => $field['options'],
							'description' => $field['description'],
							'secret'      => $field['secret'],
							'saved'       => ! empty( $saved[ $id ][ $key ] ),
							'remove'      => Settings::OPTION . '[remove][' . $id . '][' . $key . ']',
							'value'       => $field['secret'] ? '' : Settings::provider_value( $id, $key, $field, $role ),
							'constant'    => Settings::provider_constant( $id, $key, $field, $role ),
						)
					);
				}
			}
		}
	}

	/**
	 * Settings page slug of a tab.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	private static function page( $tab ) {
		return self::PAGE . '-' . $tab;
	}

	/**
	 * Adds general setting fields.
	 *
	 * @param array  $fields key => array( label, type, options, description ).
	 * @param string $tab    Tab the fields are on.
	 */
	private function add_general_fields( array $fields, $tab ) {
		$section = 'lean_mail_' . $tab;
		add_settings_section( $section, '', '__return_false', self::page( $tab ) );
		foreach ( $fields as $key => $field ) {
			add_settings_field(
				$key,
				$field[0],
				array( $this, 'field' ),
				self::page( $tab ),
				$section,
				array(
					'label_for'   => 'lean-mail-' . $key,
					'name'        => Settings::OPTION . '[' . $key . ']',
					'type'        => $field[1],
					'options'     => $field[2],
					'description' => $field[3],
					'value'       => Settings::get( $key ),
					'constant'    => Settings::constant_for( $key ),
					'selector'    => in_array( $key, array( 'provider', 'fallback' ), true ),
					'class'       => in_array( $key, array( 'log_days', 'log_body' ), true ) ? 'lean-mail-log-option' . ( Settings::get( 'log' ) ? '' : ' hidden' ) : '',
				)
			);
		}
	}

	/**
	 * Renders one field. Constants show read-only; secrets are never printed.
	 *
	 * @param array $args Field arguments.
	 */
	public function field( array $args ) {
		$args     = wp_parse_args(
			$args,
			array(
				'secret'   => false,
				'saved'    => false,
				'selector' => false,
			)
		);
		$id       = $args['label_for'];
		$disabled = '' !== $args['constant'];

		if ( $disabled && $args['secret'] ) {
			/* translators: %s: constant name. */
			printf( '<p>' . esc_html__( 'Set in wp-config.php (%s).', 'lean-mail' ) . '</p>', '<code>' . esc_html( $args['constant'] ) . '</code>' );
			return;
		}

		switch ( $args['type'] ) {
			case 'select':
				printf( '<select id="%s" name="%s"%s%s>', esc_attr( $id ), esc_attr( $args['name'] ), disabled( $disabled, true, false ), $args['selector'] ? ' data-lean-mail-provider' : '' );
				foreach ( $args['options'] as $value => $label ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( (string) $args['value'], (string) $value, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;
			case 'checkbox':
				printf(
					'<label><input type="checkbox" id="%s" name="%s" value="1"%s%s> %s</label>',
					esc_attr( $id ),
					esc_attr( $args['name'] ),
					checked( (bool) $args['value'], true, false ),
					disabled( $disabled, true, false ),
					esc_html( $args['description'] )
				);
				$args['description'] = '';
				break;
			case 'password':
				printf(
					'<input type="password" id="%s" name="%s" value="" class="regular-text" autocomplete="new-password" placeholder="%s">',
					esc_attr( $id ),
					esc_attr( $args['name'] ),
					esc_attr( $args['saved'] ? __( '••••• saved', 'lean-mail' ) : '' )
				);
				if ( $args['saved'] ) {
					printf( ' <label><input type="checkbox" name="%s" value="1"> %s</label>', esc_attr( $args['remove'] ), esc_html__( 'Remove', 'lean-mail' ) );
					$args['description'] = trim( __( 'Stored encrypted. Leave blank to keep it.', 'lean-mail' ) . ' ' . $args['description'] );
				}
				break;
			default:
				printf(
					'<input type="%s" id="%s" name="%s" value="%s" class="%s"%s>',
					esc_attr( $args['type'] ),
					esc_attr( $id ),
					esc_attr( $args['name'] ),
					esc_attr( (string) $args['value'] ),
					'number' === $args['type'] ? 'small-text' : 'regular-text',
					disabled( $disabled, true, false )
				);
		}

		if ( $disabled ) {
			/* translators: %s: constant name. */
			printf( '<p class="description">' . esc_html__( 'Defined by %s in wp-config.php.', 'lean-mail' ) . '</p>', '<code>' . esc_html( $args['constant'] ) . '</code>' );
		}
		if ( '' !== $args['description'] ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Sanitizes the settings; moves secrets into their own option. Idempotent.
	 *
	 * @param mixed $input Submitted value.
	 * @return array
	 */
	public function sanitize( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$old     = Settings::stored();
		$secrets = Settings::secrets();
		$plugin  = Plugin::instance();
		$ids     = array_keys( $plugin->providers() );
		$out     = $old + array( 'providers' => array() );
		$tab     = isset( $input['_tab'] ) ? sanitize_key( $input['_tab'] ) : '';
		$keys    = array(
			'sender'   => array( 'from_email', 'force_from_email', 'from_name', 'force_from_name', 'return_path' ),
			'delivery' => array( 'provider' ),
			'fallback' => array( 'fallback' ),
			'log'      => array( 'log', 'log_days', 'log_body' ),
		);
		// Each tab saves only its own settings; a form without a tab saves everything.
		$own = isset( $keys[ $tab ] ) ? $keys[ $tab ] : array_keys( Settings::GENERAL );

		foreach ( Settings::GENERAL as $key => $definition ) {
			if ( ! in_array( $key, $own, true ) ) {
				continue;
			}
			if ( Settings::constant_for( $key ) ) {
				if ( array_key_exists( $key, $old ) ) {
					$out[ $key ] = $old[ $key ];
				}
				continue;
			}
			$value = isset( $input[ $key ] ) ? $input[ $key ] : '';
			if ( is_bool( $definition[0] ) ) {
				$out[ $key ] = ! empty( $value );
			} elseif ( is_int( $definition[0] ) ) {
				$out[ $key ] = absint( $value );
			} elseif ( 'from_email' === $key ) {
				$out[ $key ] = sanitize_email( $value );
			} else {
				$out[ $key ] = sanitize_text_field( $value );
			}
		}
		if ( isset( $out['provider'] ) && ! in_array( $out['provider'], $ids, true ) ) {
			$out['provider'] = 'mail';
		}
		$primary = Settings::constant_for( 'provider' ) ? Settings::get( 'provider' ) : ( isset( $out['provider'] ) ? $out['provider'] : 'mail' );
		if ( isset( $out['fallback'] ) && ( ! in_array( $out['fallback'], $ids, true ) || $primary === $out['fallback'] ) ) {
			$out['fallback'] = '';
		}

		foreach ( $ids as $id ) {
			$provider = $plugin->provider( $id );
			if ( ! $provider || ( isset( $keys[ $tab ] ) && ! in_array( $tab, array( 'delivery', 'fallback' ), true ) ) ) {
				continue;
			}
			$role = Settings::role_of( $id );
			foreach ( $provider->fields() as $key => $field ) {
				$type = isset( $field['type'] ) ? $field['type'] : 'text';
				if ( Settings::provider_constant( $id, $key, $field, $role ) ) {
					if ( empty( $field['secret'] ) && isset( $old['providers'][ $id ][ $key ] ) ) {
						$out['providers'][ $id ][ $key ] = $old['providers'][ $id ][ $key ];
					}
					continue;
				}
				$value = isset( $input['providers'][ $id ][ $key ] ) ? $input['providers'][ $id ][ $key ] : '';
				if ( ! empty( $field['secret'] ) ) {
					if ( is_string( $value ) && '' !== trim( $value ) ) {
						$secrets[ $id ][ $key ] = trim( $value );
					} elseif ( ! empty( $input['remove'][ $id ][ $key ] ) ) {
						unset( $secrets[ $id ][ $key ] );
					}
					continue;
				}
				if ( 'checkbox' === $type ) {
					$value = ! empty( $value );
				} elseif ( 'number' === $type ) {
					$value = absint( $value );
				} elseif ( 'select' === $type ) {
					$value = array_key_exists( (string) $value, $field['options'] ) ? (string) $value : ( isset( $field['default'] ) ? $field['default'] : '' );
				} else {
					$value = sanitize_text_field( $value );
				}
				if ( '' === $value && isset( $field['default'] ) && 'checkbox' !== $type ) {
					$value = $field['default'];
				}
				$out['providers'][ $id ][ $key ] = $value;
			}
		}

		Settings::save_secrets( $secrets );
		return $out;
	}

	/**
	 * Screen load: assets, bulk actions.
	 */
	public function load() {
		wp_enqueue_script( 'lean-mail-admin', plugins_url( 'assets/admin.js', LEAN_MAIL_FILE ), array(), LEAN_MAIL_VERSION . '.' . filemtime( dirname( LEAN_MAIL_FILE ) . '/assets/admin.js' ), true );
		wp_register_style( 'lean-mail-admin', false, array(), LEAN_MAIL_VERSION );
		wp_enqueue_style( 'lean-mail-admin' );
		wp_add_inline_style(
			'lean-mail-admin',
			'.lean-mail-message .inside{margin:0;padding:0}.lean-mail-message .notice{margin:12px}'
			. '.lean-mail-body{display:block;box-sizing:border-box;width:100%;height:min(70vh,720px);margin:0;background:#fff;border:0}'
			. 'pre.lean-mail-body{height:auto;max-height:70vh;overflow:auto;padding:12px;white-space:pre-wrap}'
			. '.lean-mail-headers{padding:8px 12px;border-top:1px solid #c3c4c7}.lean-mail-headers summary{cursor:pointer;font-weight:600}'
			. '.lean-mail-headers pre{margin:8px 0 0;padding:8px 12px;background:#fff;border:1px solid #dcdcde;white-space:pre-wrap;font-size:12px}'
			. '.lean-mail-form h2{margin:1.6em 0 .2em}.lean-mail-form h2+p{margin:.2em 0 .5em}.lean-mail-form .form-table{margin-top:.4em}'
			. '.lean-mail-form .form-table th,.lean-mail-form .form-table td{padding-top:6px;padding-bottom:6px}'
			. '.lean-mail-form .form-table th{width:180px}.lean-mail-form p.description{margin-top:2px;font-size:12px}.lean-mail-form .submit{padding-top:4px}'
			. '.lean-mail-log-settings{margin-top:20px}.lean-mail-log-settings summary{cursor:pointer;font-weight:600}'
			. '.lean-mail-meta-label{color:#50575e}.misc-pub-section b{word-break:break-word}.lean-mail-failed{color:#d63638}.lean-mail-note{padding:0 12px 12px}'
		);

		if ( 'log' !== $this->tab() ) {
			return;
		}
		$table = new Log_Table();
		if ( 'delete' === $table->current_action() ) {
			check_admin_referer( 'bulk-emails' );
			$ids = isset( $_REQUEST['email'] ) ? array_map( 'absint', (array) wp_unslash( $_REQUEST['email'] ) ) : array();
			$this->redirect( array( 'tab' => 'log' ), 'success', $this->deleted_message( Log::delete( $ids ) ) );
		}
	}

	/**
	 * Current tab.
	 *
	 * @return string
	 */
	private function tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'sender';
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'sender'   => __( 'Sender', 'lean-mail' ),
			'delivery' => __( 'Delivery', 'lean-mail' ),
			'fallback' => __( 'Fallback', 'lean-mail' ),
			'test'     => __( 'Test', 'lean-mail' ),
			'log'      => __( 'Log', 'lean-mail' ),
		);
	}

	/**
	 * Renders the screen.
	 */
	public function render() {
		$tab = $this->tab();
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Mail', 'lean-mail' ) . '</h1>';
		if ( 'log' === $tab && ! empty( $_GET['view'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
			echo ' <a href="' . esc_url( self::url( array( 'tab' => 'log' ) ) ) . '" class="page-title-action">&larr; ' . esc_html__( 'Back to the email log', 'lean-mail' ) . '</a>';
		}
		echo '<hr class="wp-header-end">';
		echo '<nav class="nav-tab-wrapper wp-clearfix">';
		foreach ( self::tabs() as $slug => $label ) {
			printf(
				'<a href="%s" class="nav-tab%s"%s>%s</a>',
				esc_url( self::url( 'sender' === $slug ? array() : array( 'tab' => $slug ) ) ),
				$tab === $slug ? ' nav-tab-active' : '',
				$tab === $slug ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
		$this->notices();

		$view = isset( $_GET['view'] ) ? absint( $_GET['view'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		if ( 'log' === $tab && $view ) {
			$this->render_view( $view );
		} elseif ( 'log' === $tab ) {
			$this->render_log();
		} elseif ( 'test' === $tab ) {
			$this->render_test();
		} else {
			$this->render_form( $tab );
		}
		echo '</div>';
	}

	/**
	 * Notices: the action result and the configuration state.
	 */
	private function notices() {
		$key    = 'lean_mail_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( is_array( $notice ) ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
		}

		$tab = $this->tab();
		if ( in_array( $tab, array( 'delivery', 'fallback' ), true ) && Settings::unreadable_secrets() ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Some saved credentials can no longer be decrypted (the WordPress salts changed). Enter them again below.', 'lean-mail' ) . '</p></div>';
		}
		if ( in_array( $tab, array( 'delivery', 'fallback' ), true ) && ! Crypto::available() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'OpenSSL is not available, so saved credentials are only obfuscated, not encrypted. Prefer defining them as constants in wp-config.php.', 'lean-mail' ) . '</p></div>';
		}
		if ( ! in_array( $tab, array( 'delivery', 'test' ), true ) ) {
			return;
		}
		if ( Settings::delivery_disabled() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Delivery is disabled by LEAN_MAIL_DISABLE_DELIVERY: email is logged but not sent.', 'lean-mail' ) . '</p></div>';
			return;
		}
		$provider = Plugin::instance()->provider( Settings::get( 'provider' ) );
		if ( ! $provider || 'mail' === $provider->id() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Email is sent with PHP mail(), which often ends up in spam or is not delivered at all. Choose an SMTP server or an email API on the Delivery tab.', 'lean-mail' ) . '</p></div>';
		} elseif ( ! $provider->is_configured() ) {
			/* translators: %s: provider name. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( '%s is missing required settings; email will not be sent through it.', 'lean-mail' ), $provider->label() ) ) . '</p></div>';
		}
	}

	/**
	 * A settings tab's form.
	 *
	 * @param string $tab Tab.
	 */
	private function render_form( $tab ) {
		echo '<form method="post" action="options.php" class="lean-mail-form" id="lean-mail-form-' . esc_attr( $tab ) . '">';
		settings_fields( 'lean_mail' );
		echo '<input type="hidden" name="' . esc_attr( Settings::OPTION ) . '[_tab]" value="' . esc_attr( $tab ) . '">';
		do_settings_sections( self::page( $tab ) );
		submit_button();
		echo '</form>';
	}

	/**
	 * Test tab.
	 */
	private function render_test() {
		echo '<form method="post" class="lean-mail-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="lean_mail_test">';
		wp_nonce_field( 'lean_mail_test' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="lean-mail-test-to">' . esc_html__( 'Send to', 'lean-mail' ) . '</label></th><td>';
		echo '<input type="email" id="lean-mail-test-to" name="to" class="regular-text" required value="' . esc_attr( wp_get_current_user()->user_email ) . '">';
		echo '<p class="description">' . esc_html__( 'Sends a short email with the saved settings.', 'lean-mail' ) . '</p></td></tr></table>';
		submit_button( __( 'Send test email', 'lean-mail' ) );
		echo '</form>';
	}

	/**
	 * Log tab.
	 */
	private function render_log() {
		$table = new Log_Table();
		$table->prepare_items();
		$table->views();
		echo '<form method="get">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><input type="hidden" name="tab" value="log">';
		if ( ! empty( $_GET['status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
			echo '<input type="hidden" name="status" value="' . esc_attr( sanitize_key( $_GET['status'] ) ) . '">'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation only.
		}
		$table->search_box( __( 'Search emails', 'lean-mail' ), 'lean-mail-search' );
		$table->display();
		echo '</form>';

		echo '<details class="lean-mail-log-settings"' . ( Settings::get( 'log' ) ? '' : ' open' ) . '><summary>' . esc_html__( 'Log settings', 'lean-mail' ) . '</summary>';
		$this->render_form( 'log' );
		echo '</details>';
	}

	/**
	 * One logged email.
	 *
	 * @param int $id Row ID.
	 */
	private function render_view( $id ) {
		$row = Log::get( $id );
		if ( ! $row ) {
			echo '<p>' . esc_html__( 'This email no longer exists.', 'lean-mail' ) . ' <a href="' . esc_url( self::url( array( 'tab' => 'log' ) ) ) . '">' . esc_html__( 'Back to the email log', 'lean-mail' ) . '</a></p>';
			return;
		}
		$is_html = false !== stripos( $row->headers, 'Content-Type: text/html' );
		$failed  = 'failed' === $row->status;

		echo '<div id="poststuff"><div id="post-body" class="metabox-holder columns-2">';

		// Main column: subject, error, message, headers.
		echo '<div id="post-body-content">';
		echo '<div class="postbox lean-mail-message"><div class="postbox-header"><h2>' . esc_html( '' !== $row->subject ? $row->subject : __( '(no subject)', 'lean-mail' ) ) . '</h2></div><div class="inside">';
		if ( '' !== $row->error ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $row->error ) . '</p></div>';
		}
		if ( '' === $row->body ) {
			echo '<p class="description">' . esc_html__( 'The message body was not stored.', 'lean-mail' ) . '</p>';
		} elseif ( $is_html ) {
			// Sandboxed without allow-scripts or allow-same-origin: the HTML cannot run code or reach the admin.
			echo '<iframe class="lean-mail-body" sandbox="" srcdoc="' . esc_attr( $row->body ) . '" title="' . esc_attr__( 'Message', 'lean-mail' ) . '"></iframe>';
		} else {
			echo '<pre class="lean-mail-body">' . esc_html( $row->body ) . '</pre>';
		}
		echo '<details class="lean-mail-headers"><summary>' . esc_html__( 'Headers', 'lean-mail' ) . '</summary><pre>' . esc_html( $row->headers ) . '</pre></details>';
		echo '</div></div></div>';

		// Sidebar: like the Publish box, with Resend and Delete.
		$meta = array(
			__( 'Status', 'lean-mail' )   => Log::status_label( $row->status ),
			__( 'Sent', 'lean-mail' )     => get_date_from_gmt( $row->created_at, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
			__( 'Provider', 'lean-mail' ) => Plugin::instance()->provider_label( $row->provider, (bool) $row->fallback ),
			__( 'To', 'lean-mail' )       => $row->recipients,
		);
		if ( '' !== $row->attachments ) {
			$meta[ __( 'Attachments', 'lean-mail' ) ] = $row->attachments;
		}
		echo '<div id="postbox-container-1" class="postbox-container"><div class="postbox"><div class="postbox-header"><h2>' . esc_html__( 'Email', 'lean-mail' ) . '</h2></div><div class="inside"><div class="submitbox">';
		echo '<div id="minor-publishing"><div id="misc-publishing-actions">';
		foreach ( $meta as $label => $value ) {
			printf(
				'<div class="misc-pub-section"><span class="lean-mail-meta-label">%s:</span> <b%s>%s</b></div>',
				esc_html( $label ),
				$failed && __( 'Status', 'lean-mail' ) === $label ? ' class="lean-mail-failed"' : '',
				esc_html( $value )
			);
		}
		echo '</div></div>';
		echo '<div id="major-publishing-actions"><div id="delete-action"><a class="submitdelete deletion" href="' . esc_url( self::action_url( 'delete', $row->id ) ) . '">' . esc_html__( 'Delete', 'lean-mail' ) . '</a></div>';
		if ( '' !== $row->body ) {
			echo '<div id="publishing-action"><a class="button button-primary" href="' . esc_url( self::action_url( 'resend', $row->id ) ) . '">' . esc_html_x( 'Resend', 'action: send the email again', 'lean-mail' ) . '</a></div>';
		}
		echo '<div class="clear"></div></div>';
		echo '</div>';
		if ( '' !== $row->body && '' !== $row->attachments ) {
			echo '<p class="description lean-mail-note">' . esc_html__( 'Resending does not include attachments.', 'lean-mail' ) . '</p>';
		}
		echo '</div></div></div>';

		echo '</div><br class="clear"></div>';
	}

	/**
	 * Nonced admin-post URL for a row action.
	 *
	 * @param string $action resend|delete.
	 * @param int    $id     Row ID.
	 * @return string
	 */
	public static function action_url( $action, $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=lean_mail_' . $action . '&id=' . absint( $id ) ), 'lean_mail_' . $action . '_' . absint( $id ) );
	}

	/**
	 * Sends a test email.
	 */
	public function handle_test() {
		$this->guard( 'lean_mail_test' );
		$to = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in guard().
		if ( ! is_email( $to ) ) {
			$this->redirect( array( 'tab' => 'test' ), 'error', __( 'Enter a valid email address.', 'lean-mail' ) );
		}
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name. */
		$subject = sprintf( __( 'Test email from %s', 'lean-mail' ), $site );
		$body    = '<p>' . esc_html__( 'This is a test email sent by Lean Mail. If you can read it, email delivery works.', 'lean-mail' ) . '</p><p>' . esc_html( home_url() ) . '</p>';
		$sent    = wp_mail( $to, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
		$this->redirect( array( 'tab' => 'test' ), $sent ? 'success' : 'error', self::outcome( $to, $sent ) );
	}

	/**
	 * Readable result of the last wp_mail() call.
	 *
	 * @param string $to   Recipient.
	 * @param bool   $sent wp_mail() result.
	 * @return string
	 */
	public static function outcome( $to, $sent ) {
		$last = Plugin::instance()->last;
		if ( $sent && isset( $last['status'] ) && 'skipped' === $last['status'] ) {
			/* translators: %s: recipient. */
			return sprintf( __( 'Email to %s was logged but not sent: delivery is disabled.', 'lean-mail' ), $to );
		}
		if ( $sent ) {
			$via = isset( $last['provider'] ) ? Plugin::instance()->provider_label( $last['provider'], ! empty( $last['fallback'] ) ) : '';
			/* translators: 1: recipient, 2: provider name. */
			return sprintf( __( 'Email sent to %1$s via %2$s.', 'lean-mail' ), $to, $via );
		}
		/* translators: %s: error message. */
		return sprintf( __( 'Sending failed: %s', 'lean-mail' ), isset( $last['error'] ) ? str_replace( "\n", ' | ', $last['error'] ) : __( 'Unknown error.', 'lean-mail' ) );
	}

	/**
	 * Resends a logged email (without attachments).
	 */
	public function handle_resend() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in guard().
		$this->guard( 'lean_mail_resend_' . $id );
		$row = Log::get( $id );
		if ( ! $row || '' === $row->body ) {
			$this->redirect( array( 'tab' => 'log' ), 'error', __( 'This email cannot be resent: its body was not stored.', 'lean-mail' ) );
		}
		$sent = wp_mail( $row->recipients, $row->subject, $row->body, explode( "\n", $row->headers ) );
		$this->redirect( array( 'tab' => 'log' ), $sent ? 'success' : 'error', self::outcome( $row->recipients, $sent ) );
	}

	/**
	 * Deletes one logged email.
	 */
	public function handle_delete() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified in guard().
		$this->guard( 'lean_mail_delete_' . $id );
		$this->redirect( array( 'tab' => 'log' ), 'success', $this->deleted_message( Log::delete( array( $id ) ) ) );
	}

	/**
	 * "N emails deleted."
	 *
	 * @param int $count Count.
	 * @return string
	 */
	private function deleted_message( $count ) {
		/* translators: %d: number of emails. */
		return sprintf( _n( '%d email deleted.', '%d emails deleted.', $count, 'lean-mail' ), $count );
	}

	/**
	 * Capability and nonce check.
	 *
	 * @param string $action Nonce action.
	 */
	private function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'lean-mail' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Stores a notice and redirects back to the screen.
	 *
	 * @param array  $args    Query args.
	 * @param string $type    success|error.
	 * @param string $message Message.
	 */
	private function redirect( array $args, $type, $message ) {
		set_transient( 'lean_mail_notice_' . get_current_user_id(), array( $type, $message ), MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url( $args ) );
		exit;
	}
}
