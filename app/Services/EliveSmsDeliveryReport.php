<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

final class EliveSmsDeliveryReport
{
    public function fetch(string $reference): array
    {
        $base = rtrim((string) config('services.elive_sms.base_url'), '/');
        $path = config('services.elive_sms.delivery_report_path');
        $key = config('services.elive_sms.api_key');
        $secret = config('services.elive_sms.api_secret');
        if ($base !== 'https://message.elive.co.tz/api/v1/vendor/message'
            || $path !== '/deliver/{shootId}' || blank($key) || blank($secret)
            || ! preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $reference)) {
            throw new RuntimeException('Invalid SMS delivery report configuration or reference.');
        }
        $response = Http::acceptJson()->withHeaders(['api_key' => $key, 'api_secret' => $secret])
            ->withoutRedirecting()->connectTimeout(5)->timeout(10)
            ->get($base.'/deliver/'.rawurlencode($reference));
        $body = $response->json();
        if (! $response->successful() || ($body['code'] ?? null) !== 200
            || ($body['success'] ?? null) !== true || ! is_array($body['data'] ?? null)) {
            throw new RuntimeException('SMS delivery report unavailable.');
        }

        return $this->parse($body['data']);
    }

    public function parse(array $rows): array
    {
        if (! array_is_list($rows) || count($rows) > 1000) {
            throw new RuntimeException('Invalid delivery report rows.');
        }
        $result = [];
        foreach ($rows as $row) {
            $mobile = $row['mobile'] ?? null;
            $status = $row['status'] ?? null;
            $code = $row['statusCode'] ?? null;
            if (! is_array($row) || ! is_string($mobile) || ! preg_match('/^\+?255[67]\d{8}$/D', $mobile)
                || ! is_string($status) || trim($status) === '' || strlen($status) > 100
                || ($code !== null && (! is_string($code) || strlen($code) > 40))) {
                throw new RuntimeException('Invalid delivery report row.');
            }
            $phone = '+'.ltrim($mobile, '+');
            if (isset($result[$phone])) {
                throw new RuntimeException('Duplicate delivery report recipient.');
            }
            $status = str_replace([' ', '-'], '_', strtolower(trim($status)));
            $code = strtolower(trim($code ?? ''));
            $normalized = match ($status) {
                'delivered', 'delivery_success', 'delivrd' => 'delivered',
                'failed', 'failure', 'undelivered', 'undeliv', 'not_delivered', 'rejected', 'rejectd', 'expired', 'expd', 'nack' => 'undelivered',
                default => 'submitted',
            };
            // Contradictory acceptance/failure codes are not reliable terminal evidence.
            if (($normalized === 'delivered' && in_array($code, ['ack', 'nack', 'failed'], true))
                || ($normalized === 'undelivered' && in_array($code, ['ack', 'delivrd', 'delivered'], true))) {
                $normalized = 'submitted';
            }
            $result[$phone] = $normalized;
        }

        return $result;
    }
}
