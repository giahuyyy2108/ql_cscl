<?php

declare(strict_types=1);

namespace App\SSO;

use Jasny\SSO\Broker\Curl;
use Jasny\SSO\Broker\RequestException;

final class StreamCurl extends Curl
{
    public function __construct()
    {
        // The parent constructor requires ext-curl; this transport uses streams.
    }

    public function request(string $method, string $url, array $headers, $data = '')
    {
        $body = ($data === [] || $data === '') ? '' : (is_string($data) ? $data : http_build_query($data));
        if ($body !== '' && !$this->hasHeader($headers, 'Content-Type')) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        $context = stream_context_create([
            'http' => [
                'method' => strtoupper($method),
                'header' => implode("\r\n", $headers),
                'content' => $body,
                'ignore_errors' => true,
                'timeout' => 10,
                'follow_location' => 0,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $responseBody = @file_get_contents($url, false, $context);
        $responseHeaders = $http_response_header ?? [];
        if ($responseBody === false && $responseHeaders === []) {
            throw new RequestException('SSO stream transport failed');
        }
        $status = 0;
        $contentType = 'text/html';
        foreach ($responseHeaders as $header) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~i', $header, $matches)) {
                $status = (int)$matches[1];
            } elseif (stripos($header, 'Content-Type:') === 0) {
                $contentType = trim(substr($header, strlen('Content-Type:')));
            }
        }
        if ($status === 0) {
            throw new RequestException('SSO server returned an invalid HTTP response');
        }
        return ['httpCode' => $status, 'contentType' => $contentType, 'body' => (string)$responseBody];
    }

    private function hasHeader(array $headers, string $name): bool
    {
        foreach ($headers as $header) {
            if (stripos($header, $name . ':') === 0) {
                return true;
            }
        }
        return false;
    }
}
