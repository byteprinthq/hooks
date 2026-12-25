<?php

// verify.php: sends to the four running examples of docs/verify. Started by verify.sh.
declare(strict_types=1);

require __DIR__.'/web.php';

use Hooks\Sender;
use Illuminate\Support\Facades\DB;

sweep();
$settings = DB::table('extension_settings')->where('extension', 'hooks')->get();
register_shutdown_function(static function () use ($settings): void {
    sweep();
    DB::table('extension_settings')->where('extension', 'hooks')->delete();
    DB::table('extension_settings')->insert($settings->map(fn (object $row): array => (array) $row)->all());
});
$web = new Web(person('admin', true));
const V = '/api/admin/extensions/hooks';
$all = ['php', 'node', 'python', 'go'];
$web->must('PATCH', V.'/settings', ['settings' => ['inside' => array_map(fn (string $one): string => "verify-$one:8080", $all)]]);
$key = (string) getenv('VERIFY_KEY');
$http = new GuzzleHttp\Client(['http_errors' => false, 'timeout' => 10]);
foreach ($all as $one) {
    $id = $web->must('POST', V.'/senders', ['form' => 'json', 'name' => TEST." $one", 'url' => "http://verify-$one:8080/hooks", 'kinds' => ['server:hookxtest.verify']])['sender']['id'];
    $secret = static function (array $change) use ($id): void {
        $sender = Sender::query()->findOrFail($id);
        $sender->forceFill(['secret' => $change + array_diff_key($sender->secret, ['old' => 1]), 'old_until' => isset($change['old']) ? now()->addDay() : null])->save();
    };
    $trial = static function () use ($web, $id): mixed {
        $post = $web->must('POST', V."/senders/$id/test")['id'];
        until(fn (): bool => in_array(DB::table('hookx_posts')->where('id', $post)->value('state'), ['sent', 'failed'], true), 25);

        return DB::table('hookx_posts')->where('id', $post)->value('code');
    };
    $secret(['key' => $key]);
    is("$one takes a message of ours", 204, $trial());
    $secret(['key' => 'a-new-one-the-receiver-does-not-know', 'old' => $key]);
    is("$one takes it with two keys, of which it knows the old one", 204, $trial());
    $secret(['key' => 'somebody-else']);
    is("$one refuses another key", 401, $trial());

    // By hand: what somebody would send who caught a message
    $say = static function (string $body, int $time, string $signed) use ($http, $one, $key): int {
        return $http->post("http://verify-$one:8080/hooks", ['body' => $body, 'headers' => ['Content-Type' => 'application/json', 'X-Hooks-Time' => (string) $time, 'X-Hooks-Signature' => 'sha256='.hash_hmac('sha256', "$time.$signed", $key)]])->getStatusCode();
    };
    $body = '{"id":"a","kind":"server:x","about":{"name":"زرزور 你好"}}';
    is("$one takes other scripts", 204, $say($body, time(), $body));
    is("$one refuses a changed body", 401, $say(str_replace('server:x', 'server:y', $body), time(), $body));
    is("$one refuses an old one", 401, $say($body, time() - 900, $body));
    is("$one refuses one from the future", 401, $say($body, time() + 900, $body));
    // Somebody who hangs up in the middle does not end the program
    $line = fsockopen("verify-$one", 8080);
    fwrite($line, "POST /hooks HTTP/1.1\r\nHost: verify-$one\r\nContent-Length: 100\r\n\r\nabc");
    usleep(200_000);
    fclose($line);
    usleep(300_000);
    is("$one is still there after a broken request", 204, rescue(fn () => $say($body, time(), $body), 'gone', false));
    is("$one refuses one without a signature", 401, $http->post("http://verify-$one:8080/hooks", ['body' => $body])->getStatusCode());
}
done();
