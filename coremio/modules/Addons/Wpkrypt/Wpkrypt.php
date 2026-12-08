<?php

declare(strict_types=1);

namespace WISECP\Modules\Addons;

use AddonModule;
use InvalidArgumentException;
use Wpkrypt\Integration\OtpChallenge;

require_once __DIR__.'/Shared.php';

class Wpkrypt extends AddonModule
{
    private const KEY_MASK = '********';

    public function fields(): array
    {
        $settings = $this->config['settings'] ?? [];
        $fields = [
            'api_key' => ['name' => $this->lang['api_key'], 'type' => 'password',
                'value' => empty($settings['api_key']) ? '' : self::KEY_MASK],
            'device_id' => ['name' => $this->lang['device_id'], 'type' => 'text', 'value' => $settings['device_id'] ?? ''],
        ];

        $fields['otp_enabled'] = ['name' => $this->lang['otp_enabled'], 'type' => 'switch', 'checked' => (int) ($settings['otp_enabled'] ?? 0) === 1];
        foreach (['otp_length' => '6', 'otp_expiry' => '300', 'otp_brand' => ''] as $name => $default) {
            $fields[$name] = ['name' => $this->lang[$name], 'type' => 'text', 'value' => $settings[$name] ?? $default];
        }

        foreach (['invoices', 'tickets', 'services'] as $group) {
            $fields[$group] = ['name' => $this->lang[$group], 'type' => 'switch', 'checked' => (int) ($settings[$group] ?? 0) === 1];
        }

        return $fields;
    }

    public function save_fields($fields = []): array|bool
    {
        $key = trim((string) ($fields['api_key'] ?? ''));
        $device = strtoupper(trim((string) ($fields['device_id'] ?? '')));
        if (preg_match('/[\x00-\x20\x7F]/', $key)
            || ($device !== '' && ! preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $device))) {
            throw new InvalidArgumentException($this->lang['invalid_settings']);
        }

        $encrypted = match ($key) {
            self::KEY_MASK => $this->config['settings']['api_key'] ?? '',
            '' => '',
            default => $this->encode_str($key),
        };

        return [
            'api_key' => $encrypted,
            'device_id' => $device,
            'otp_enabled' => (int) (($fields['otp_enabled'] ?? 0) == 1),
            'otp_length' => (string) ($fields['otp_length'] ?? '6'),
            'otp_expiry' => (string) ($fields['otp_expiry'] ?? '300'),
            'otp_brand' => mb_substr(trim((string) ($fields['otp_brand'] ?? '')), 0, 30),
            'invoices' => (int) (($fields['invoices'] ?? 0) == 1),
            'tickets' => (int) (($fields['tickets'] ?? 0) == 1),
            'services' => (int) (($fields['services'] ?? 0) == 1),
        ];
    }

    public function connection(): ?array
    {
        $settings = $this->config['settings'] ?? [];
        $key = $this->decode_str($settings['api_key'] ?? '');
        if ($key === '' || preg_match('/[\x00-\x20\x7F]/', $key)) {
            return null;
        }

        return ['key' => $key, 'device_id' => $settings['device_id'] ?? ''];
    }

    public function main(): string
    {
        return $this->registrationOtp();
    }

    public function use_registration_otp(): array
    {
        return ['status' => 'successful', 'data' => ['html' => $this->registrationOtp()]];
    }

    private function registrationOtp(): string
    {
        $settings = $this->config['settings'] ?? [];
        $connection = $this->connection();
        if ((int) ($settings['otp_enabled'] ?? 0) !== 1 || $connection === null || ! empty($this->user)) {
            return '<p>'.OtpChallenge::escape($this->lang['otp_unavailable']).'</p>';
        }

        $turkish = require __DIR__.'/lang/tr.php';
        $locale = $this->lang['otp_title'] === $turkish['otp_title'] ? 'tr' : 'en';

        return OtpChallenge::render($settings, $this->lang, self::otpSecret(), $connection['key'], $connection['device_id'], $locale, true);
    }

    public static function otpSecret(): string
    {
        return (string) \Config::get('crypt/user');
    }
}
