<?php

namespace Yoco\Integrations\Webhook;

use Exception;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thrown when a webhook signature is to be verified and there is no key to verify it with.
 */
class MissingSecretException extends Exception {}
