<?php

declare(strict_types=1);

namespace Wpkrypt\Integration;

final class ApiClient
{
    private const ORIGIN = 'https://api.wpkrypt.com.tr';

    public static function message(string $key, array $payload): array
    {
        return self::post('/api/v1/messages', $key, $payload);
    }

    public static function otp(string $key, array $payload): array
    {
        $idempotencyKey = bin2hex(random_bytes(24));
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $result = self::post('/api/v1/otp', $key, $payload, $idempotencyKey);
            if ($result['status'] !== 0) {
                return $result;
            }
        }

        return $result;
    }

    private static function post(string $path, string $key, array $payload, ?string $idempotencyKey = null): array
    {
        if ($key === '' || preg_match('/[\x00-\x20\x7F]/', $key)) {
            return ['status' => 401, 'data' => [], 'retry_after' => 0];
        }
        $headers = ['Authorization: Bearer '.$key, 'Accept: application/json', 'Content-Type: application/json'];
        if ($idempotencyKey !== null) {
            $headers[] = 'Idempotency-Key: '.$idempotencyKey;
        }
        $retryAfter = 0;
        $request = curl_init(self::ORIGIN.$path);
        curl_setopt_array($request, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => static function ($request, string $line) use (&$retryAfter): int {
                if (preg_match('/^Retry-After:\s*([0-9]+)\s*$/iD', $line, $match)) {
                    $retryAfter = (int) $match[1];
                }

                return strlen($line);
            },
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($request);
        $status = $body === false ? 0 : (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        $data = $body === false ? null : json_decode($body, true);

        return ['status' => $status, 'data' => is_array($data) ? $data : [], 'retry_after' => $retryAfter];
    }
}
