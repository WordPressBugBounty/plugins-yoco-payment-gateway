<?php

namespace Yoco\Diagnostics;

use Exception;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thrown when a diagnostics report cannot be sent to Yoco or Yoco does not accept it.
 */
class RequestException extends Exception {}
