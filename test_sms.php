<?php
// Selcom SMS Gateway Configuration
define('SMS_GATEWAY_USERNAME', 'zssf');
define('SMS_GATEWAY_PASSWORD', '9LxWuiWNuc');
define('SMS_GATEWAY_BASE_URL', 'https://gw.selcommobile.com:8443/bin/send.json');

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $username = SMS_GATEWAY_USERNAME;
    $password = SMS_GATEWAY_PASSWORD;
    $mobile = '255777454000';
    $message = 'SMS testing from members.zssf.or.tz';

    // Gateway URL
    $baseUrl = SMS_GATEWAY_BASE_URL;

    // Build URL with encoded parameters
    $url = $baseUrl . "?" . http_build_query([
        "USERNAME" => $username,
        "PASSWORD" => $password,
        "DESTADDR" => $mobile,
        "MESSAGE"  => $message
    ]);

    // Initialize cURL
    $ch = curl_init();

    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ]);

    // Execute request
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);

    curl_close($ch);

    // Display results

    if ($response === false) {
        echo "cURL Error: " . $error;
    } else {
        echo "Gateway Response:\n";
        echo "OKAY";
    }
}
