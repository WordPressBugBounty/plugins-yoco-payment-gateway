<?php

namespace Yoco\Integrations\Yoco\Webhooks\Processors;

use WC_Order;
use WP_REST_Response;
use Yoco\Gateway\Metadata;
use Yoco\Integrations\Yoco\Webhooks\Models\WebhookPayload;
use Yoco\Repositories\OrdersRepository;

use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WebhookProcessor
 */
abstract class WebhookProcessor {

	/**
	 * Send success response.
	 *
	 * @return WP_REST_Response
	 */
	protected function sendSuccessResponse(): WP_REST_Response {
		return new WP_REST_Response();
	}

	/**
	 * Send fail response.
	 *
	 * @param  int    $status HTTP status code.
	 * @param  string $description Message.
	 *
	 * @return WP_REST_Response
	 */
	protected function sendFailResponse( int $status, string $description = '' ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'description' => $description,
			),
			$status
		);
	}

	/**
	 * Get order by checkout ID.
	 *
	 * @param  string $checkoutId Yoco checkout ID.
	 *
	 * @return WC_Order|null
	 */
	protected function getOrderByCheckoutId( string $checkoutId ): ?WC_Order {
		return OrdersRepository::getByYocoCheckoutId( $checkoutId );
	}

	/**
	 * Tell whether the payload is about a payment other than the one that paid the order, a duplicate payment.
	 *
	 * @param  WC_Order       $order WooCommerce Order.
	 * @param  WebhookPayload $payload Payload.
	 *
	 * @return bool
	 */
	protected function isOfDuplicatePayment( WC_Order $order, WebhookPayload $payload ): bool {
		$order_payment_id = yoco( Metadata::class )->getOrderPaymentId( $order );

		return '' !== $order_payment_id && $payload->getPaymentId() !== $order_payment_id;
	}
}
