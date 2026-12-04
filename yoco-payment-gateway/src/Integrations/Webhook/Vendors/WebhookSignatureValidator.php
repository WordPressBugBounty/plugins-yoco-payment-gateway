<?php

namespace Yoco\Integrations\Webhook\Vendors;

use Exception;
use Yoco\Helpers\Logger;
use Yoco\Integrations\Webhook\MissingSecretException;
use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @see https://github.com/svix/svix-webhooks/blob/main/php/src/Webhook.php
 */
class WebhookSignatureValidator {

	const SECRET_PREFIX = 'whsec_';
	const TOLERANCE     = 5 * 60;

	/**
	 * Shortest key a webhook secret can hold, in bytes. The keys Yoco issues are longer.
	 */
	const MIN_KEY_LENGTH = 24;
	private $secret;

	public function __construct( $secret ) {
		$this->secret = self::decodeSecret( $secret );
	}

	/**
	 * Turn a stored webhook secret into the key signatures are verified with.
	 *
	 * A webhook secret is `whsec_` followed by the base64 of a key of at least MIN_KEY_LENGTH bytes. Anything else
	 * is not a secret Yoco issued and gives no key: decoded leniently it would become a short or empty key that is
	 * easy to guess.
	 *
	 * @param  mixed $secret Stored webhook secret.
	 *
	 * @return string The key, or an empty string when the secret is not usable.
	 */
	public static function decodeSecret( $secret ): string {
		if ( ! is_string( $secret ) || 0 !== strpos( $secret, self::SECRET_PREFIX ) ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$key = base64_decode( substr( $secret, strlen( self::SECRET_PREFIX ) ), true );

		return is_string( $key ) && strlen( $key ) >= self::MIN_KEY_LENGTH ? $key : '';
	}

	public static function fromRaw( $secret ) {
		$obj         = new self( $secret );
		$obj->secret = $secret;
		return $obj;
	}

	/**
	 * Tell whether there is a key to verify signatures with.
	 *
	 * @return bool
	 */
	public function hasSecret(): bool {
		return is_string( $this->secret ) && '' !== $this->secret;
	}

	public function verify( $payload, $headers ) {
		if ( ! $this->hasSecret() ) {
			throw new MissingSecretException( 'Webhook Signature Validator has no secret' );
		}

		if (
			! isset( $headers['webhook_id'] )
			|| ! isset( $headers['webhook_timestamp'] )
			|| ! isset( $headers['webhook_signature'] )
		) {
			yoco( Logger::class )->logError( 'Webhook Signature Validator is missing required headers' );
			throw new Exception( 'Webhook Signature Validator is missing required headers' );
		}

		$msgId        = $headers['webhook_id'];
		$msgTimestamp = $headers['webhook_timestamp'];
		$msgSignature = $headers['webhook_signature'];

		$timestamp = self::verifyTimestamp( $msgTimestamp );

		$signature         = $this->sign( $msgId, $timestamp, $payload );
		$expectedSignature = explode( ',', $signature, 2 )[1];

		$passedSignatures = explode( ' ', $msgSignature );
		foreach ( $passedSignatures as $versionedSignature ) {
			$sigParts        = explode( ',', $versionedSignature, 2 );
			$version         = $sigParts[0];
			$passedSignature = $sigParts[1];

			if ( 0 !== strcmp( $version, 'v1' ) ) {
				continue;
			}

			if ( hash_equals( $expectedSignature, $passedSignature ) ) {
				return json_decode( $payload, true );
			}
		}
		yoco( Logger::class )->logError( 'Webhook no matching signature found' );
		throw new Exception( 'Webhook no matching signature found' );
	}

	public function sign( string $msgId, int $timestamp, string $payload ): string {
		if ( ! is_int( $timestamp ) ) {
			yoco( Logger::class )->logError( 'Invalid timestamp format' );
			throw new Exception( 'Invalid timestamp format' );
		}
		$toSign    = "{$msgId}.{$timestamp}.{$payload}";
		$hex_hash  = hash_hmac( 'sha256', $toSign, $this->secret );
		$signature = base64_encode( pack( 'H*', $hex_hash ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		return "v1,{$signature}";
	}

	private function verifyTimestamp( $timestampHeader ): int {
		$now       = time();
		$timestamp = intval( $timestampHeader, 10 );

		if ( $timestamp < ( $now - self::TOLERANCE ) ) {
			yoco( Logger::class )->logError( 'Webhook timestamp is too old' );
			throw new Exception( 'Webhook timestamp is too old' );
		}

		if ( $timestamp > ( $now + self::TOLERANCE ) ) {
			yoco( Logger::class )->logError( 'Webhook timestamp is too new' );
			throw new Exception( 'Webhook timestamp is too new' );
		}

		return $timestamp;
	}
}
