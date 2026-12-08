<?php

declare(strict_types=1);

namespace WISECP\Modules\Addons\Wpkrypt;

use Wpkrypt\Integration\ApiClient;

require_once __DIR__.'/Shared.php';

final class MessageTransport
{
    public static function send(array $connection, string $to, string $text): array
    {
        $data = ['to' => $to, 'text' => $text];
        if ($connection['device_id'] !== '') {
            $data['device_id'] = $connection['device_id'];
        }

        $response = ApiClient::message($connection['key'], $data);
        $status = $response['status'];
        if ($status >= 500 || $status === 0) {
            return ['reason' => 'outcome_unknown'];
        }

        if ($status === 202) {
            $id = $response['data']['data']['id'] ?? null;
            return is_string($id) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $id)
                ? ['message_id' => $id]
                : ['reason' => 'outcome_unknown'];
        }

        return ['reason' => 'http_'.$status];
    }
}
