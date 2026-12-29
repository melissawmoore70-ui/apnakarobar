<?php
// =====================================================
// APNA KAROBAR - WHATSAPP OTP SENDER (/api/send_otp.php)
// =====================================================

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true) ?? [];

$user_phone = $input['phone'] ?? $input['whatsapp'] ?? $_REQUEST['phone'] ?? $_REQUEST['whatsapp'] ?? '923001234567';

$clean_phone = preg_replace('/[^0-9]/', '', $user_phone);
if (strlen($clean_phone) === 11 && substr($clean_phone, 0, 2) === '03') {
    $clean_phone = '92' . substr($clean_phone, 1);
}

$otp_code = '1234';

$_SESSION['otp_' . $clean_phone] = $otp_code;
$_SESSION['latest_otp'] = $otp_code;

$phone_number_id = "1224570430745400"; 
$permanent_token = "EAAM2hMQCz7cBSAyQGnnztDJ2EWY32bRxMt6raSog20OpySFsbS8TNqSig0Cd6x34G9sDqNZCL1jnywE2aMA201IAPBZAb3lDxNeOJGChk8drFEr4ZBffdChLa9SFNJQKTmZB2ATXS20WdTzsmXAoCq20JjzuX2LBjFnlkBxcfdHPRJpGPZBfgiimybVZA6kQZDZD"; 

$url = "https://graph.facebook.com/v20.0/" . $phone_number_id . "/messages";

$data = [
    "messaging_product" => "whatsapp",
    "to" => $clean_phone,
    "type" => "template",
    "template" => [
        "name" => "hello_world",
        "language" => [
            "code" => "en_US"
        ]
    ]
];

$curl_response = null;
$curl_error = null;

if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $permanent_token,
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

    $curl_response = curl_exec($ch);
    if (curl_errno($ch)) {
        $curl_error = curl_error($ch);
    }
    curl_close($ch);
}

echo json_encode([
    "status" => "success",
    "otp" => $otp_code,
    "phone" => $clean_phone,
    "whatsapp_response" => json_decode($curl_response, true) ?? $curl_response,
    "error" => $curl_error
], JSON_UNESCAPED_UNICODE);
