<?php

namespace Tartan\IranianSms\Adapter;

use Tartan\IranianSms\Exception;

class FarazSms extends AdapterAbstract implements AdapterInterface
{
    private $credential = [
        'gateway'       => '',
        'api_key'       => '',
        'sender'        => '',
        'number_format' => 'english',
    ];

    public function __construct($account = null)
    {
        if (is_null($account)) {
            $this->credential['gateway']       = config('iranian_sms.farazsms.gateway');
            $this->credential['api_key']       = config('iranian_sms.farazsms.api_key');
            $this->credential['sender']        = config('iranian_sms.farazsms.sender');
            $this->credential['number_format'] = config('iranian_sms.farazsms.number_format');
        } else {
            $this->credential['gateway']       = config("iranian_sms.farazsms.{$account}.gateway");
            $this->credential['api_key']       = config("iranian_sms.farazsms.{$account}.api_key");
            $this->credential['sender']        = config("iranian_sms.farazsms.{$account}.sender");
            $this->credential['number_format'] = config("iranian_sms.farazsms.{$account}.number_format");
        }

        if (empty($this->credential['gateway'])) {
            $this->credential['gateway'] = 'https://api.iranpayamak.com';
        }

        if (empty($this->credential['number_format'])) {
            $this->credential['number_format'] = 'english';
        }
    }

    public function send(string $number, string $message)
    {
        $number = $this->normalizeNumber($number);

        $result = $this->request('POST', '/ws/v1/sms/simple', [
            'text'          => $message,
            'recipients'    => [$number],
            'line_number'   => $this->credential['sender'],
            'number_format' => $this->credential['number_format'],
        ]);

        return $this->extractSendResult($result);
    }

    public function Verify(string $number, int $type, string $template, ...$args)
    {
        $number     = $this->normalizeNumber($number);
        $attributes = $this->normalizeAttributes($args);

        $result = $this->request('POST', '/ws/v1/sms/pattern', [
            'code'          => $template,
            'recipient'     => $number,
            'attributes'    => $attributes,
            'line_number'   => $this->credential['sender'],
            'number_format' => $this->credential['number_format'],
        ]);

        return $this->extractSendResult($result);
    }

    public function credit()
    {
        $result = $this->request('GET', '/ws/v1/account/balance');

        if (isset($result['data']['balanceAmount'])) {
            return $result['data']['balanceAmount'];
        }

        return isset($result['data']) ? $result['data'] : $result;
    }

    protected function request($method, $path, $data = null)
    {
        $url = rtrim($this->credential['gateway'], '/') . $path;

        $headers = [
            'Api-Key: ' . $this->credential['api_key'],
            'Content-Type: application/json',
            'Accept: application/json',
        ];

        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($curl, CURLOPT_TIMEOUT, 15);

        if (!is_null($data)) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $errno    = curl_errno($curl);
        $error    = curl_error($curl);
        curl_close($curl);

        if ($errno) {
            throw new Exception($error, $errno);
        }

        $decoded = json_decode($response, true);

        if ($httpCode < 200 || $httpCode >= 300 || !is_array($decoded) || (isset($decoded['status']) && $decoded['status'] !== 'success')) {
            $message = (is_array($decoded) && !empty($decoded['message'])) ? $decoded['message'] : 'SMS cannot be send!';
            throw new Exception($message, (int) $httpCode);
        }

        return $decoded;
    }

    private function normalizeNumber($number)
    {
        $number = $this->filterNumber($number);

        return '0' . substr($number, -10);
    }

    private function normalizeAttributes(array $args)
    {
        if (count($args) === 1 && is_array($args[0])) {
            return $args[0];
        }

        if (count($args) === 1) {
            return ['code' => $args[0]];
        }

        $attributes = [];
        foreach ($args as $index => $value) {
            if (is_array($value)) {
                $attributes = array_merge($attributes, $value);
            } else {
                $attributes['var' . ($index + 1)] = $value;
            }
        }

        return $attributes;
    }

    private function extractSendResult(array $result)
    {
        if (isset($result['data']['id'])) {
            return $result['data']['id'];
        }

        if (isset($result['data'])) {
            return $result['data'];
        }

        return $result;
    }
}
