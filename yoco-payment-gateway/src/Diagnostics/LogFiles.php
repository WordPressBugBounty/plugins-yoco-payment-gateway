<?php

namespace Yoco\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the gateway's own WooCommerce log files.
 */
class LogFiles {

	/**
	 * Only logs written by Yoco\Helpers\Logger, never those of WooCommerce or other plugins.
	 */
	private const PREFIX = 'yoco-gateway-';

	private const SUFFIX = '.log';

	/**
	 * How much of the end of each file is read. A report holds far less, and log files can be large.
	 */
	private const TAIL_BYTES = 262144;

	private string $directory;

	/**
	 * @param string|null $directory Log directory with a trailing slash, the WooCommerce log directory by default.
	 */
	public function __construct( ?string $directory = null ) {
		$directory = $directory ?? self::woocommerceLogDirectory();

		$this->directory = '' === $directory ? '' : rtrim( $directory, '/\\' ) . '/';
	}

	/**
	 * Where WooCommerce writes its log files.
	 *
	 * WooCommerce 8.8 and later resolve the directory through LoggingUtil, which honours the
	 * `woocommerce_log_directory` filter; the WC_LOG_DIR constant is fixed when WooCommerce loads.
	 *
	 * @return string Empty when WooCommerce does not say.
	 */
	private static function woocommerceLogDirectory(): string {
		$logging_util = 'Automattic\\WooCommerce\\Utilities\\LoggingUtil';

		// @phpstan-ignore-next-line -- the class is missing before WooCommerce 8.8, the stubs describe a newer one.
		if ( is_callable( array( $logging_util, 'get_log_directory' ) ) ) {
			// False: do not create the directory when it is missing.
			return (string) call_user_func( array( $logging_util, 'get_log_directory' ), false );
		}

		// @phpstan-ignore-next-line -- reached on WooCommerce versions without LoggingUtil.
		return defined( 'WC_LOG_DIR' ) ? (string) WC_LOG_DIR : '';
	}

	/**
	 * Entries of all gateway logs, oldest first.
	 *
	 * @return array<int, array{timestamp: string, level: string, message: string, source: string}>
	 */
	public function entries(): array {
		if ( '' === $this->directory || ! is_dir( $this->directory ) ) {
			return array();
		}

		// Not glob(): a directory name holding pattern characters, such as "site[1]", would match nothing.
		$names = scandir( $this->directory );
		if ( ! is_array( $names ) ) {
			return array();
		}

		$files = array();
		foreach ( $names as $name ) {
			if ( 0 === strpos( $name, self::PREFIX ) && self::SUFFIX === substr( $name, -strlen( self::SUFFIX ) ) ) {
				$files[] = $this->directory . $name;
			}
		}

		$parser  = new LogParser();
		$entries = array();

		foreach ( $files as $file ) {
			if ( ! is_file( $file ) || ! is_readable( $file ) ) {
				continue;
			}

			// A report holds Report::MAX_ENTRIES at most, so no file can add more than that. Without this the
			// memory used grows with every log file WooCommerce still keeps.
			foreach ( array_slice( $parser->parse( $this->tail( $file ), $this->source( $file ) ), -Report::MAX_ENTRIES ) as $entry ) {
				$entries[] = $entry;
			}
		}

		// The level is part of the file name, so one moment in time is spread over several files.
		// The index keeps the file order for equal times: usort() is not stable before PHP 8.
		$order = array_keys( $entries );
		usort(
			$order,
			function ( int $a, int $b ) use ( $entries ) {
				$by_time = strcmp( $entries[ $a ]['timestamp'], $entries[ $b ]['timestamp'] );

				return 0 !== $by_time ? $by_time : $a <=> $b;
			}
		);

		return array_map( fn ( int $index ) => $entries[ $index ], $order );
	}

	/**
	 * Read the end of a file, from the start of a line.
	 *
	 * @param  string $file File path.
	 *
	 * @return string
	 */
	private function tail( string $file ): string {
		$size   = (int) filesize( $file );
		$offset = max( 0, $size - self::TAIL_BYTES );

		// The length bounds the read when the file grows after filesize().
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local log file, read with an offset and a length.
		$contents = (string) file_get_contents( $file, false, null, $offset, self::TAIL_BYTES );

		if ( $offset > 0 ) {
			// The read starts mid-line, drop what is left of that line.
			$line_end = strpos( $contents, "\n" );
			$contents = false === $line_end ? '' : substr( $contents, $line_end + 1 );
		}

		return $contents;
	}

	/**
	 * Name of the log a file belongs to: the file name without the hash WooCommerce adds.
	 *
	 * @param  string $file File path.
	 *
	 * @return string
	 */
	private function source( string $file ): string {
		return (string) preg_replace( '/(-[0-9a-f]{32})?\.log$/', '', basename( $file ) );
	}
}
