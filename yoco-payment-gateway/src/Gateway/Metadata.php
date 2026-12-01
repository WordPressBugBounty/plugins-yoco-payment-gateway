<?php

namespace Yoco\Gateway;

use WC_Order;
use WC_Abstract_Order;
use WC_Order_Refund;
use Yoco\Helpers\Logger;
use Yoco\Integrations\Yoco\Webhooks\Models\WebhookPayload;

use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Metadata {

	public const CHECKOUT_ID_ORDER_META_KEY = 'yoco_order_checkout_id';

	public const CHECKOUT_URL_ORDER_META_KEY = 'yoco_order_checkout_url';

	public const CHECKOUT_MODE_ORDER_META_KEY = 'yoco_order_checkout_mode';

	// One row per replaced checkout, a late payment on it still finds the order.
	public const PREVIOUS_CHECKOUT_ID_ORDER_META_KEY = 'yoco_order_previous_checkout_id';

	public const PAYMENT_ID_ORDER_META_KEY = 'yoco_order_payment_id';

	public const REFUND_ID_ORDER_META_KEY = 'yoco_order_refund_id';

	public const UNAUTHORIZED_NOTE_ORDER_META_KEY = 'yoco_order_unauthorized_note';

	public const MISSING_KEY_NOTE_ORDER_META_KEY = 'yoco_order_missing_key_note';

	public function __construct() {
		add_action( 'yoco_payment_gateway/checkout/created', array( $this, 'updateOrderCheckoutMeta' ), 10, 2 );
		add_action( 'yoco_payment_gateway/payment/completed', array( $this, 'updateOrderPaymentId' ), 10, 2 );
		add_action( 'yoco_payment_gateway/order/refunded', array( $this, 'updateOrderRefundId' ), 10, 2 );
	}

	public function updateOrderCheckoutMeta( WC_Order $order, array $data ): void {
		// Read the checkout ID this write overwrites from the database, a concurrent "Pay for order" may have stored one since the order was loaded.
		$order->read_meta_data( true );
		$overwritten_checkout_id = $this->getOrderCheckoutId( $order );

		if ( '' !== $overwritten_checkout_id && $overwritten_checkout_id !== $data['id'] ) {
			$order->add_meta_data( self::PREVIOUS_CHECKOUT_ID_ORDER_META_KEY, $overwritten_checkout_id, false );
			// Restart WooCommerce's unpaid order cancel window with the new checkout, the first save below persists it.
			$order->set_date_modified( time() );
		}

		$this->updateOrderMeta( $order, self::CHECKOUT_ID_ORDER_META_KEY, $data['id'] );
		$this->updateOrderMeta( $order, self::CHECKOUT_MODE_ORDER_META_KEY, $data['processingMode'] );
		$this->updateOrderMeta( $order, self::CHECKOUT_URL_ORDER_META_KEY, $data['redirectUrl'] );
	}

	/**
	 * Make the checkout that took the payment the order's current checkout, so refunds go to it, and note it on the order.
	 *
	 * @param  WC_Order    $order WC Order.
	 * @param  string      $checkout_id Yoco checkout ID that took the payment.
	 * @param  string|null $mode Processing mode of the payment, `live` or `test`, kept as stored when invalid.
	 *
	 * @return void
	 */
	public function promoteOrderCheckout( WC_Order $order, string $checkout_id, ?string $mode ): void {
		// Read the current checkout from the database, a concurrent "Pay for order" may have replaced it since the order was loaded.
		$order->read_meta_data( true );
		$replaced_checkout_id = $this->getOrderCheckoutId( $order );

		if ( '' === $checkout_id || $replaced_checkout_id === $checkout_id ) {
			return;
		}

		$order->delete_meta_data_value( self::PREVIOUS_CHECKOUT_ID_ORDER_META_KEY, $checkout_id );

		if ( '' !== $replaced_checkout_id && ! in_array( $replaced_checkout_id, $this->getOrderPreviousCheckoutIds( $order ), true ) ) {
			$order->add_meta_data( self::PREVIOUS_CHECKOUT_ID_ORDER_META_KEY, $replaced_checkout_id, false );
		}

		$order->delete_meta_data( self::CHECKOUT_URL_ORDER_META_KEY );

		if ( in_array( $mode, Credentials::MODES, true ) ) {
			$order->update_meta_data( self::CHECKOUT_MODE_ORDER_META_KEY, $mode );
		} else {
			yoco( Logger::class )->logWarning( sprintf( 'Payment webhook for checkout %1$s of order #%2$s has no valid mode, kept mode "%3$s".', $checkout_id, $order->get_id(), $this->getOrderCheckoutMode( $order ) ) );
		}

		// Written without updateOrderMeta(): its checkout ID action adds the note for a newly created checkout, the note below tells the merchant about the promotion.
		$order->update_meta_data( self::CHECKOUT_ID_ORDER_META_KEY, $checkout_id );
		$order->save_meta_data();
		$order->save();

		$order->add_order_note(
			sprintf(
				// translators: 1: Yoco checkout ID that took the payment, 2: Yoco checkout ID it replaces as the order's current checkout.
				__( 'Yoco: Payment received on previous checkout %1$s; it is now the order\'s current checkout, replacing checkout %2$s.', 'yoco-payment-gateway' ),
				$checkout_id,
				$replaced_checkout_id
			)
		);

		yoco( Logger::class )->logInfo( sprintf( 'Checkout %1$s took the payment of order #%2$s and is now its current checkout, replacing checkout "%3$s".', $checkout_id, $order->get_id(), $replaced_checkout_id ) );
	}

	/**
	 * Get the IDs of the checkouts the order's current checkout replaced.
	 *
	 * @param  WC_Order $order WC Order.
	 *
	 * @return string[]
	 */
	public function getOrderPreviousCheckoutIds( WC_Order $order ): array {
		$ids = array();

		foreach ( (array) $order->get_meta( self::PREVIOUS_CHECKOUT_ID_ORDER_META_KEY, false ) as $meta ) {
			if ( isset( $meta->value ) && is_string( $meta->value ) ) {
				$ids[] = $meta->value;
			}
		}

		return $ids;
	}

	public function getOrderCheckoutId( WC_Order $order ): string {
		return $this->getOrderMeta( $order, self::CHECKOUT_ID_ORDER_META_KEY );
	}

	public function getOrderCheckoutUrl( WC_Order $order ): string {
		return $this->getOrderMeta( $order, self::CHECKOUT_URL_ORDER_META_KEY );
	}

	public function getOrderCheckoutMode( WC_Order $order ): string {
		return $this->getOrderMeta( $order, self::CHECKOUT_MODE_ORDER_META_KEY );
	}

	public function updateOrderPaymentId( WC_Order $order, $payload ): void {
		$order_payment_id = $this->getOrderPaymentId( $order );
		$payment_id       = $payload instanceof WebhookPayload ? $payload->getPaymentId() : $payload;
		if ( $order_payment_id && $order_payment_id === $payment_id ) {
			return;
		}

		$this->updateOrderMeta( $order, self::PAYMENT_ID_ORDER_META_KEY, $payment_id );
	}

	public function getOrderPaymentId( WC_Order $order ): string {
		return $this->getOrderMeta( $order, self::PAYMENT_ID_ORDER_META_KEY );
	}

	public function updateOrderRefundId( WC_Abstract_Order $order, array $data ): void {
		if ( ! isset( $data['refundId'] ) ) {
			return;
		}

		if ( $order instanceof WC_Order_Refund ) {
			$reason = $order->get_reason();
			if (
				false === strpos( $reason, 'Refund ID (' )
				&& false === strpos( $reason, $data['refundId'] )
			) {
				$order->set_reason( $reason . '. Refund ID (' . $data['refundId'] . ')' );
				$order->save();
			}
		}

		$refund_id = $this->getOrderRefundId( $order );
		if ( $refund_id && $refund_id === $data['refundId'] ) {
			return;
		}

		$this->updateOrderMeta( $order, self::REFUND_ID_ORDER_META_KEY, $data['refundId'] );
	}

	public function getOrderRefundId( WC_Abstract_Order $order ): string {
		return $this->getOrderMeta( $order, self::REFUND_ID_ORDER_META_KEY );
	}

	/**
	 * Tell whether the order already has the unauthorized status check note.
	 *
	 * @param  WC_Order $order WC Order.
	 *
	 * @return bool
	 *
	 * @since 3.9.5
	 */
	public function hasOrderUnauthorizedNote( WC_Order $order ): bool {
		return 'yes' === $this->getOrderMeta( $order, self::UNAUTHORIZED_NOTE_ORDER_META_KEY );
	}

	/**
	 * Record that the order has the unauthorized status check note.
	 *
	 * @param  WC_Order $order WC Order.
	 *
	 * @return void
	 *
	 * @since 3.9.5
	 */
	public function markOrderUnauthorizedNote( WC_Order $order ): void {
		$this->updateOrderMeta( $order, self::UNAUTHORIZED_NOTE_ORDER_META_KEY, 'yes' );
	}

	/**
	 * Tell whether the order already has the missing secret key note.
	 *
	 * @param  WC_Order $order WC Order.
	 *
	 * @return bool
	 *
	 * @since 3.9.5
	 */
	public function hasOrderMissingKeyNote( WC_Order $order ): bool {
		return 'yes' === $this->getOrderMeta( $order, self::MISSING_KEY_NOTE_ORDER_META_KEY );
	}

	/**
	 * Record that the order has the missing secret key note.
	 *
	 * @param  WC_Order $order WC Order.
	 *
	 * @return void
	 *
	 * @since 3.9.5
	 */
	public function markOrderMissingKeyNote( WC_Order $order ): void {
		$this->updateOrderMeta( $order, self::MISSING_KEY_NOTE_ORDER_META_KEY, 'yes' );
	}

	public function updateOrderMeta( WC_Abstract_Order $order, string $key, string $value ): void {
		$order->update_meta_data( $key, $value );
		$order->save_meta_data();
		$order->save();

		$action = ! empty( $this->getOrderMeta( $order, $key ) ) ? 'updated_successfully' : 'updated_unsuccessfully';

		do_action( "yoco_payment_gateway/order/meta/{$key}/{$action}", $order->get_id() );
	}

	public function getOrderMeta( WC_Abstract_Order $order, string $key ): string {
		$meta = $order->get_meta( $key, true );

		return is_string( $meta ) ? $meta : '';
	}
}
