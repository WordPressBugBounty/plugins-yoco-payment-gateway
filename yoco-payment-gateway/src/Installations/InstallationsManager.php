<?php

namespace Yoco\Installations;

use Yoco\Integrations\Webhook\Vendors\WebhookSignatureValidator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class InstallationsManager {

	public const INSTALLATION_ID_OPTION_LIVE_KEY = 'yoco_payment_gateway_installation_live_id';

	public const INSTALLATION_ID_OPTION_TEST_KEY = 'yoco_payment_gateway_installation_test_id';

	public const WEBHOOK_SECRET_OPTION_LIVE_KEY = 'yoco_payment_gateway_live_webhook_secret';

	public const WEBHOOK_SECRET_OPTION_TEST_KEY = 'yoco_payment_gateway_test_webhook_secret';

	public function getInstallationId( string $mode ): string {
		$key = 'live' === $mode ? self::INSTALLATION_ID_OPTION_LIVE_KEY : self::INSTALLATION_ID_OPTION_TEST_KEY;

		return $this->readStringOption( $key );
	}

	public function hasInstallationId( string $mode ): bool {
		return ! empty( $this->getInstallationId( $mode ) );
	}

	public function getWebhookSecret( string $mode ): string {
		$key = 'live' === $mode ? self::WEBHOOK_SECRET_OPTION_LIVE_KEY : self::WEBHOOK_SECRET_OPTION_TEST_KEY;

		return $this->readStringOption( $key );
	}

	/**
	 * Tell whether the mode has a webhook secret that webhooks can be verified with.
	 *
	 * The same rule the webhook validator applies, so the gateway is never offered at checkout with a stored
	 * value every webhook would be rejected against.
	 *
	 * @param  string $mode Gateway mode, `live` or `test`.
	 *
	 * @return bool
	 */
	public function hasWebhookSecret( string $mode ): bool {
		return '' !== WebhookSignatureValidator::decodeSecret( $this->getWebhookSecret( $mode ) );
	}

	/**
	 * Read an option that has to be a string.
	 *
	 * Not cached here: WordPress caches options per request, and a second cache went stale when the option was
	 * saved and returned one mode's value for the other. Anything but a string counts as not stored, so a
	 * corrupted option can never turn into a usable webhook key.
	 *
	 * @param  string $key Option name.
	 *
	 * @return string
	 */
	private function readStringOption( string $key ): string {
		$value = get_option( $key, '' );

		return is_string( $value ) ? $value : '';
	}
}
