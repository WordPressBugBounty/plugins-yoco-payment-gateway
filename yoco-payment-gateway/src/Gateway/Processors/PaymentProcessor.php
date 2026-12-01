<?php

namespace Yoco\Gateway\Processors;

use Exception;
use WC_Order;
use Yoco\Gateway\Metadata;
use Yoco\Gateway\Payment\Request;
use Yoco\Helpers\Logger;
use Yoco\Helpers\MoneyFormatter as Money;

use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PaymentProcessor {

	// The only status that is safe to replace with a new checkout, any other status reuses the stored checkout.
	private const REPLACE_STATUS = 'expired';

	/**
	 * Process payment.
	 *
	 * @param  WC_Order $order Woo Order.
	 *
	 * @return array
	 */
	public static function process( WC_Order $order ): array {
		try {
			if ( 200 > yoco( Money::class )->format( $order->get_total() ) ) {
				// translators: order total.
				wc_add_notice( sprintf( __( 'A minimum order of R2.00 is required to proceed. Your order total is %s.', 'yoco-payment-gateway' ), $order->get_formatted_order_total() ), 'error' );

				return array(
					'result'  => 'failure',
					// translators: order total.
					'message' => sprintf( __( 'A minimum order of R2.00 is required to proceed. Your order total is %s.', 'yoco-payment-gateway' ), $order->get_formatted_order_total() ),
				);
			}

			$metadata            = yoco( Metadata::class );
			$stored_checkout_url = $metadata->getOrderCheckoutUrl( $order );
			$stored_checkout_id  = $metadata->getOrderCheckoutId( $order );

			$checkout_redirect = self::resolveStoredCheckout( $order );

			if ( null === $checkout_redirect ) {
				// A stored checkout is only let through when it is expired.
				$expired_checkout_id = empty( $stored_checkout_url ) ? '' : $stored_checkout_id;
				$checkout_redirect   = self::createCheckout( $order, $expired_checkout_id );
			}

			return $checkout_redirect;
		} catch ( \Throwable $th ) {
			yoco( Logger::class )->logError( sprintf( 'Yoco: ERROR: Failed to request for payment: "%s".', $th->getMessage() ) );

			wc_add_notice( __( 'Your order could not be processed by Yoco - please try again later.', 'yoco-payment-gateway' ), 'error' );

			return array(
				'result'  => 'failure',
				'message' => __( 'Your order could not be processed by Yoco - please try again later.', 'yoco-payment-gateway' ),
			);
		}
	}

	/**
	 * Create a Yoco checkout for the order.
	 *
	 * @param  WC_Order $order Woo Order.
	 * @param  string   $expired_checkout_id Expired checkout the new checkout replaces, empty when there is none.
	 *
	 * @return array Redirect response.
	 *
	 * @throws Exception When the checkout request fails.
	 */
	private static function createCheckout( WC_Order $order, string $expired_checkout_id ): array {
		$response = ( new Request( $order ) )->send();

		if ( ! in_array( (int) $response['code'], array( 200, 201, 202 ), true ) ) {
			self::logCheckoutRequestFailure( $response );

			throw new Exception( sprintf( 'Failed to request checkout. %s', $response['message'] ?? '' ) );
		}

		do_action( 'yoco_payment_gateway/checkout/created', $order, $response['body'] );

		yoco( Logger::class )->logInfo(
			'' !== $expired_checkout_id
				? sprintf( 'Created checkout %1$s for order #%2$s, replacing expired checkout %3$s.', $response['body']['id'], $order->get_id(), $expired_checkout_id )
				: sprintf( 'Created checkout %1$s for order #%2$s.', $response['body']['id'], $order->get_id() )
		);

		if ( '' !== $expired_checkout_id ) {
			$order->add_order_note(
				sprintf(
					// translators: 1: expired Yoco checkout ID, 2: new Yoco checkout ID.
					__( 'Yoco: Previous checkout %1$s was expired; created new checkout %2$s.', 'yoco-payment-gateway' ),
					$expired_checkout_id,
					$response['body']['id']
				)
			);
		}

		return self::create_success_redirect_response( $response['body']['redirectUrl'] );
	}

	/**
	 * Log a failed checkout create request.
	 *
	 * @param  array $response Checkout create response.
	 *
	 * @return void
	 */
	private static function logCheckoutRequestFailure( array $response ): void {
		$code             = $response['code'];
		$error_message    = isset( $response['body']['errorMessage'] ) ? $response['body']['errorMessage'] : '';
		$error_code       = isset( $response['body']['errorCode'] ) ? $response['body']['errorCode'] : '';
		$response_message = isset( $response['message'] ) ? $response['message'] : '';
		$description      = isset( $response['body']['description'] ) ? $response['body']['description'] : '';
		yoco( Logger::class )->logError(
			sprintf(
				'Failed to request checkout. code=%s message="%s" description="%s"',
				$code,
				$response_message,
				$description
			) . ( $error_message ? "\n" . 'error_message: ' . $error_message : '' ) . ( $error_code ? "\n" . 'error_code: ' . $error_code : '' )
			. ( apply_filters( 'yoco_payment_gateway_debug', false ) ? "\n" . print_r( $response['body'], true ) . "\n" . print_r( $response['args'], true ) : '' ) // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
		);
	}

	/**
	 * Decide what to do with the checkout stored on the order.
	 *
	 * @param  WC_Order $order Woo Order.
	 *
	 * @return array|null Redirect response, null when a new checkout is needed.
	 *
	 * @throws Exception When the stored checkout status cannot be read.
	 */
	private static function resolveStoredCheckout( WC_Order $order ): ?array {
		$metadata     = yoco( Metadata::class );
		$checkout_url = $metadata->getOrderCheckoutUrl( $order );

		if ( empty( $checkout_url ) ) {
			return null;
		}

		$checkout_id = $metadata->getOrderCheckoutId( $order );
		$status      = self::storedCheckoutStatus( $order );

		if ( self::REPLACE_STATUS === $status ) {
			yoco( Logger::class )->logInfo( sprintf( 'Checkout %1$s of order #%2$s is expired, creating a new checkout.', $checkout_id, $order->get_id() ) );

			return null;
		}

		yoco( Logger::class )->logInfo( sprintf( 'Checkout %1$s of order #%2$s has status "%3$s", reusing the stored checkout.', $checkout_id, $order->get_id(), $status ) );

		return self::create_success_redirect_response( $checkout_url );
	}

	/**
	 * Get the status of the checkout stored on the order.
	 *
	 * @param  WC_Order $order Woo Order.
	 *
	 * @return string
	 *
	 * @throws Exception When the status cannot be read, the stored checkout may be expired.
	 */
	private static function storedCheckoutStatus( WC_Order $order ): string {
		try {
			$response = ( new Request( $order ) )->get();
		} catch ( \Throwable $th ) {
			yoco( Logger::class )->logError( sprintf( 'Failed to request checkout status for order #%1$s. %2$s', $order->get_id(), $th->getMessage() ) );

			throw $th;
		}

		$code   = (int) $response['code'];
		$status = is_array( $response['body'] ?? null ) ? ( $response['body']['status'] ?? null ) : null;

		if ( 200 !== $code || ! is_string( $status ) || '' === $status ) {
			$body = is_array( $response['body'] ?? null ) ? $response['body'] : array();
			yoco( Logger::class )->logError(
				sprintf(
					'Checkout status request for order #%1$s returned HTTP %2$d %3$s without a status. description="%4$s"',
					$order->get_id(),
					$code,
					$response['message'] ?? '',
					self::bodyField( $body, 'description' )
				) . ( self::bodyField( $body, 'errorMessage' ) ? "\n" . 'error_message: ' . self::bodyField( $body, 'errorMessage' ) : '' ) . ( self::bodyField( $body, 'errorCode' ) ? "\n" . 'error_code: ' . self::bodyField( $body, 'errorCode' ) : '' )
				. ( apply_filters( 'yoco_payment_gateway_debug', false ) ? "\n" . print_r( $body, true ) : '' ) // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
			);

			throw new Exception( sprintf( 'Failed to request checkout status. %s', $response['message'] ?? '' ) );
		}

		return $status;
	}

	/**
	 * Read a scalar field of a Yoco API error body for the log.
	 *
	 * @param  array  $body Response body.
	 * @param  string $key Field name.
	 *
	 * @return string Empty when the field is missing or not scalar.
	 */
	private static function bodyField( array $body, string $key ): string {
		return isset( $body[ $key ] ) && is_scalar( $body[ $key ] ) ? (string) $body[ $key ] : '';
	}

	/**
	 * Return success result.
	 *
	 * @param  string $url Redirect url.
	 *
	 * @return array
	 */
	private static function create_success_redirect_response( string $url ): array {
		return array(
			'result'   => 'success',
			'redirect' => $url,
		);
	}
}
