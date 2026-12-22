<?php
/**
 * Message value object.
 *
 * @package LeanMail
 */

namespace LeanMail;

use PHPMailer\PHPMailer\PHPMailer;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's public API.

/**
 * One outgoing email, as parsed by core wp_mail(). Filter it with `lean_mail_message`.
 *
 * Address lists are lists of array( 'email' => string, 'name' => string ).
 * Attachments are lists of array( 'path', 'content', 'name', 'type', 'encoding', 'inline', 'cid' );
 * either 'path' (a file) or 'content' (a string) is set.
 */
final class Message {

	/**
	 * Recipients.
	 *
	 * @var array
	 */
	public $to = array();

	/**
	 * Carbon copy recipients.
	 *
	 * @var array
	 */
	public $cc = array();

	/**
	 * Blind carbon copy recipients.
	 *
	 * @var array
	 */
	public $bcc = array();

	/**
	 * Reply-To addresses.
	 *
	 * @var array
	 */
	public $reply_to = array();

	/**
	 * Sender address.
	 *
	 * @var string
	 */
	public $from_email = '';

	/**
	 * Sender name.
	 *
	 * @var string
	 */
	public $from_name = '';

	/**
	 * Subject.
	 *
	 * @var string
	 */
	public $subject = '';

	/**
	 * HTML body ('' for plain text mail).
	 *
	 * @var string
	 */
	public $html = '';

	/**
	 * Plain text body (or the text alternative of an HTML mail).
	 *
	 * @var string
	 */
	public $text = '';

	/**
	 * Optional iCalendar alternative supplied by PHPMailer.
	 *
	 * @var string
	 */
	public $ical = '';

	/**
	 * Content type for non-HTML mail (text/plain, or a raw multipart type set by the caller).
	 *
	 * @var string
	 */
	public $content_type = 'text/plain';

	/**
	 * Character set.
	 *
	 * @var string
	 */
	public $charset = 'UTF-8';

	/**
	 * Custom headers: list of array( name, value ).
	 *
	 * @var array
	 */
	public $headers = array();

	/**
	 * Attachments and inline images.
	 *
	 * @var array
	 */
	public $attachments = array();

	/**
	 * The PHPMailer instance core wp_mail() populated, when there is one.
	 *
	 * @var PHPMailer|null
	 */
	private $mailer;

	/**
	 * Builds a message from a PHPMailer instance populated by core wp_mail().
	 *
	 * @param PHPMailer $mailer Populated mailer.
	 * @return self
	 */
	public static function from_phpmailer( PHPMailer $mailer ) {
		$pairs = static function ( $items ) {
			return array_values(
				array_map(
					static function ( $item ) {
						return array(
							'email' => (string) $item[0],
							'name'  => isset( $item[1] ) ? preg_replace( '/^"(.*)"$/', '$1', (string) $item[1] ) : '',
						);
					},
					$items
				)
			);
		};

		$message             = new self();
		$message->mailer     = $mailer;
		$message->to         = $pairs( $mailer->getToAddresses() );
		$message->cc         = $pairs( $mailer->getCcAddresses() );
		$message->bcc        = $pairs( $mailer->getBccAddresses() );
		$message->reply_to   = $pairs( $mailer->getReplyToAddresses() );
		$message->from_email = $mailer->From;
		$message->from_name  = $mailer->FromName;
		$message->subject    = $mailer->Subject;
		$message->charset    = $mailer->CharSet;
		$message->ical       = $mailer->Ical;

		if ( 'text/html' === strtolower( $mailer->ContentType ) ) {
			$message->html = $mailer->Body;
			$message->text = $mailer->AltBody;
		} else {
			$message->text         = $mailer->Body;
			$message->content_type = $mailer->ContentType;
		}

		foreach ( $mailer->getCustomHeaders() as $header ) {
			$message->headers[] = array( $header[0], $header[1] );
		}

		foreach ( $mailer->getAttachments() as $item ) {
			$message->attachments[] = array(
				'path'     => $item[5] ? '' : $item[0],
				'content'  => $item[5] ? $item[0] : null,
				'name'     => $item[2],
				'type'     => $item[4],
				'encoding' => $item[3],
				'inline'   => 'inline' === $item[6],
				'cid'      => $item[7],
			);
		}
		return $message;
	}

	/**
	 * The PHPMailer instance this message came from, if any.
	 *
	 * @return PHPMailer|null
	 */
	public function mailer() {
		return $this->mailer;
	}

	/**
	 * Resets a PHPMailer instance and fills it with this message.
	 *
	 * Leaves transport settings and properties set by other plugins (Sender, DKIM, ...) alone.
	 *
	 * @param PHPMailer $mailer Mailer.
	 * @throws \PHPMailer\PHPMailer\Exception When an address or attachment is invalid.
	 */
	public function apply_to( PHPMailer $mailer ) {
		$mailer->clearAllRecipients();
		$mailer->clearAttachments();
		$mailer->clearCustomHeaders();
		$mailer->clearReplyTos();
		$mailer->setFrom( $this->from_email, $this->from_name, false );

		foreach ( array(
			'to'       => 'addAddress',
			'cc'       => 'addCC',
			'bcc'      => 'addBCC',
			'reply_to' => 'addReplyTo',
		) as $list => $method ) {
			foreach ( $this->$list as $address ) {
				$mailer->$method( $address['email'], $address['name'] );
			}
		}

		$mailer->Subject = $this->subject;
		$mailer->CharSet = $this->charset;
		$mailer->Ical    = $this->ical;
		$mailer->AltBody = '';
		if ( '' !== $this->html ) {
			$mailer->isHTML( true );
			$mailer->Body    = $this->html;
			$mailer->AltBody = $this->text;
		} else {
			$mailer->isHTML( false );
			$mailer->ContentType = $this->content_type;
			$mailer->Body        = $this->text;
		}

		foreach ( $this->headers as $header ) {
			$mailer->addCustomHeader( $header[0], $header[1] );
		}

		foreach ( $this->attachments as $item ) {
			$encoding = $item['encoding'] ? $item['encoding'] : PHPMailer::ENCODING_BASE64;
			if ( '' !== $item['path'] ) {
				if ( $item['inline'] ) {
					$mailer->addEmbeddedImage( $item['path'], $item['cid'], $item['name'], $encoding, $item['type'], 'inline' );
				} else {
					$mailer->addAttachment( $item['path'], $item['name'], $encoding, $item['type'] );
				}
			} elseif ( $item['inline'] ) {
				$mailer->addStringEmbeddedImage( (string) $item['content'], $item['cid'], $item['name'], $encoding, $item['type'], 'inline' );
			} else {
				$mailer->addStringAttachment( (string) $item['content'], $item['name'], $encoding, $item['type'] );
			}
		}
	}

	/**
	 * The full RFC 5322 message (without a Bcc header), for raw-MIME APIs.
	 *
	 * @return string
	 * @throws \PHPMailer\PHPMailer\Exception When the message cannot be built.
	 */
	public function to_mime() {
		$mailer = new PHPMailer( true );
		$mailer->isSMTP(); // Includes To and Subject headers and leaves Bcc out.
		$mailer->XMailer = ' ';
		$this->apply_to( $mailer );
		$mailer->preSend();
		return $mailer->getSentMIMEMessage();
	}

	/**
	 * Raw content of an attachment.
	 *
	 * @param array $item Attachment.
	 * @return string
	 */
	public static function attachment_content( array $item ) {
		if ( '' === $item['path'] ) {
			return (string) $item['content'];
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file passed to wp_mail().
		$content = is_readable( $item['path'] ) ? file_get_contents( $item['path'] ) : false;
		return false === $content ? '' : $content;
	}

	/**
	 * Attachment MIME type, guessed from the name when empty.
	 *
	 * @param array $item Attachment.
	 * @return string
	 */
	public static function attachment_type( array $item ) {
		return $item['type'] ? $item['type'] : PHPMailer::filenameToType( $item['name'] );
	}

	/**
	 * "Name <email>", quoting the name when needed.
	 *
	 * @param array $address Address.
	 * @return string
	 */
	public static function format( array $address ) {
		if ( '' === $address['name'] ) {
			return $address['email'];
		}
		$name = preg_match( '/[()<>\[\]:;@\\\\,."]/', $address['name'] ) ? '"' . addcslashes( $address['name'], '"\\' ) . '"' : $address['name'];
		return $name . ' <' . $address['email'] . '>';
	}

	/**
	 * Comma-separated formatted address list.
	 *
	 * @param array $addresses Addresses.
	 * @return string
	 */
	public static function format_list( array $addresses ) {
		return implode( ', ', array_map( array( __CLASS__, 'format' ), $addresses ) );
	}

	/**
	 * The sender as an address pair.
	 *
	 * @return array
	 */
	public function from() {
		return array(
			'email' => $this->from_email,
			'name'  => $this->from_name,
		);
	}

	/**
	 * Every envelope recipient address (to, cc, bcc).
	 *
	 * @return string[]
	 */
	public function recipients() {
		return array_values( array_unique( wp_list_pluck( array_merge( $this->to, $this->cc, $this->bcc ), 'email' ) ) );
	}

	/**
	 * Header lines as wp_mail() accepts them (used by the log and Resend).
	 *
	 * @return string[]
	 */
	public function header_lines() {
		$lines = array( 'From: ' . self::format( $this->from() ) );
		foreach ( array(
			'Cc'       => $this->cc,
			'Bcc'      => $this->bcc,
			'Reply-To' => $this->reply_to,
		) as $name => $list ) {
			if ( $list ) {
				$lines[] = $name . ': ' . self::format_list( $list );
			}
		}
		$type    = '' !== $this->html ? 'text/html' : $this->content_type;
		$lines[] = 'Content-Type: ' . $type . ( false === strpos( $type, ';' ) ? '; charset=' . $this->charset : '' );
		foreach ( $this->headers as $header ) {
			$lines[] = $header[0] . ': ' . $header[1];
		}
		return $lines;
	}
}
