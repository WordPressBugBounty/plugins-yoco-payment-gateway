<?php

namespace Yoco\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings row with the "Send logs to Yoco support" button.
 */
class SendLogsField {

	public const TYPE = 'yoco_send_logs';

	/**
	 * Render the settings table row.
	 *
	 * @param  array $field Field definition from the gateway form fields.
	 *
	 * @return string
	 */
	public function render( array $field ): string {
		ob_start();
		?>
		<tr>
			<th scope="row" class="titledesc">
				<label for="yoco-send-logs"><?php echo esc_html( $field['title'] ?? '' ); ?></label>
			</th>
			<td class="forminp">
				<button type="button" class="button button-secondary" id="yoco-send-logs" data-nonce="<?php echo esc_attr( wp_create_nonce( SendLogsAction::ACTION ) ); ?>" data-action="<?php echo esc_attr( SendLogsAction::ACTION ); ?>">
					<?php esc_html_e( 'Send logs to Yoco support', 'yoco-payment-gateway' ); ?>
				</button>
				<p class="description"><?php echo esc_html( $field['description'] ?? '' ); ?></p>
				<output id="yoco-send-logs-result" class="yoco-send-logs-result" for="yoco-send-logs"></output>
			</td>
		</tr>
		<?php

		return (string) ob_get_clean();
	}
}
