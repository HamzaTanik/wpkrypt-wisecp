<?php

declare(strict_types=1);

namespace Wpkrypt\Integration;

require_once __DIR__.'/ApiClient.php';

final class OtpChallenge
{
    private const SESSION = 'wpkrypt_registration_otp';

    public static function phone(mixed $value, string $country = ''): string
    {
        if (! is_string($value)) {
            return '';
        }
        $number = preg_replace('/[\s().-]+/', '', $value);
        if (str_starts_with($number, '00')) {
            $number = '+'.substr($number, 2);
        } elseif (preg_match('/^\+?([1-9][0-9]{0,2})\|([0-9]+)$/D', $number, $parts)) {
            $number = '+'.$parts[1].$parts[2];
        } elseif ($country === 'TR' && preg_match('/^0?(5[0-9]{9})$/D', $number, $parts)) {
            $number = '+90'.$parts[1];
        } elseif (preg_match('/^[1-9][0-9]{10,14}$/D', $number)) {
            $number = '+'.$number;
        }

        return preg_match('/^\+[1-9][0-9]{7,14}$/D', $number) ? $number : '';
    }

    public static function verified(string $phone, string $secret): bool
    {
        $record = $_SESSION[self::SESSION]['record'] ?? [];

        return $phone !== '' && $secret !== '' && ($record['verified'] ?? false)
            && ($record['expires'] ?? 0) > time()
            && hash_equals($record['phone'], hash_hmac('sha256', $phone, $secret));
    }

    public static function consume(): void
    {
        unset($_SESSION[self::SESSION]['record']);
    }

    public static function render(array $settings, array $lang, string $secret, string $key, string $device, string $locale, bool $bridge = false): string
    {
        if ($secret === '' || $key === '' || session_status() !== PHP_SESSION_ACTIVE) {
            return '<p>'.self::escape($lang['otp_unavailable']).'</p>';
        }
        $_SESSION[self::SESSION]['csrf'] ??= bin2hex(random_bytes(32));
        $token = $_SESSION[self::SESSION]['csrf'];
        $notice = '';
        $phone = self::phone($_POST['wpkrypt_phone'] ?? null);
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['wpkrypt_action'])) {
            $provided = $_POST['wpkrypt_token'] ?? '';
            if (! is_string($provided) || ! hash_equals($token, $provided) || $phone === '') {
                $notice = $lang['otp_invalid'];
            } else {
                $notice = self::process($phone, $settings, $lang, $secret, $key, $device, $locale);
            }
        }

        $wait = max(0, (int) ($_SESSION[self::SESSION]['retry_at'] ?? 0) - time());
        $e = self::escape(...);
        $resend = $e($lang['otp_resend']);
        $waiting = $wait > 0 ? $e(sprintf($lang['otp_wait'], $wait)) : '';
        $disabled = $wait > 0 ? ' disabled' : '';
        $seconds = $e($lang['otp_wait']);
        $length = self::integer($settings['otp_length'] ?? null, 4, 10, 6);
        $html = '<section id="wpkrypt-otp"><h2>'.$e($lang['otp_title']).'</h2><p>'.$e($lang['otp_help']).'</p><p id="wpkrypt-otp-status" role="status">'.$e($notice).'</p>'
            .'<form method="post" autocomplete="off"><input type="hidden" name="wpkrypt_token" value="'.$e($token).'">'
            .'<label>'.$e($lang['otp_phone']).' <input type="tel" name="wpkrypt_phone" maxlength="25" value="'.$e($phone).'" required></label> '
            .'<label>'.$e($lang['otp_code']).' <input name="wpkrypt_code" inputmode="numeric" autocomplete="one-time-code" maxlength="'.$length.'"></label> '
            .'<button name="wpkrypt_action" value="verify">'.$e($lang['otp_verify']).'</button> '
            .'<button id="wpkrypt-otp-resend" name="wpkrypt_action" value="send" data-seconds="'.$wait.'" data-message="'.$seconds.'"'.$disabled.'>'.$resend.'</button>'
            .'<p id="wpkrypt-otp-wait" role="status">'.$waiting.'</p></form></section>';
        if ($bridge && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            return $html;
        }
        $html .= <<<'JS'
<script>
function wpkryptOtpCountdown() {
    const button = document.getElementById('wpkrypt-otp-resend');
    const status = document.getElementById('wpkrypt-otp-wait');
    if (!button || !Number(button.dataset.seconds)) return;
    const deadline = Date.now() + Number(button.dataset.seconds) * 1000;
    const timer = setInterval(() => {
        const seconds = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        status.textContent = seconds ? button.dataset.message.replace('%d', seconds) : '';
        if (!seconds || !button.isConnected) {
            button.disabled = false;
            clearInterval(timer);
        }
    }, 250);
}
wpkryptOtpCountdown();
</script>
JS;
        if ($bridge) {
            $error = json_encode($lang['otp_unavailable'], JSON_HEX_TAG | JSON_THROW_ON_ERROR);
            $html .= '<script>const wpkryptOtpError = '.$error.';</script>'.<<<'JS'
<script>
document.addEventListener('submit', async event => {
    if (!event.target.matches('#wpkrypt-otp form')) return;
    event.preventDefault();
    const data = new FormData(event.target, event.submitter);
    data.set('operation', 'use_addon_method');
    data.set('method', 'registration-otp');
    const buttons = [...event.target.querySelectorAll('button:not(:disabled)')];
    buttons.forEach(button => button.disabled = true);
    try {
        const response = await fetch(location.href, {
            method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'}, body: data
        });
        const payload = await response.json();
        if (!response.ok || payload.status !== 'successful' || typeof payload.data?.html !== 'string') throw new Error();
        document.getElementById('wpkrypt-otp').outerHTML = payload.data.html;
        wpkryptOtpCountdown();
    } catch {
        document.getElementById('wpkrypt-otp-status').textContent = wpkryptOtpError;
    } finally {
        buttons.forEach(button => button.disabled = false);
    }
});
</script>
JS;
        }

        return $html;
    }

    private static function process(string $phone, array $settings, array $lang, string $secret, string $key, string $device, string $locale): string
    {
        $now = time();
        $phoneHash = hash_hmac('sha256', $phone, $secret);
        if ($_POST['wpkrypt_action'] === 'verify') {
            $record = &$_SESSION[self::SESSION]['record'];
            if (! is_array($record) || $record['expires'] <= $now || ! hash_equals($record['phone'], $phoneHash)) {
                return $lang['otp_expired'];
            }
            if ($record['verified']) {
                return $lang['otp_verified'];
            }
            $code = $_POST['wpkrypt_code'] ?? null;
            if (! is_string($code) || ! preg_match('/^[0-9]{4,10}$/D', $code)
                || ! hash_equals($record['hash'], self::codeHash($code, $record['nonce'], $secret))) {
                if (++$record['attempts'] >= 5) {
                    self::consume();

                    return $lang['otp_expired'];
                }

                return $lang['otp_invalid'];
            }
            $record['verified'] = true;
            unset($record['hash'], $record['nonce']);

            return $lang['otp_verified'];
        }
        if ($_POST['wpkrypt_action'] !== 'send') {
            return $lang['otp_invalid'];
        }

        $wait = (int) ($_SESSION[self::SESSION]['retry_at'] ?? 0) - $now;
        if ($wait > 0) {
            return sprintf($lang['otp_wait'], $wait);
        }

        $length = self::integer($settings['otp_length'] ?? null, 4, 10, 6);
        $expires = self::integer($settings['otp_expiry'] ?? null, 60, 900, 300);
        $code = '';
        for ($digit = 0; $digit < $length; $digit++) {
            $code .= (string) random_int(0, 9);
        }
        $payload = ['to' => $phone, 'code' => $code, 'expires_in' => $expires, 'locale' => $locale];
        $brand = trim((string) ($settings['otp_brand'] ?? ''));
        if ($brand !== '') {
            $payload['brand'] = mb_substr($brand, 0, 30);
        }
        if ($device !== '') {
            $payload['device_id'] = $device;
        }
        self::consume();
        $nonce = bin2hex(random_bytes(16));
        $_SESSION[self::SESSION]['retry_at'] = $now + 60;
        try {
            $response = ApiClient::otp($key, $payload);
        } catch (\Throwable) {
            return $lang['otp_unavailable'];
        }
        if ($response['status'] === 429) {
            $wait = max(60, $response['retry_after']);
            $_SESSION[self::SESSION]['retry_at'] = time() + $wait;

            return sprintf($lang['otp_wait'], $wait);
        }
        if ($response['status'] !== 202 && $response['status'] !== 0) {
            $message = match ($response['status']) {
                402 => 'otp_credits',
                422 => 'otp_invalid',
                default => 'otp_unavailable',
            };

            return $lang[$message];
        }
        // A timeout can hide a successful delivery. The challenge still accepts that code.
        $_SESSION[self::SESSION]['record'] = [
            'phone' => $phoneHash, 'hash' => self::codeHash($code, $nonce, $secret), 'nonce' => $nonce,
            'expires' => $now + $expires, 'attempts' => 0, 'verified' => false,
        ];

        return $lang[$response['status'] === 202 ? 'otp_sent' : 'otp_uncertain'];
    }

    private static function codeHash(string $code, string $nonce, string $secret): string
    {
        return hash_hmac('sha256', $nonce.':'.$code, $secret);
    }

    private static function integer(mixed $value, int $min, int $max, int $default): int
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]) ?: $default;
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
