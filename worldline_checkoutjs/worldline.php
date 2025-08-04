<?php
/*
Plugin Name: Worldline
Plugin URI: 
Description: Worldline ePayments is India's leading digital payment solutions company. Being a company with more than 45 years of global payment experience, we are present in India for over 20 years and are powering over 550,000 businesses with our tailored payment solution.
Version: 2.0
Author: Wordldline
Author URI: https://www.worldline.com
Copyright:
License:
License URI:
*/

if (!defined('ABSPATH')) exit;

include_once(dirname(__FILE__) . '/install.php');
register_activation_hook(__FILE__, 'worldline_activate');

function worldline_deactivate_self()
{
    deactivate_plugins(plugin_basename(__FILE__));
}

function worldline_missing_wc_notice()
{
    echo '<div class="notice notice-error is-dismissible"><p><strong>Worldline Plugin:</strong> WooCommerce is required for this plugin to function. <a href="https://wordpress.org/plugins/woocommerce/" target="_blank">WooCommerce</a> must be installed and activated.</p></div>';
}

add_action('plugins_loaded', 'worldline_init_plugin', 0);

function worldline_init_plugin()
{
    if (!class_exists('WC_Payment_Gateway')) {
        // WooCommerce not found
        add_action('admin_notices', 'worldline_missing_wc_notice');
        add_action('admin_init', 'worldline_deactivate_self');
        return;
    }

    // WooCommerce is active
    include_once(dirname(__FILE__) . '/includes/offline.php');
    include_once(dirname(__FILE__) . '/includes/reconcilation.php');
    require_once dirname(__FILE__) . '/includes/class-wc-worldline.php';

    add_action('admin_menu', 'Offline_menupage');
    add_action('admin_menu', 'reconcilation_menupage');

    add_filter('woocommerce_payment_gateways', function ($methods) {
        $methods[] = 'WC_worldline';
        return $methods;
    });

    add_action('rest_api_init', 'my_S2S_route');

    add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'worldline_add_settings_link');
    function worldline_add_settings_link($links)
    {
        $settings_url = admin_url('admin.php?page=wc-settings&tab=checkout&section=worldline');
        $settings_link = '<a href="' . esc_url($settings_url) . '">' . __('Settings', 'worldline') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
}

function Offline_menupage()
{
    add_menu_page('Worldline Offline verification', 'Worldline Offline verification ', 'manage_options', 'worldline-offline', 'O_call_req', 'dashicons-money-alt');
}

function reconcilation_menupage()
{
    add_menu_page('Worldline Reconcilation', 'Worldline Reconcilation ', 'manage_options', 'reconcilation', 'recon_default', 'dashicons-money-alt');
}

function my_S2S_route()
{
    register_rest_route(
        'worldline',
        '/s2sverification',
        array(
            'methods' => 'POST',
            'callback' => 'callback_S2S',
            'permission_callback' => '__return_true',
        )
    );
}

function callback_S2S()
{
    global $woocommerce;
    $wc_class = new WC_worldline();

    $response = $_POST;
    if (!$response) {
        return 'No msg parameter in params';
        exit;
    }
    if (!$response['msg']) {
        return 'Empty Response Received';
        exit;
    }
    if (is_array($response)) {
        $str = $response['msg'];
    }
    $response1 = explode('|', $str);
    $response_message = $response1[1];
    $response_message2 = $response1[2];
    $merchantTxnRefNumber = $response1[3];
    $transaction_id = $response1[5];
    $status = $response1[0]; //fetch statuscode form response
    //fetch orderid from response
    $status2 = $response1[7];
    $response_cart = explode('orderid:', $status2);
    $oid_1 = $response_cart[1];
    $oid_2 = explode('}', $oid_1);

    $order_id = $oid_2[0];
    if (!$order_id) {
        $order_id = $woocommerce->session->order_id;
    }
    $transauthorised = false;

    global $wpdb;
    $table_name = $wpdb->prefix . 'worldlinedetails';
    $query = $wpdb->query("UPDATE $table_name SET merchantid = $merchantTxnRefNumber WHERE orderid=$order_id");
    // dual verification of the hash string
    $hashstring = array_pop($response1);
    $array_without_hash = $response1;
    $string_without_hash = implode("|", $array_without_hash);
    $salt_token = $string_without_hash . '|' . $wc_class->worldline_SALT;
    $hashed_string_token = hash('sha512', $salt_token);
    $dir_path = plugin_dir_path(__FILE__);
    $directoryname = 'logs';
    $dir_name = $dir_path . 'logs/s2s/';
    if ($order_id != '') {
        $order = new WC_Order($order_id);
        $set_transaction_id = $order->set_transaction_id($transaction_id);
        if ($order->status !== 'completed') {
            if ($status == '300') {
                if ($hashstring == $hashed_string_token) {
                    $file_name = 'worldline_logs' . date("Y-m-d") . '.log';
                    if (!file_exists($file_name)) {
                        $myfile = fopen($dir_name . $file_name, "a");
                        $txt = "\r\n" . "Response_S2S:" . $str;
                        $write_file = fwrite($myfile, $txt);
                    }
                    $order->update_status('processing');
                    $return_string = $merchantTxnRefNumber . "|" . $transaction_id . "|1";
                    return $return_string;
                } else {
                    return 'Hash Validation Failed';
                }
            } else {
                $file_name = 'worldline_logs' . date("Y-m-d") . '.log';
                if (!file_exists($file_name)) {
                    $myfile = fopen($dir_name . $file_name, "a");
                    $txt = "\r\n" . "Response_S2S:" . $str;
                    $write_file = fwrite($myfile, $txt);
                }
                $order->update_status('cancelled');
                $return_string = $merchantTxnRefNumber . "|" . $transaction_id . "|0";
                return $return_string;
            }
        }
    }
}