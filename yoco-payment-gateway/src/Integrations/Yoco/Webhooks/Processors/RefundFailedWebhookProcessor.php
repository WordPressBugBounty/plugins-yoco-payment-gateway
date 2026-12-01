<?php

namespace Yoco\Integrations\Yoco\Webhooks\Processors;

use WC_Order;
use WP_REST_Response;
use Yoco\Gateway\Notes;
use Yoco\Helpers\Logger;
use Yoco\Integrations\Yoco\Webhooks\Models\WebhookPayload;

use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * RefundFailedWebhookProcessor
 */
class RefundFailedWebhookProcessor extends WebhookProcessor {

	/**
	 * WooCommerce Order.
	 *
	 * @var WC_Order|null
	 */
	private ?WC_Order $order = null;

	/**
	 * Process refund.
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
	 * Record the failed refund on the order, unless it is for a duplicate payment or the order is already refunded.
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
					__( 'Yoco: A refund for duplicate payment %1$s on checkout %2$s failed at Yoco.', 'yoco-payment-gateway' ),
					$payload->getPaymentId(),
					$payload->getCheckoutId()
				)
			);
			yoco( Logger::class )->logError( sprintf( 'Refund %1$s of duplicate payment %2$s on checkout %3$s failed, order #%4$s left unchanged. reason="%5$s"', $payload->getId(), $payload->getPaymentId(), $payload->getCheckoutId(), $this->order->get_id(), $payload->hasFailureReason() ? $payload->getFailureReason() : '' ) );

			return $this->sendSuccessResponse();
		}

		if ( 'refunded' === $this->order->get_status() ) {
			return $this->sendFailResponse( 403, sprintf( 'Order for checkout id %s is already refunded.', $payload->getCheckoutId() ) );
		}

		yoco( Notes::class )->addNote(
			$this->order,
			$payload->hasFailureReason()
			// translators: message.
			? sprintf( __( 'Yoco: %s', 'yoco-payment-gateway' ), $payload->getFailureReason() )
			: __( 'Yoco: Failed to refund the order.', 'yoco-payment-gateway' )
		);

		return $this->sendSuccessResponse();
	}
}
