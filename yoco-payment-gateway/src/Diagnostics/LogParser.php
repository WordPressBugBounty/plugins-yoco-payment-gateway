<?php

namespace Yoco\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns the text of a WooCommerce log file into entries.
 */
class LogParser {

	/**
	 * Start of a WooCommerce log line: ISO 8601 time, level, message.
	 */
	private const LINE = '/^(\d{4}-\d{2}-\d{2}T\S+)\s+([A-Za-z]+)\s(.*)$/';

	/**
	 * Parse log file contents.
	 *
	 * A line that does not start with a time belongs to the entry before it, such as the lines of a printed
	 * array. Text before the first time is kept as an entry of its own: the end of a file can start mid-entry.
	 *
	 * @param  string $contents Log file contents.
	 * @param  string $source Name of the log the contents come from.
	 *
	 * @return array<int, array{timestamp: string, level: string, message: string, source: string}>
	 */
	public function parse( string $contents, string $source ): array {
		$entries = array();
		$current = null;

		foreach ( preg_split( '/\r\n|\r|\n/', $contents ) as $line ) {
			if ( 1 === preg_match( self::LINE, $line, $matches ) ) {
				if ( null !== $current ) {
					$entries[] = $current;
				}

				$current = array(
					'timestamp' => $matches[1],
					'level'     => strtolower( $matches[2] ),
					'message'   => $matches[3],
					'source'    => $source,
				);
				continue;
			}

			if ( null === $current ) {
				if ( '' === trim( $line ) ) {
					continue;
				}

				$current = array(
					'timestamp' => '',
					'level'     => 'unknown',
					'message'   => $line,
					'source'    => $source,
				);
				continue;
			}

			$current['message'] .= "\n" . $line;
		}

		if ( null !== $current ) {
			$entries[] = $current;
		}

		return array_map(
			function ( array $entry ) {
				$entry['message'] = rtrim( $entry['message'] );
				return $entry;
			},
			$entries
		);
	}
}
