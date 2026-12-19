# Lean Mail

Send WordPress email through SMTP, Resend, Postmark, SendGrid, Mailgun, Brevo, Amazon SES, Mailjet or SparkPost. Fallback provider and email log included.

Requires at least 6.4 · Tested up to 7.2 · Requires PHP 7.4  
License: GPL-2.0-or-later

## Install

Download the [latest release](https://github.com/erikkubica/lean-mail/releases/latest) zip and upload it under Plugins › Add New, or with Composer:

```bash
composer config repositories.lean-mail vcs https://github.com/erikkubica/lean-mail
composer require erikkubica/lean-mail
```

## Description
Lean Mail delivers everything sent with `wp_mail()` through the provider you choose. It has no upsells, no tracking, no dashboards and no dependencies: one settings screen, one log, a few small files.

* **Providers:** SMTP, Resend, Postmark, SendGrid, Mailgun, Brevo (ex-Sendinblue), Amazon SES, Mailjet, SparkPost, or PHP `mail()`.
* **Fallback:** when the primary provider fails, the message goes out through a second one. The log shows which one delivered it.
* **From address:** replaces the `wordpress@…` default, or forces your sender even when a plugin (WooCommerce, forms…) sets its own.
* **Email log:** search, filter by status, view the message (HTML shown in a sandboxed frame), resend, delete. Old entries are purged daily. Attachments are listed by name, never stored.
* **wp-config.php first:** every setting can be set with a constant. Constants win, show read-only, and secrets set this way are never shown.
* **Staging-safe:** `LEAN_MAIL_DISABLE_DELIVERY` logs email without sending it.
* **WP-CLI:** send a test, check the configuration, list and purge the log.
* **Privacy:** personal data export and erasure cover the log.

### How it works
WordPress builds the message as usual: core `wp_mail()` parses headers, applies its filters (`wp_mail_from`, `wp_mail_content_type`…) and runs `phpmailer_init`. Lean Mail only replaces the final `send()` step of PHPMailer, so `wp_mail_succeeded` and `wp_mail_failed` fire from core exactly as they always do. API providers use `wp_remote_post()` (15 second timeout); SMTP uses core PHPMailer. Mailgun, Amazon SES and SparkPost receive the complete MIME message, so headers, inline images and attachments arrive exactly as WordPress built them.

## Installation
1. Upload the `lean-mail` folder to `/wp-content/plugins/` and activate it.
2. Go to Settings › Mail, choose a provider and fill in its settings (or define the constants below).
3. Send a test email from the same screen.

## Configuration with constants
Add any of these to `wp-config.php`. A constant always wins over the saved setting.

### General
* `LEAN_MAIL_PROVIDER` – `mail`, `smtp`, `resend`, `postmark`, `sendgrid`, `mailgun`, `brevo`, `ses`, `mailjet`, `sparkpost`.
* `LEAN_MAIL_FALLBACK_PROVIDER` – a second provider, used when the first fails.
* `LEAN_MAIL_FROM`, `LEAN_MAIL_FROM_NAME` – default sender.
* `LEAN_MAIL_FORCE_FROM` – always use the sender above (address and name). `LEAN_MAIL_FORCE_FROM_NAME` overrides the name part separately.
* `LEAN_MAIL_RETURN_PATH` – set the bounce address to the From address (SMTP, default true).
* `LEAN_MAIL_LOG` – keep the email log (default true).
* `LEAN_MAIL_LOG_DAYS` – days to keep log entries (default 30, 0 = forever).
* `LEAN_MAIL_LOG_BODY` – store message bodies (default true; needed to view and resend).
* `LEAN_MAIL_DISABLE_DELIVERY` – log email but never send it (staging).

### Provider settings
Every provider field can be set with `LEAN_MAIL_{PROVIDER}_{FIELD}`, for example `LEAN_MAIL_RESEND_API_KEY`. The common fields `API_KEY`, `DOMAIN` and `REGION` also have short forms: `LEAN_MAIL_API_KEY` applies to the primary provider and `LEAN_MAIL_FALLBACK_API_KEY` to the fallback.

* **SMTP:** `LEAN_MAIL_SMTP_HOST`, `LEAN_MAIL_SMTP_PORT`, `LEAN_MAIL_SMTP_ENCRYPTION` (`none`, `ssl`, `tls`), `LEAN_MAIL_SMTP_AUTOTLS`, `LEAN_MAIL_SMTP_AUTH`, `LEAN_MAIL_SMTP_USER`, `LEAN_MAIL_SMTP_PASS`. Authentication is used when a username is set.
* **SMTP DKIM signing (optional):** `LEAN_MAIL_DKIM_DOMAIN`, `LEAN_MAIL_DKIM_SELECTOR`, `LEAN_MAIL_DKIM_PRIVATE_KEY` (path to the key file, or the PEM key itself), `LEAN_MAIL_DKIM_PASSPHRASE`.
* **Resend:** `LEAN_MAIL_RESEND_API_KEY`.
* **Postmark:** `LEAN_MAIL_POSTMARK_API_KEY` (server API token), `LEAN_MAIL_POSTMARK_STREAM` (optional message stream).
* **SendGrid:** `LEAN_MAIL_SENDGRID_API_KEY`, `LEAN_MAIL_SENDGRID_REGION` (`global` or `eu`).
* **Mailgun:** `LEAN_MAIL_MAILGUN_API_KEY`, `LEAN_MAIL_MAILGUN_DOMAIN`, `LEAN_MAIL_MAILGUN_REGION` (`us` or `eu`).
* **Brevo:** `LEAN_MAIL_BREVO_API_KEY`.
* **Amazon SES:** `LEAN_MAIL_SES_ACCESS_KEY`, `LEAN_MAIL_SES_SECRET_KEY`, `LEAN_MAIL_SES_REGION` (for example `eu-central-1`). Requests are signed with AWS Signature Version 4.
* **Mailjet:** `LEAN_MAIL_MAILJET_API_KEY`, `LEAN_MAIL_MAILJET_SECRET_KEY`.
* **SparkPost:** `LEAN_MAIL_SPARKPOST_API_KEY`, `LEAN_MAIL_SPARKPOST_REGION` (`us` or `eu`).

Example:

`define( 'LEAN_MAIL_PROVIDER', 'resend' );
define( 'LEAN_MAIL_API_KEY', 're_xxxxxxxx' );
define( 'LEAN_MAIL_FROM', 'shop@example.com' );
define( 'LEAN_MAIL_FROM_NAME', 'Example Shop' );
define( 'LEAN_MAIL_FORCE_FROM', true );
define( 'LEAN_MAIL_FALLBACK_PROVIDER', 'smtp' );
define( 'LEAN_MAIL_SMTP_HOST', 'smtp.example.com' );
define( 'LEAN_MAIL_SMTP_USER', 'shop@example.com' );
define( 'LEAN_MAIL_SMTP_PASS', 'secret' );`

## Filters and actions
* `lean_mail_providers` (array `$providers`) – add or remove providers. Map an ID to a class that extends `LeanMail\Provider` and implements `id()`, `label()`, `fields()` and `send( Message $message ): Result`.
* `lean_mail_message` (`Message $message`) – change a message before delivery.
* `lean_mail_provider` (string `$provider_id`, `Message $message`) – choose the provider per message, for example by recipient.
* `lean_mail_log_enabled` (bool `$enabled`, `Message $message`) – skip logging for some messages.
* `lean_mail_log_body_limit` (int bytes, default 256 KB) – maximum stored body size.
* `lean_mail_log_per_page` (int, default 20) – log rows per page.
* `lean_mail_http_timeout` (int seconds, `$provider_id`) – API timeout (default 15) and SMTP timeout (default 30).
* `lean_mail_sent` action (`Message $message`, string `$provider_id`, `Result $result`) – after delivery.
* `lean_mail_failed` action (`Message $message`, array `$errors`) – after every provider failed. Core `wp_mail_failed` fires as well.

## WP-CLI
* `wp lean-mail test <to> [--subject=<subject>]` – send a test email.
* `wp lean-mail status` – show the effective configuration and where each value comes from (secrets are never printed).
* `wp lean-mail log list [--status=<sent|failed|skipped>] [--search=<text>] [--limit=<n>] [--format=<format>]` – list logged email.
* `wp lean-mail log purge [--days=<days>]` – delete entries older than N days (0 deletes all; default: the retention setting).

## Frequently Asked Questions
### Are attachments stored in the log?
No. Only their file names. Resending from the log sends the message without attachments.

### Where are API keys stored?
Preferably in wp-config.php as constants: they are never written to the database. Keys entered on the settings screen are stored in their own option (not autoloaded), **encrypted** with AES-256-GCM. The key is derived from your WordPress salts (`AUTH_KEY`/`AUTH_SALT`, `SECURE_AUTH_KEY`/`SECURE_AUTH_SALT`), so a database dump, backup or leak does not reveal them. Someone who can read wp-config.php can still decrypt them. If OpenSSL is missing they are only obfuscated (base64), and the settings screen says so.

If you change the salts, saved keys can no longer be decrypted: the settings screen asks you to enter them again. Values saved as plain text by earlier versions are encrypted automatically. The key material can be changed with the `lean_mail_key_material` filter.

### Does it work with WooCommerce?
Yes. WooCommerce sets its own sender; enable "Force from email" to replace it with yours.

## Changelog
### 1.1.0
* Settings split into Sender, Delivery, Fallback, Test and Log tabs; only the selected provider's fields are shown.
* Credentials saved in the database are encrypted (AES-256-GCM, keyed from the WordPress salts).
* Compact email view with a sidebar for Resend and Delete.
* Translations for 17 locales.

### 1.0.0
* Settings show only the selected provider and fallback; log options only when logging is on.
* Credentials are encrypted at rest.
* Email view with a sidebar (status, date, provider, recipients, Resend, Delete).
* First release.
