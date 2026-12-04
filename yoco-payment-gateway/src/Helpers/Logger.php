<?php

namespace Yoco\Helpers;

use WC_Log_Levels;
use Yoco\Installation\Installation;
use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Logger {

	public function logError( $message, array $context = array() ): void {
		$this->log( WC_Log_Levels::ERROR, $message, $context );
	}

	public function logWarning( $message, array $context = array() ): void {
		$this->log( WC_Log_Levels::WARNING, $message, $context );
	}

	public function logInfo( $message, array $context = array() ): void {
		$this->log( WC_Log_Levels::INFO, $message, $context );
	}

	private function isDebugLogEnabled(): bool {
		return ( defined( 'YOCO_DEBUG_LOG' ) && true === YOCO_DEBUG_LOG ) || yoco( Installation::class )->isDebugEnabled();
	}

	private function log( string $level, $message, $context = array() ): void {
		if ( ! $this->isDebugLogEnabled() ) {
			return;
		}

		$context = wp_parse_args(
			$context,
			array(
				'source' => 'yoco-gateway-v' . YOCO_PLUGIN_VERSION . '-' . $level . '-' . yoco( Installation::class )->getMode() . '_mode',
			)
		);

		if ( ! is_scalar( $message ) ) {
			$message = wc_print_r( $message, true );
		}

		$logger = wc_get_logger();
		$logger->log( $level, $message, $context );
	}
}
