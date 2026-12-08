<?php

declare(strict_types=1);

$wpkryptShared = is_file(__DIR__.'/shared/OtpChallenge.php') ? __DIR__.'/shared' : dirname(__DIR__, 5).'/shared';
require_once $wpkryptShared.'/OtpChallenge.php';
unset($wpkryptShared);
