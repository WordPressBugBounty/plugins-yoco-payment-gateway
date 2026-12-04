<?php

namespace Yoco\Diagnostics;

use Yoco\Installation\Installation;
use Yoco\Installations\InstallationsManager;
use Yoco\Telemetry\Telemetry;

use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the diagnostics report sent to Yoco: an environment snapshot and the newest log entries.
 *
 * The limits mirror what the diagnostics API accepts, so a report is never refused for its size.
 */
class Report {

	public const MAX_ENTRIES = 200;

	public const MAX_MESSAGE_LENGTH = 2000;

	/**
	 * The API reads at most 256 KB, this leaves room for the snapshot and transport.
	 */
	public const MAX_BODY_BYTES = 200000;

	private const MAX_TIMESTAMP_LENGTH = 64;

	private const MAX_LEVEL_LENGTH = 16;

	private const MAX_SOURCE_LENGTH = 128;

	private const MAX_VERSION_LENGTH = 64;

	/**
	 * Build the report.
	 *
	 * @param  array $entries Log entries, oldest first.
	 *
	 * @return array{diagnostics: array, entries: array}
	 */
	public function build( array $entries ): array {
		$report = array(
			'diagnostics' => $this->snapshot(),
			'entries'     => array_map( array( $this, 'entry' ), array_slice( $entries, -self::MAX_ENTRIES ) ),
		);

		// The newest entries say what went wrong, so the oldest go first.
		while ( count( $report['entries'] ) > 0 && strlen( (string) self::encode( $report ) ) > self::MAX_BODY_BYTES ) {
			array_shift( $report['entries'] );
		}

		return $report;
	}

	/**
	 * Encode a report as the request body.
	 *
	 * @param  array $report Report.
	 *
	 * @return string|false
	 */
	public static function encode( array $report ) {
		// A log can hold bytes that are not valid UTF-8, substitute them rather than fail to encode.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- wp_json_encode() has no substitute flag handling before 5.3 and re-encodes on failure.
		return json_encode( $report, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
	}

	/**
	 * The environment the gateway runs in. Says whether a webhook secret is stored, never the secret.
	 *
	 * @return array
	 */
	private function snapshot(): array {
		$telemetry = yoco( Telemetry::class )->getObject();
		$mode      = (string) yoco( Installation::class )->getMode();

		return array(
			'pluginVersion'      => $this->cut( (string) $telemetry->getYocoPluginVersion(), self::MAX_VERSION_LENGTH ),
			'wordPressVersion'   => $this->cut( (string) $telemetry->getWpVersion(), self::MAX_VERSION_LENGTH ),
			'wooCommerceVersion' => $this->cut( (string) $telemetry->getWcVersion(), self::MAX_VERSION_LENGTH ),
			'phpVersion'         => $this->cut( (string) $telemetry->getPhpVersion(), self::MAX_VERSION_LENGTH ),
			'mode'               => $mode,
			'hasWebhookSecret'   => (bool) yoco( InstallationsManager::class )->hasWebhookSecret( $mode ),
		);
	}

	/**
	 * Bring one entry within the API's field lengths and mask anything that looks like a key.
	 *
	 * @param  array $entry Log entry.
	 *
	 * @return array
	 */
	private function entry( array $entry ): array {
		return array(
			'timestamp' => $this->cut( (string) ( $entry['timestamp'] ?? '' ), self::MAX_TIMESTAMP_LENGTH ),
			'level'     => $this->cut( (string) ( $entry['level'] ?? '' ), self::MAX_LEVEL_LENGTH ),
			'message'   => $this->cut( $this->mask( (string) ( $entry['message'] ?? '' ) ), self::MAX_MESSAGE_LENGTH ),
			'source'    => $this->cut( (string) ( $entry['source'] ?? '' ), self::MAX_SOURCE_LENGTH ),
		);
	}

	/**
	 * Mask what should not leave the site.
	 *
	 * The gateway does not log keys, this covers what an API error echoes back. Query strings of logged
	 * request URIs can hold order keys and password reset keys, and a debug dump of a checkout request holds
	 * the customer's email address.
	 *
	 * @param  string $text Text.
	 *
	 * @return string
	 */
	private function mask( string $text ): string {
		$masked = preg_replace(
			array(
				'/\b(sk|pk)_(test|live)_[A-Za-z0-9]+/',
				'/\bwhsec_[A-Za-z0-9+\/=_-]+/',
				'/^(REQUEST_URI: [^?\r\n]*)\?.*$/m',
				'/[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+/',
			),
			array( '$1_$2_****', 'whsec_****', '$1?****', '****@****' ),
			$text
		);

		return null === $masked ? '' : $masked;
	}

	/**
	 * Cut text to a number of characters.
	 *
	 * The API counts UTF-16 units, where a character outside the basic plane counts twice, so text holding
	 * such characters is cut to half the length.
	 *
	 * @param  string $text Text.
	 * @param  int    $length Maximum length.
	 *
	 * @return string
	 */
	private function cut( string $text, int $length ): string {
		if ( strlen( $text ) <= $length ) {
			return $text;
		}

		if ( ! function_exists( 'mb_substr' ) ) {
			return substr( $text, 0, $length );
		}

		// False means the text is not valid UTF-8 and could not be searched: assume the worst.
		if ( 0 !== preg_match( '/[\x{10000}-\x{10FFFF}]/u', $text ) ) {
			$length = intdiv( $length, 2 );
		}

		return mb_substr( $text, 0, $length, 'UTF-8' );
	}
}
