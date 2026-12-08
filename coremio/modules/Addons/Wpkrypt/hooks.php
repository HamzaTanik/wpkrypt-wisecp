<?php

use WISECP\Modules\Addons\Wpkrypt\SendNotification;
use WISECP\Modules\Addons\Wpkrypt;
use Wpkrypt\Integration\OtpChallenge;

require_once __DIR__.'/cronjobs/SendNotification.php';

Modules::Load('Addons', 'Wpkrypt', true);
Hook::add('register:cronjobs', 1, static function (): void {
    CronJobQueue::register(SendNotification::TYPE, SendNotification::class);
});

if (! (Modules::Config('Addons', 'Wpkrypt')['status'] ?? false)) {
    return;
}

Hook::add('action:invoice.created.any', 10, static function ($invoiceId, $data): void {
    SendNotification::enqueue('invoice_created', (int) ($data['user_id'] ?? 0), (int) $invoiceId);
});

Hook::add('action:invoice.status_changed', 10, static function ($invoice, $status, $oldStatus): void {
    if ($status === 'paid' && $oldStatus !== 'paid') {
        SendNotification::enqueue('invoice_paid', (int) ($invoice['user_id'] ?? 0), (int) ($invoice['id'] ?? 0));
    }
});

Hook::add('action:ticket.created', 10, static function ($ticket): void {
    SendNotification::enqueue('ticket_opened', (int) ($ticket['user_id'] ?? 0), (int) ($ticket['id'] ?? 0));
});

Hook::add('action:ticket.opened_by_client', 10, static function ($ticket, $message, $ownerId): void {
    SendNotification::enqueue('ticket_opened', (int) $ownerId, (int) ($ticket['id'] ?? 0));
});

Hook::add('action:ticket.reply_added', 10, static function ($ticket, $replyId): void {
    if ((int) $replyId > 0) {
        SendNotification::enqueue('ticket_replied', (int) ($ticket['user_id'] ?? 0), (int) ($ticket['id'] ?? 0), (string) $replyId);
    }
});

Hook::add('action:service.created', 10, static function ($id, $service): void {
    if (($service['status'] ?? '') === 'active') {
        SendNotification::enqueue('service_created', (int) ($service['user_id'] ?? 0), (int) $id, '');
    }
});

Hook::add('action:service.status_changed', 10, static function ($id, $status, $oldStatus, $service): void {
    if ($status === $oldStatus) {
        return;
    }
    $event = match ($status) {
        'active' => in_array($oldStatus, ['suspended', 'cancelled'], true) ? 'service_unsuspended' : 'service_created',
        'suspended' => 'service_suspended',
        default => null,
    };
    if ($event !== null) {
        SendNotification::enqueue($event, (int) ($service['user_id'] ?? $service['owner_id'] ?? 0), (int) $id, $event === 'service_created' ? '' : null);
    }
});

Hook::add('action:service.terminated', 10, static function ($id, $type, $module, $serverId, $queueId): void {
    try {
        $service = Services::get((int) $id);
        SendNotification::enqueue('service_terminated', (int) ($service['user_id'] ?? $service['owner_id'] ?? 0), (int) $id, (string) $queueId);
    } catch (Throwable) {
        error_log('wpkrypt: WISECP service lookup failed.');
    }
});


if ((int) (Modules::Config('Addons', 'Wpkrypt')['settings']['otp_enabled'] ?? 0) !== 1) {
    return;
}

Hook::add('ui:client.register.form.bottom', 10, static function (): string {
    $lang = Modules::Lang('Addons', 'Wpkrypt');
    return '<p><a href="/addon/Wpkrypt" target="_blank" rel="noopener">'.OtpChallenge::escape($lang['otp_title']).'</a></p>';
});

Hook::add('gate:user.create', 10, static function (array $data): ?string {
    if (UserManager::LoginData('admin')) {
        return null;
    }
    $phone = OtpChallenge::phone($data['phone'] ?? $data['gsm'] ?? null, strtoupper((string) ($data['country'] ?? '')));
    if (OtpChallenge::verified($phone, Wpkrypt::otpSecret())) {
        return null;
    }

    return Modules::Lang('Addons', 'Wpkrypt')['otp_required'];
});

Hook::add('action:user.created', 10, static function (): void {
    OtpChallenge::consume();
});
