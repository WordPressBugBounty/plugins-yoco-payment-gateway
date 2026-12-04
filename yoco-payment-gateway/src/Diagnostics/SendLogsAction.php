<?php

namespace Yoco\Diagnostics;

use Yoco\Helpers\Logger;

use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin action behind the "Send logs to Yoco support" button.
 *
 * Logs leave the site only when a shop manager asks for it. There is no public way to read them.
 */
class SendLogsAction {

	public const ACTION = 'yoco_send_logs';

	public function __construct() {
		// No `wp_ajax_nopriv_` counterpart: logged-out requests never reach this.
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Send the gateway logs to Yoco and answer with the report reference.
	 *
	 * @return void
	 */
	public function handle(): void {
		$outcome = $this->send();

		if ( 200 === $outcome['status'] ) {
			wp_send_json_success( $outcome['data'] );
		} elseif ( 403 === $outcome['status'] ) {
			wp_send_json_error( $outcome['data'], 403 );
		} else {
			// Sent without an error status: a proxy such as Cloudflare replaces the body of a 502 with its own
			// page, and the merchant would lose the guidance on what to do next.
			wp_send_json_error( $outcome['data'] );
		}
	}

	/**
	 * Check the request and send the logs.
	 *
	 * @return array{status: int, data: array} HTTP status and response data.
	 */
	private function send(): array {
		if ( ! check_ajax_referer( self::ACTION, 'nonce', false ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return array(
				'status' => 403,
				'data'   => array( 'message' => __( 'You are not allowed to send the logs. Reload the page and try again.', 'yoco-payment-gateway' ) ),
			);
		}

		try {
			$report    = yoco( Report::class )->build( yoco( LogFiles::class )->entries() );
			$report_id = yoco( Request::class )->send( $report );
		} catch ( \Throwable $th ) {
			// The cause can quote an API response, it goes to the log and not to the browser.
			yoco( Logger::class )->logError( sprintf( 'Failed to send logs to Yoco support. %s', $th->getMessage() ) );

			return array(
				'status' => 502,
				'data'   => array( 'message' => __( 'The logs could not be sent. Please try again later, or download the Yoco logs from WooCommerce > Status > Logs and attach them to your support request.', 'yoco-payment-gateway' ) ),
			);
		}

		return array(
			'status' => 200,
			'data'   => array(
				'reportId'   => $report_id,
				'entryCount' => count( $report['entries'] ),
			),
		);
	}
}
