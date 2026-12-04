<?php

namespace Yoco\Diagnostics;

use Yoco\Core\Constants;
use Yoco\Helpers\Http\Client;
use Yoco\Installation\Installation;

use function Yoco\yoco;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends a diagnostics report to Yoco for the gateway's installation.
 */
class Request {

	/**
	 * Send the report.
	 *
	 * @param  array $report Report built by Report::build().
	 *
	 * @return string Reference of the report, to quote to Yoco support.
	 *
	 * @throws RequestException When the gateway has no installation or Yoco does not accept the report.
	 */
	public function send( array $report ): string {
		$installation    = yoco( Installation::class );
		$installation_id = (string) $installation->getId();
		$url             = (string) yoco( Constants::class )->getDiagnosticsApiUrl();

		if ( '' === $installation_id || '' === $url ) {
			throw new RequestException( 'The gateway has no installation to send diagnostics for.' );
		}

		$response = ( new Client() )->post(
			sprintf( $url, rawurlencode( $installation_id ) ),
			array(
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => $installation->getApiBearer(),
				),
				'body'    => Report::encode( $report ),
				'timeout' => 15,
			)
		);

		$report_id = $response['body']['reportId'] ?? '';

		if ( 201 !== (int) $response['code'] || ! is_string( $report_id ) || '' === $report_id ) {
			throw new RequestException( sprintf( 'Diagnostics report was not accepted. code=%s', (int) $response['code'] ) );
		}

		return $report_id;
	}
}
