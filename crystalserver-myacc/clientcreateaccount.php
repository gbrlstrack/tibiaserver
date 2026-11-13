<?php
/** JSON account-creation service used by compatible clients. */
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/config.php';
require_once SYSTEM . 'functions.php';
require_once SYSTEM . 'init.php';
require_once LIBS . 'ClientAccountCreation.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
try {
    $response = clientAccountCreationResponse(json_decode(file_get_contents('php://input')));
} catch (Throwable $error) {
    // Never log request/response bodies: they can contain passwords.
    error_log('Client account creation failed: ' . get_class($error));
    $response = ['errorCode' => 101, 'errorMessage' => 'Account creation failed. Please try again later.', 'Success' => false];
}
echo json_encode($response);
