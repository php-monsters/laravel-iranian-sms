<?php

require __DIR__ . '/../vendor/autoload.php';

$GLOBALS['__iranian_sms_config'] = [
    'default'  => 'log',
    'farazsms' => [
        'gateway'       => 'https://api.iranpayamak.com',
        'api_key'       => 'test',
        'sender'        => 'test',
        'number_format' => 'english',
    ],
];

if (!function_exists('config')) {
    function config($key = null, $default = null)
    {
        if (is_null($key)) {
            return $GLOBALS['__iranian_sms_config'];
        }

        $segments = explode('.', $key);
        if (array_shift($segments) !== 'iranian_sms') {
            return $default;
        }

        $value = $GLOBALS['__iranian_sms_config'];
        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }

        return $value;
    }
}
