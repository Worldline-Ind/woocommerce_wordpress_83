<?php
require_once dirname(__DIR__) . '/worldline.php';
require_once dirname(__FILE__) . '/class-wc-worldline.php';

function O_call_req()
{
    $paynimo_class = new WC_worldline();

    $merchantTxnRefNumber = '';
    $date = '';
    $merchant_code = $paynimo_class->worldline_merchant_code;
    $currency = $paynimo_class->currency_type;
    $txn_data = array(); // Store response

    if (isset($_POST['submit'])) {
        if (isset($_POST["token"])) {
            $merchantTxnRefNumber = sanitize_text_field($_POST["token"]);
        }

        if (isset($_POST["date"])) {
            $date = sanitize_text_field($_POST["date"]);
        }

        $request_array = array(
            'merchant' => array('identifier' => $merchant_code),
            'transaction' => array(
                'deviceIdentifier' => 'S',
                'currency' => $currency,
                'identifier' => $merchantTxnRefNumber,
                'dateTime' => $date,
                'requestType' => 'O',
            )
        );

        $response = wp_safe_remote_post('https://www.paynimo.com/api/paynimoV2.req', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'Accept' => 'application/json'
            ),
            'body' => json_encode($request_array),
            'timeout' => 15
        ));

        if (!is_wp_error($response)) {
            $body = wp_remote_retrieve_body($response);
            $response_array = json_decode($body);

            if (!empty($response_array->paymentMethod->paymentTransaction)) {
                $txn_data = array(
                    'status_code' => $response_array->paymentMethod->paymentTransaction->statusCode,
                    'identifier' => $response_array->paymentMethod->paymentTransaction->identifier,
                    'amount' => $response_array->paymentMethod->paymentTransaction->amount,
                    'error_message' => $response_array->paymentMethod->paymentTransaction->errorMessage,
                    'status_message' => $response_array->paymentMethod->paymentTransaction->statusMessage,
                    'date_time' => $response_array->paymentMethod->paymentTransaction->dateTime,
                    'merchant_txn_id' => isset($response_array->merchantTransactionIdentifier) ? $response_array->merchantTransactionIdentifier : '',
                );
            }
        } else {
            echo '<div class="notice notice-error"><p>' . esc_html($response->get_error_message()) . '</p></div>';
        }
    }
?>
    <!-- WordPress menu page form for Offline Verification -->
    <div class="wrap">
        <h2><b><?php _e('Offline Verification', 'worldline'); ?></b></h2>
        <form method="POST">
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="token"><?php _e('Merchant Ref No:', 'worldline'); ?></label>
                    </th>
                    <td>
                        <input type="text" name="token" id="token" class="regular-text" required />
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="date"><?php _e('Transaction Date:', 'worldline'); ?></label>
                    </th>
                    <td>
                        <input type="date" name="date" id="date" class="regular-text" required max="<?php echo date('Y-m-d'); ?>" required />
                    </td>
                </tr>
            </table>
            <?php submit_button(__('Submit', 'worldline'), 'primary', 'submit'); ?>
        </form>
    </div>


    <?php if (!empty($txn_data)) : ?>
        <style>
            .worldline-txn-table {
                width: 50%;
            }

            @media screen and (max-width: 768px) {
                .worldline-txn-table {
                    width: auto;
                }
            }
        </style>
        <!-- Offline Verification form response table -->
        <div class="wrap">
            <h3><?php _e('Transaction Details', 'worldline'); ?></h3>
            <table class="widefat fixed striped worldline-txn-table">
                <tbody>
                    <tr>
                        <th><?php _e('Status Code', 'worldline'); ?></th>
                        <td><?php echo esc_html($txn_data['status_code']); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('Merchant Transaction Ref No', 'worldline'); ?></th>
                        <td><?php echo esc_html($txn_data['merchant_txn_id']); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('TPSL Transaction ID', 'worldline'); ?></th>
                        <td><?php echo esc_html($txn_data['identifier']); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('Amount', 'worldline'); ?></th>
                        <td><?php echo esc_html($txn_data['amount']); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('Message', 'worldline'); ?></th>
                        <td><?php echo esc_html($txn_data['error_message']); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('Status Message', 'worldline'); ?></th>
                        <td><?php echo esc_html($txn_data['status_message'] ? $txn_data['status_message'] : 'Not Found'); ?></td>
                    </tr>
                    <tr>
                        <th><?php _e('Date Time', 'worldline'); ?></th>
                        <td><?php echo esc_html($txn_data['date_time']); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
<?php endif;
}