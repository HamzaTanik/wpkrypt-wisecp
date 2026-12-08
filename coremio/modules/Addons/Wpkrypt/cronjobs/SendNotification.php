<?php

declare(strict_types=1);

namespace WISECP\Modules\Addons\Wpkrypt;

use Api;
use CronJobQueue;
use Modules;
use Throwable;
use WISECP\CronJobs\CronJobHandler;
use WISECP\Modules\Addons\Wpkrypt;

require_once dirname(__DIR__).'/MessageTransport.php';

final class SendNotification implements CronJobHandler
{
    public const TYPE = 'wpkrypt.notification.execute';

    public const MAX_ATTEMPTS = 1;

    private const GROUPS = [
        'invoice_created' => 'invoices',
        'invoice_paid' => 'invoices',
        'ticket_opened' => 'tickets',
        'ticket_replied' => 'tickets',
        'service_created' => 'services',
        'service_suspended' => 'services',
        'service_unsuspended' => 'services',
        'service_terminated' => 'services',
    ];

    public static function enqueue(string $event, int $owner, int $reference, ?string $occurrence = ''): void
    {
        if ($owner < 1 || $reference < 1) {
            return;
        }

        try {
            if (! self::enabled($event)) {
                return;
            }

            $key = hash('sha256', implode(':', [self::TYPE, $event, $owner, $reference, $occurrence ?? bin2hex(random_bytes(16))]));
            CronJobQueue::dispatch(self::TYPE, [
                'event' => $event,
                'owner' => $owner,
                'reference' => $reference,
                'created_at' => time(),
            ], ['idempotency_key' => $key, 'title' => 'wpkrypt']);
        } catch (Throwable) {
            error_log('wpkrypt: WISECP notification enqueue failed.');
        }
    }

    private static function enabled(string $event): bool
    {
        $config = Modules::Config('Addons', 'Wpkrypt') ?: [];
        $group = self::GROUPS[$event] ?? null;

        return $group !== null && ($config['status'] ?? false) && (int) ($config['settings'][$group] ?? 0) === 1;
    }

    public function handle(array $payload, array $job): bool|array
    {
        try {
            return $this->deliver($payload);
        } catch (Throwable) {
            // WISECP stores worker errors. Keep remote responses and customer data out of them.
            return self::result('delivery_error');
        }
    }

    private function deliver(array $payload): array
    {
        $event = (string) ($payload['event'] ?? '');
        if (! self::enabled($event) || time() - (int) ($payload['created_at'] ?? 0) >= 86400) {
            return ['success' => true, 'status' => 'cancelled', 'result' => ['reason' => 'disabled-or-expired']];
        }

        $module = Modules::getInstance('Addons', 'Wpkrypt');
        $connection = $module instanceof Wpkrypt ? $module->connection() : null;
        if ($connection === null) {
            return self::result('not_configured');
        }

        $response = Api::Clients()->GetClient(['id' => (int) $payload['owner']]);
        $client = $response['data'] ?? [];
        $digits = preg_replace('/\D/', '', (string) ($client['phone'] ?? ''));
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (! preg_match('/^[1-9][0-9]{7,14}$/D', $digits)
            || (strlen($digits) === 10 && str_starts_with($digits, '5') && ! str_starts_with(trim((string) $client['phone']), '+'))) {
            return self::result('missing_international_phone');
        }

        $locale = strtolower((string) ($client['language'] ?? ''));
        $lang = in_array($locale, ['tr', 'tr-tr', 'turkish'], true) ? 'tr' : 'en';
        $translations = require dirname(__DIR__)."/lang/{$lang}.php";
        $text = str_replace('{reference}', (string) (int) $payload['reference'], $translations['message'][$event]);
        $result = MessageTransport::send($connection, '+'.$digits, $text);

        return ['success' => isset($result['message_id']), 'result' => $result];
    }

    private static function result(string $reason): array
    {
        return ['success' => false, 'result' => ['reason' => $reason]];
    }
}
