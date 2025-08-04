<?php
require_once dirname(__DIR__) . '/worldline.php';

function recon_default()
{
    global $wpdb;

    $successFullOrdersIds = array();
    $message = '';

    if (isset($_POST['submit']) && isset($_POST['from_date']) && isset($_POST['to_date'])) {

        $from_date = sanitize_text_field($_POST['from_date']);
        $to_date = sanitize_text_field($_POST['to_date']);

        $args = array(
            'status'         => 'wc-pending',
            'date_created'   => $from_date . '...' . $to_date,
            'order'          => 'DESC',
            'payment_method' => 'worldline'
        );

        $orders = wc_get_orders($args);

        if (!class_exists('WC_worldline')) {
            return;
        }

        $worldline = new WC_worldline();
        $merchant_code = $worldline->worldline_merchant_code;

        foreach ($orders as $order) {
            $order_id = $order->get_id();
            $currency = $order->get_currency();
            $date_input = $order->get_date_created()->format('d-m-Y');

            $table_name = $wpdb->prefix . 'worldlinedetails';
            $result = $wpdb->get_row($wpdb->prepare("SELECT merchantid FROM $table_name WHERE orderid = %d", $order_id));

            $merchantTxnRefNumber = $result->merchantid;

            $request_array = array(
                'merchant' => array('identifier' => $merchant_code),
                'transaction' => array(
                    'deviceIdentifier' => 'S',
                    'currency' => $currency,
                    'identifier' => $merchantTxnRefNumber,
                    'dateTime' => $date_input,
                    'requestType' => 'O'
                )
            );

            $url = 'https://www.paynimo.com/api/paynimoV2.req';
            $options = array(
                'http' => array(
                    'method'  => 'POST',
                    'content' => json_encode($request_array),
                    'header'  => "Content-Type: application/json\r\n" .
                        "Accept: application/json\r\n"
                )
            );
            $context = stream_context_create($options);
            $response = file_get_contents($url, false, $context);

            $response_array = json_decode($response);

            if (isset($response_array->paymentMethod->paymentTransaction->statusCode)) {
                $status_code = $response_array->paymentMethod->paymentTransaction->statusCode;
                $txn_id = $response_array->paymentMethod->paymentTransaction->identifier;

                $order->set_transaction_id($txn_id);


                if ($status_code === '0300') {
                    $order->update_status('processing');
                    $successFullOrdersIds[] = $order_id;
                } elseif (in_array($status_code, array('0392', '0396', '0397', '0399'))) {
                    $order->update_status('cancelled');
                    $successFullOrdersIds[] = $order_id;
                }

                // $successFullOrdersIds[] = $order_id;
            }
        }

        if (!empty($successFullOrdersIds)) {
            $message = "Updated Order Status for Order ID: " . implode(", ", $successFullOrdersIds);
        } else {
            $message = "Updated Order Status for Order ID: None";
        }
    }
?>
    <!-- WordPress menu page form for Reconciliation -->
    <div class="wrap">
        <h2><b><?php esc_html_e('Reconciliation', 'worldline'); ?></b></h2>
        <form method="POST">
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="from_date">From Date</label></th>
                    <td><input type="date" id="from_date" name="from_date" required max="<?php echo date('Y-m-d'); ?>" required /></td>
                </tr>
                <tr>
                    <th scope="row"><label for="to_date">To Date</label></th>
                    <td><input type="date" id="to_date" name="to_date" required max="<?php echo date('Y-m-d'); ?>" required /></td>
                </tr>
            </table>
            <p class="submit">
                <input type="submit" class="button-primary" name="submit" value="<?php esc_attr_e('Submit', 'worldline'); ?>" />
            </p>
        </form>

        <?php if (!empty($message)) : ?>
            <div id="message" class="updated notice is-dismissible">
                <p><strong><?php echo esc_html($message); ?></strong></p>
            </div>
        <?php endif; ?>
    </div>
<?php
}