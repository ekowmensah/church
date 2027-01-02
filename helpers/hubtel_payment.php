<?php
require_once __DIR__.'/environment.php';
require_once __DIR__.'/sensitive_data.php';

foreach (['HUBTEL_API_KEY', 'HUBTEL_API_SECRET', 'HUBTEL_MERCHANT_ACCOUNT'] as $environmentName) {
    if (!defined($environmentName) && getenv($environmentName)!==false && getenv($environmentName)!=='') define($environmentName,getenv($environmentName));
}

// helpers/hubtel_payment.php
// Hubtel payment integration utility
// Usage: include this file and call create_hubtel_checkout($params)

function create_hubtel_checkout($params) {
    // Required params: amount, description, callbackUrl, returnUrl, customerName, customerPhone, clientReference
    $readEnv = function ($key, $constFallback = null) {
        $val = getenv($key);
        if ($val === false || $val === null || $val === '') {
            if (isset($_ENV[$key]) && $_ENV[$key] !== '') $val = $_ENV[$key];
            elseif (isset($_SERVER[$key]) && $_SERVER[$key] !== '') $val = $_SERVER[$key];
            elseif ($constFallback && defined($constFallback)) $val = constant($constFallback);
        }
        return ($val === false || $val === '') ? null : $val;
    };

    $api_key = $readEnv('HUBTEL_API_KEY', 'HUBTEL_API_KEY');
    $api_secret = $readEnv('HUBTEL_API_SECRET', 'HUBTEL_API_SECRET');
    $merchant_account = $readEnv('HUBTEL_MERCHANT_ACCOUNT', 'HUBTEL_MERCHANT_ACCOUNT');
    if (!$api_key || !$api_secret || !$merchant_account) {
        $debug = [
            'api_key_configured' => !empty($api_key),
            'api_secret_configured' => !empty($api_secret),
            'merchant_account_configured' => !empty($merchant_account)
        ];
        return ['success' => false, 'error' => 'Hubtel API credentials not set', 'debug' => $debug];
    }

    $url = 'https://payproxyapi.hubtel.com/items/initiate';
    $data = [
        'totalAmount' => $params['amount'],
        'description' => $params['description'],
        'callbackUrl' => $params['callbackUrl'],
        'returnUrl' => $params['returnUrl'],
        'merchantAccountNumber' => $merchant_account,
        'clientReference' => $params['clientReference'],
        'cancellationUrl' => $params['returnUrl'], // Use returnUrl for cancellation for now
    ];
    // Optionally add customer info to description
    if (!empty($params['customerName'])) {
        $data['description'] .= ' - ' . $params['customerName'];
    }
    if (!empty($params['customerPhone'])) {
        $data['description'] .= ' (' . $params['customerPhone'] . ')';
    }
    $ch = curl_init($url);
    $request_body = json_encode($data);
    $headers = [
        'Content-Type: application/json',
        'Authorization: Basic ' . base64_encode($api_key . ':' . $api_secret)
    ];
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $request_body);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_errno($ch) ? curl_error($ch) : null;
    curl_close($ch);
    if ($curl_error) {
        return ['success' => false, 'error' => $curl_error, 'debug' => [
            'request_body' => $request_body,
            'headers' => sensitive_data_redact($headers),
            'http_code' => $http_code,
            'curl_error' => $curl_error,
            'response' => sensitive_data_redact($response)
        ]];
    }
    $json = $response ? json_decode($response, true) : null;
    if ($http_code === 200 && $json && isset($json['data']['checkoutUrl'])) {
        // Use checkoutId as transaction ID since Hubtel doesn't provide transactionId at checkout creation
        $transaction_id = $json['data']['checkoutId'] 
            ?? $json['data']['transactionId'] 
            ?? $json['data']['TransactionId'] 
            ?? $json['data']['invoiceToken'] 
            ?? $json['data']['InvoiceToken']
            ?? null;
            
        return [
            'success' => true, 
            'checkoutUrl' => $json['data']['checkoutUrl'],
            'transaction_id' => $transaction_id,
            'invoice_token' => $json['data']['invoiceToken'] ?? $json['data']['InvoiceToken'] ?? null,
            'data' => $json['data']
        ];
    } else {
        return ['success' => false, 'error' => $json['message'] ?? 'Unknown error', 'debug' => [
            'request_body' => $request_body,
            'headers' => sensitive_data_redact($headers),
            'http_code' => $http_code,
            'response' => sensitive_data_redact($response)
        ]];
    }
}
