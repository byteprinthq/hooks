<?php

// A receiver for Hooks. HOOKS_KEY is the key you saw once when you added the address.
$key = getenv('HOOKS_KEY');
$body = file_get_contents('php://input');
$time = $_SERVER['HTTP_X_HOOKS_TIME'] ?? '';

$ours = 'sha256='.hash_hmac('sha256', "$time.$body", $key);
$fits = false;
foreach (explode(',', $_SERVER['HTTP_X_HOOKS_SIGNATURE'] ?? '') as $theirs) {
    $fits = hash_equals($ours, trim($theirs)) || $fits;
}
if (! $key || ! $fits || ! ctype_digit($time) || abs(time() - (int) $time) > 300) {
    http_response_code(401);
    exit;
}

$message = json_decode($body, true);
// Remember $message['id'] for a day and stop here when you know it already: a message can come twice.
error_log("{$message['id']} {$message['kind']}");
http_response_code(204);
