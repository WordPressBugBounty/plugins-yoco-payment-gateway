<?php

namespace Yoco\Integrations\Yoco\Webhooks\Processors;

use WC_Order;
use WP_REST_Response;
use Yoco\Gateway\Metadata;
use Yoco\Helpers\Logger;
use Yoco\Integrations\Yoco\Webhooks\Models\WebhookPayload;

use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PaymentWebhookProcessor
 */
class PaymentWebhookProcessor extends WebhookProcessor {

	/**
	 * WooCommerce Order.
	 *
	 * @var WC_Order|null
	 */
	private ?WC_Order $order = null;

	/**
	 * Process payment.
	 *
	 * @param  WebhookPayload $payload Payload.
	 *
	 * @return WP_REST_Response
	 */
	public function process( WebhookPayload $payload ): WP_REST_Response {
		set_transient( 'yoco_webhook_processing', true, 10 );
		$this->order = $this->getOrderByCheckoutId( $payload->getCheckoutId() );
		if ( null === $this->order ) {
			return $this->sendFailResponse( 404, sprintf( 'No order found for CheckoutId %s.', $payload->getCheckoutId() ) );
		}

		if ( get_transient( 'yoco_order_processing_' . $this->order->get_id() ) ) {
			return $this->sendFailResponse( 409, sprintf( 'Order #%s processing already started.', $this->order->get_id() ) );
		}

		return $this->processOrderPayment( $payload );
	}

	/**
	 * Process the payment for the order, unless the order already holds a payment.
	 *
	 * @param  WebhookPayload $payload Payload.
	 *
	 * @return WP_REST_Response
	 */
	private function processOrderPayment( WebhookPayload $payload ): WP_REST_Response {
		$order_payment_id = yoco( Metadata::class )->getOrderPaymentId( $this->order );

		if ( $payload->getPaymentId() === $order_payment_id ) {
			delete_transient( 'yoco_order_processing_' . $this->order->get_id() );
			return $this->sendSuccessResponse();
		}

		// The order is already paid by another Yoco payment, such as a late payment on a replaced checkout.
		// Keep the first payment, Yoco support handles the duplicate.
		if ( '' !== $order_payment_id ) {
			$this->order->add_order_note(
				sprintf(
					// translators: 1: Yoco payment ID of this webhook, 2: Yoco checkout ID, 3: Yoco payment ID stored on the order.
					__( 'Yoco: Duplicate payment %1$s on checkout %2$s. This order is already paid by %3$s. Contact Yoco support about duplicate payment %1$s on checkout %2$s.', 'yoco-payment-gateway' ),
					$payload->getPaymentId(),
					$payload->getCheckoutId(),
					$order_payment_id
				)
			);
			yoco( Logger::class )->logError( sprintf( 'Duplicate payment %1$s on checkout %2$s for order #%3$s, already paid by %4$s.', $payload->getPaymentId(), $payload->getCheckoutId(), $this->order->get_id(), $order_payment_id ) );

			delete_transient( 'yoco_order_processing_' . $this->order->get_id() );
			return $this->sendSuccessResponse();
		}

		return $this->completeOrderPayment( $payload );
	}

	/**
	 * Complete the order with the payment.
	 *
	 * @param  WebhookPayload $payload Payload.
	 *
	 * @return WP_REST_Response
	 */
	private function completeOrderPayment( WebhookPayload $payload ): WP_REST_Response {
		// A late payment on a replaced checkout: refunds go to the checkout that holds the payment.
		if ( $payload->getCheckoutId() !== yoco( Metadata::class )->getOrderCheckoutId( $this->order ) ) {
			yoco( Metadata::class )->promoteOrderCheckout( $this->order, $payload->getCheckoutId(), $payload->getMode() );
		}

		if (
			$this->order->get_transaction_id() !== $payload->getPaymentId()
			&& true === $this->order->payment_complete( $payload->getPaymentId() )
		) {
			/**
			* Fires an action hook after a Yoco payment has been completed for an order.
			*
			* @param WC_Order $order   The order object.
			* @param string   $payload Yoco Payment data.
			*
			* @since 1.0.0
			*/
			do_action( 'yoco_payment_gateway/payment/completed', $this->order, $payload );

			delete_transient( 'yoco_order_processing_' . $this->order->get_id() );
			return $this->sendSuccessResponse();
		} else {
			yoco( Logger::class )->logError( sprintf( 'Failed to complete payment of order #%s.', $this->order->get_id() ) );

			return $this->sendFailResponse( 409, sprintf( 'Failed to complete payment of order #%s.', $this->order->get_id() ) );
		}
	}
}
