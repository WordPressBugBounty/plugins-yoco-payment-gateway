<?php

namespace Yoco\Integrations\Yoco\Webhooks\Processors;

use WC_Order;
use WP_REST_Response;
use Yoco\Helpers\Logger;
use Yoco\Integrations\Yoco\Requests\Refund;
use Yoco\Integrations\Yoco\Webhooks\Models\WebhookPayload;

use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RefundSucceededWebhookProcessor
 */
class RefundSucceededWebhookProcessor extends WebhookProcessor {

	/**
	 * WooCommerce Order.
	 *
	 * @var WC_Order|null
	 */
	private ?WC_Order $order = null;

	/**
	 * Process refound.
	 *
	 * @param  WebhookPayload $payload Payload.
	 *
	 * @return WP_REST_Response
	 */
	public function process( WebhookPayload $payload ): WP_REST_Response {
		$this->order = $this->getOrderByCheckoutId( $payload->getCheckoutId() );
		if ( null === $this->order ) {
			return $this->sendFailResponse( 403, sprintf( 'Could not find the order for checkout id %s.', $payload->getCheckoutId() ) );
		}

		return $this->processOrderRefund( $payload );
	}

	/**
	 * Record the refund on the order, unless it is for a duplicate payment or the order is already refunded.
	 *
	 * @param  WebhookPayload $payload Payload.
	 *
	 * @return WP_REST_Response
	 */
	private function processOrderRefund( WebhookPayload $payload ): WP_REST_Response {
		// Yoco support refunds duplicate payments, the order keeps the payment that paid it.
		if ( $this->isOfDuplicatePayment( $this->order, $payload ) ) {
			$this->order->add_order_note(
				sprintf(
					// translators: 1: Yoco payment ID, 2: Yoco checkout ID.
					__( 'Yoco: A refund for duplicate payment %1$s on checkout %2$s was processed by Yoco.', 'yoco-payment-gateway' ),
					$payload->getPaymentId(),
					$payload->getCheckoutId()
				)
			);
			yoco( Logger::class )->logInfo( sprintf( 'Refund %1$s of duplicate payment %2$s on checkout %3$s succeeded, order #%4$s left unchanged.', $payload->getId(), $payload->getPaymentId(), $payload->getCheckoutId(), $this->order->get_id() ) );

			return $this->sendSuccessResponse();
		}

		if ( 'refunded' === $this->order->get_status() ) {
			yoco( Logger::class )->logInfo( sprintf( 'Order #%s is already refunded, no need to update the order', $this->order->get_id() ) );

			return $this->sendSuccessResponse();
		}

		return $this->refundOrder( $payload );
	}

	/**
	 * Refund the order at WooCommerce.
	 *
	 * @param  WebhookPayload $payload Payload.
	 *
	 * @return WP_REST_Response
	 */
	private function refundOrder( WebhookPayload $payload ): WP_REST_Response {
		try {
			$request = new Refund();
			$refund  = $request->refund( $this->order, $payload );

			if ( 'completed' === $refund->get_status() ) {
				return $this->sendSuccessResponse();
			} else {
				yoco( Logger::class )->logError( sprintf( 'Failed to complete refund of order #%s - wrong order status.', $this->order->get_id() ) );

				return $this->sendFailResponse( 403, sprintf( 'Failed to complete refund of order #%s - wrong order status.', $this->order->get_id() ) );
			}
		} catch ( \Throwable $th ) {
			yoco( Logger::class )->logError( sprintf( 'Failed to complete refund of order #%s.', $this->order->get_id() ) );

			return $this->sendFailResponse( 403, sprintf( 'Failed to complete refund of order #%s.', $this->order->get_id() ) );
		}
	}
}
