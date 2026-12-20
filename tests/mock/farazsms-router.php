<?php

$logFile = sys_get_temp_dir() . '/farazsms-mock-request.json';
$headers = function_exists('getallheaders') ? getallheaders() : [];
$body    = file_get_contents('php://input');

file_put_contents($logFile, json_encode([
    'method'  => $_SERVER['REQUEST_METHOD'],
    'uri'     => $_SERVER['REQUEST_URI'],
    'headers' => $headers,
    'body'    => $body,
]));

$path     = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$modeFile = sys_get_temp_dir() . '/farazsms-mock-mode.txt';
$mode     = file_exists($modeFile) ? trim(file_get_contents($modeFile)) : 'success';

header('Content-Type: application/json');

if ($mode === 'unauthorized') {
    http_response_code(401);
    echo json_encode([
        'status'  => 'error',
        'data'    => null,
        'message' => 'Unauthorized',
    ]);
    return;
}

if ($mode === 'error') {
    http_response_code(422);
    echo json_encode([
        'status'  => 'error',
        'data'    => null,
        'message' => 'Invalid request',
    ]);
    return;
}

if ($path === '/ws/v1/account/balance') {
    echo json_encode([
        'status'  => 'success',
        'message' => null,
        'data'    => [
            'balanceAmount' => 5000,
            'balanceCount'  => 25,
            'details'       => [],
        ],
    ]);
    return;
}

echo json_encode([
    'status'  => 'success',
    'message' => '',
    'data'    => [
        'id'     => 12345,
        'type'   => 'simple',
        'status' => 'in-queue',
    ],
]);
