<?php

namespace Yoco\Integrations\Webhook;

use Yoco\Helpers\Logger;
use Yoco\Installations\InstallationsManager;
use Yoco\Integrations\Webhook\Vendors\WebhookSignatureValidator;

use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SignatureValidator extends WebhookSignatureValidator {

	public function __construct() {
		parent::__construct( $this->getSecret() );
	}

	/**
	 * Verify the signature of a webhook.
	 *
	 * Fails closed: without a stored secret for the active mode nothing can be verified, and an HMAC with an
	 * empty key is one anyone can compute.
	 *
	 * @param  string $webhookPayload Raw request body.
	 * @param  array  $webhookHeaders Webhook id, timestamp and signature headers.
	 *
	 * @return bool
	 */
	public function validate( string $webhookPayload, array $webhookHeaders ): bool {
		if ( ! $this->hasSecret() ) {
			yoco( Logger::class )->logError( 'Failed to verify webhook signature. No webhook secret is stored for the active mode.' );
			return false;
		}

		try {
			$this->verify( $webhookPayload, $webhookHeaders );

			return true;
		} catch ( \Throwable $th ) {
			yoco( Logger::class )->logError( sprintf( 'Failed to verify webhook signature. %s', $th->getMessage() ) );
			return false;
		}
	}

	public function getSecret(): string {
		$settings = get_option( 'woocommerce_class_yoco_wc_payment_gateway_settings', null );

		if ( ! isset( $settings['mode'] ) || ! is_string( $settings['mode'] ) ) {
			yoco( Logger::class )->logError( 'Invalid yoco gateway settings. Missing mode.' );
			return '';
		}

		/**
		 * @var InstallationsManager $installation
		 */
		$installation = yoco( InstallationsManager::class );

		return $installation->getWebhookSecret( $settings['mode'] );
	}
}
