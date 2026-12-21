<?php

declare(strict_types=1);

namespace App\SSO;

use Jasny\SSO\Broker\Curl;
use Jasny\SSO\Broker\RequestException;

final class BoundedCurl extends Curl
{
    public function request(string $method, string $url, array $headers, $data = '')
    {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new RequestException('SSO transport initialization failed');
        }
        try {
            curl_setopt_array($handle, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_FOLLOWLOCATION => false,
            ]);
            if ($data !== [] && $data !== '') {
                curl_setopt($handle, CURLOPT_POSTFIELDS, is_string($data) ? $data : http_build_query($data));
            }
            $body = curl_exec($handle);
            if ($body === false) {
                throw new RequestException('SSO transport failed (cURL ' . curl_errno($handle) . ')');
            }
            return [
                'httpCode' => (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
                'contentType' => curl_getinfo($handle, CURLINFO_CONTENT_TYPE) ?: 'text/html',
                'body' => $body,
            ];
        } finally {
            curl_close($handle);
        }
    }
}
