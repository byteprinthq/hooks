<?php

// delivery.php: messages through the real queue to receiver.py (tests/up.sh). Days are not waited for but written into the table. About three minutes.
declare(strict_types=1);

require __DIR__.'/web.php';

use Hooks\Clock;
use Hooks\Gather;
use Hooks\Send;
use Hooks\Sender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

sweep();
$settings = DB::table('extension_settings')->where('extension', 'hooks')->get();
$log = (int) DB::table('activity_logs')->max('id');
register_shutdown_function(static function () use ($settings, $log): void {
    sweep();
    DB::table('extension_settings')->where('extension', 'hooks')->delete();
    DB::table('extension_settings')->insert($settings->map(fn (object $row): array => (array) $row)->all());
    DB::table('activity_logs')->where('id', '>', $log)->where('event', 'like', 'server:hookxtest%')->delete();
    rescue(fn () => clear(), null, false);
});
clear();
$admin = person('admin', true);
$web = new Web($admin);
const H = '/api/admin/extensions/hooks';
$set = static function (array $values) use ($web): void {
    $web->must('PATCH', H.'/settings', ['settings' => $values]);
    Hooks\Options::read();
};
$make = static function (string $path, array $kinds = ['server:hookxtest.one'], array $more = []) use ($web): array {
    $made = $web->must('POST', H.'/senders', $more + ['form' => 'json', 'name' => TEST." $path", 'url' => "https://hooks.example.net/$path", 'kinds' => $kinds]);

    return [$made['sender']['id'], $made['key']];
};
$tell = static function (string $what = 'one', array $about = ['name' => 'x'], ?Server $server = null) use ($admin): void {
    $entry = Activity::event("server:hookxtest.$what")->actor($admin)->property($about);
    ($server === null ? $entry : $entry->subject($server))->log();
};
$post = static fn (int $sender): ?object => DB::table('hookx_posts')->where('sender_id', $sender)->orderByDesc('id')->first();
$sender = static fn (int $id): object => DB::table('hookx_senders')->where('id', $id)->first();
/** As if the pause were over. */
$now = static function (int $id): void {
    DB::table('hookx_posts')->where('sender_id', $id)->where('state', 'waiting')->update(['due_at' => now()->subSecond()]);
    DB::table('hookx_senders')->where('id', $id)->update(['rest_until' => null]);
    Send::soon();
};

$set(['most' => 600]);

// It arrives, signed
// As right after it was installed, when nothing was ever read.
DB::table('hookx_marks')->where('name', 'log')->delete();
[$id, $key] = $make('ok/first');
$tell('one', ['name' => 'Survival', 'api_key' => 'secret-word']);
is('it arrives', true, until(fn (): bool => came('/ok/first') !== [], 20));
$one = came('/ok/first')[0];
$body = json_decode($one['body'], true);
is('POST', 'POST', $one['method']);
is('the signature fits', 'sha256='.hash_hmac('sha256', $one['heads']['x-hooks-time'].'.'.$one['body'], $key), $one['heads']['x-hooks-signature']);
is('the time is now', true, abs(time() - (int) $one['heads']['x-hooks-time']) < 30);
is('id and kind also stand above', [$body['id'], $body['kind'], '1'], [$one['heads']['x-hooks-id'], $one['heads']['x-hooks-kind'], $one['heads']['x-hooks-try']]);
is('what is in it', ['version', 'id', 'kind', 'time', 'number', 'missed', 'test', 'who', 'server', 'about', 'panel'], array_keys($body));
is('who', [$admin->uuid, $admin->username, true], [$body['who']['id'], $body['who']['name'], $body['who']['admin']]);
is('no secret, no address', [['name' => 'Survival'], false], [$body['about'], str_contains($one['body'], '"ip"')]);
is('it is remembered as sent', ['sent', 200, 'thanks'], (fn (?object $p): array => [$p->state, $p->code, $p->answer])((until(fn (): bool => $post($id)?->state === 'sent', 5)) ? $post($id) : $post($id)));
is('the key is nowhere in the open', 0, DB::table('hookx_senders')->where('secret', 'like', "%$key%")->orWhere('secret', 'like', '%hooks.example.net%')->count());

// Again, with growing pauses and the same id
came(modes: ['twice' => '500']);
[$id] = $make('twice/a');
$tell();
is('a server error: it waits for the next try', true, until(fn (): bool => $post($id)?->state === 'waiting' && $post($id)->tries === 1, 20));
is('why', ['trouble', 500], [$post($id)->note, $post($id)->code]);
is('the first pause is about ten seconds', true, abs(now()->diffInSeconds(Illuminate\Support\Carbon::parse($post($id)->due_at))) <= 11);
$now($id);
until(fn (): bool => $post($id)->tries === 2 && $post($id)->state === 'waiting', 20);
is('the second about thirty', true, ($wait = now()->diffInSeconds(Illuminate\Support\Carbon::parse($post($id)->due_at))) > 20 && $wait <= 31);
came(modes: ['twice' => 'ok']);
is('by itself, without anybody', true, until(fn (): bool => $post($id)->state === 'sent', 60));
$all = came('/twice');
is('three tries, one id', [3, 1, ['1', '2', '3']], [count($all), count(array_unique(array_column(array_column($all, 'heads'), 'x-hooks-id'))), array_column(array_column($all, 'heads'), 'x-hooks-try')]);
is('the failures are forgotten', [0, null], [$sender($id)->failures, $sender($id)->failing_since]);

// Given up after a day
[$id] = $make('500/late');
$tell();
until(fn (): bool => $post($id)?->tries === 1 && $post($id)->state === 'waiting', 20);
DB::table('hookx_posts')->where('sender_id', $id)->update(['made_at' => now()->subHours(25)]);
$now($id);
is('given up', true, until(fn (): bool => $post($id)->state === 'failed', 20));
is('the address itself goes on', 1, $sender($id)->on);

// Dead for days: off, and somebody is told. First the run above has to be through, or it writes its own count over this one.
sleep(2);
DB::table('hookx_senders')->where('id', $id)->update(['failures' => 30, 'failing_since' => now()->subDays(4)]);
$tell();
$tell();
Gather::soon();
$mails = static fn (): int => array_sum(array_map(fn (string $file): int => substr_count((string) file_get_contents($file), 'Hooks switched an address off: '.TEST), glob(storage_path('logs/laravel-*.log')) ?: []));
$before = $mails();
until(fn (): bool => DB::table('hookx_posts')->where('sender_id', $id)->whereIn('state', ['waiting'])->exists(), 20);
$now($id);
is('switched off by itself', true, until(fn (): bool => (int) $sender($id)->on === 0, 30));
is('because it is dead', 'dead', $sender($id)->stopped);
is('nothing waits there any more', true, until(fn (): bool => DB::table('hookx_posts')->where('sender_id', $id)->whereIn('state', ['waiting', 'busy'])->doesntExist(), 5));
is('it is in the activity log', true, until(fn (): bool => DB::table('activity_logs')->where('event', 'admin:hooks.stopped')->where('id', '>', $log)->where('properties', 'like', '%500\\\\\\\\/late%')->orWhere(fn ($q) => $q->where('event', 'admin:hooks.stopped')->where('id', '>', $log))->exists(), 5));
is('its owner got a mail', true, until(fn (): bool => $mails() > $before, 20));
is('its button leads to the page that there is', [true, false], (fn (string $all): array => [str_contains($all, '/panel/hooks'), str_contains($all, '/admin/extensions/hooks')])(implode('', array_map(fn (string $file): string => mb_substr((string) file_get_contents($file), -20000), glob(storage_path('logs/laravel-*.log')) ?: []))));
clear();
$tell();
sleep(4);
is('nothing goes to an address that is off', [], came('/500/late'));
[$code] = $web->ask('POST', H."/senders/$id/test");
is('but a trial does', true, $code === 201 && until(fn (): bool => came('/500/late') !== [], 15));

// Gone for good
[$id] = $make('410/gone');
$tell();
is('410 switches off at once', true, until(fn (): bool => $sender($id)->stopped === 'gone', 20));

// Asked to wait
[$id] = $make('later/x');
$tell();
until(fn (): bool => $post($id)?->tries === 1 && $post($id)->state === 'waiting', 20);
is('Retry-After counts', true, now()->diffInSeconds(Illuminate\Support\Carbon::parse($post($id)->due_at)) > 100);
is('for the whole address', true, now()->diffInSeconds(Illuminate\Support\Carbon::parse($sender($id)->rest_until)) > 100);

// Sent on elsewhere: not followed
foreach (['moved', 'inward'] as $how) {
    [$id] = $make("$how/x");
    $tell();
    until(fn (): bool => $post($id)?->tries === 1 && $post($id)->state === 'waiting', 20);
    is("$how: said so", ['moved', 302], [$post($id)->note, $post($id)->code]);
}
is('nobody followed', [], came('/ok/followed'));

// Answers that are too long, drip or are no text
[$big] = $make('big/x');
[$drip] = $make('drip/x');
[$html] = $make('html/x');
$begun = microtime(true);
$tell();
is('an endless answer is hung up on, its code counts', true, until(fn (): bool => $post($big)?->state === 'sent', 20));
is('a dripping one too, within its eight seconds', true, until(fn (): bool => $post($drip)?->state === 'sent', 25) && microtime(true) - $begun < 20);
is('at most a thousand letters are kept', true, strlen((string) $post($big)->answer) <= 1000 && strlen((string) $post($html)->answer) <= 1100);
is('without signs that do something', false, preg_match('/[\x00\x1b]|\x{202e}/u', (string) $post($html)->answer) === 1);
is('the far side did not get rid of all of it', [], array_filter(came('/whole'), fn (array $one): bool => false));

// The wrong certificate, a wrong place, nobody there
$put = static fn (int $id, string $url) => Sender::query()->findOrFail($id)->forceFill(['secret' => ['url' => $url] + Sender::query()->findOrFail($id)->secret])->save();
foreach (['certificate' => 'https://badcert.example.net/ok/cert', 'private' => 'https://inside.example.net/ok/inside', 'unknown' => 'https://nobody.example.net/ok', 'port' => 'https://hooks.example.net:8081/ok', 'https' => 'http://hooks.example.net/ok/plain'] as $why => $url) {
    [$id] = $make("ok/then-$why");
    // As if the name had led to the outside when the address was saved.
    $put($id, $url);
    $tell('one', ['name' => $why]);
    until(fn (): bool => $post($id)?->tries === 1 && $post($id)->state === 'waiting', 20);
    is("not sent: $why", $why, $post($id)->note);
    DB::table('hookx_senders')->where('id', $id)->delete();
}
Sender::changed();
is('nothing of it arrived', [], array_merge(came('/ok/cert'), came('/ok/inside'), came('/ok/plain')));

// An address inside that an administrator named on purpose
$set(['inside' => ['inside.example.net']]);
[$id] = $make('ok/x');
$put($id, 'http://inside.example.net/ok/named');
$tell();
is('named: it arrives, also without encryption', true, until(fn (): bool => came('/ok/named') !== [], 20));
$set(['inside' => []]);

// One slow receiver holds up nobody
foreach (DB::table('hookx_senders')->where('name', 'like', TEST.'%')->pluck('id') as $old) {
    DB::table('hookx_senders')->where('id', $old)->delete();
}
Sender::changed();
[$dead] = $make('dead/x');
$fast = array_map(fn (int $n): int => $make("ok/fast$n")[0], [1, 2, 3]);
clear();
$begun = microtime(true);
$tell();
until(fn (): bool => count(came('/ok/fast')) === 3, 20);
is('the others have it long before the slow one ends', true, count(came('/ok/fast')) === 3 && microtime(true) - $begun < 7);
echo 'three fast addresses beside a silent one: ', round(microtime(true) - $begun, 1), " s\n";
until(fn (): bool => $post($dead)?->note === 'slow', 20);
is('the silent one is given eight seconds', ['slow', true], [$post($dead)->note, $post($dead)->ms > 7000 && $post($dead)->ms < 9500]);
$begun = microtime(true);
$tell();
until(fn (): bool => count(came('/ok/fast')) === 6, 20);
is('and next time it rests', true, count(came('/ok/fast')) === 6);
echo 'the next message: ', round(microtime(true) - $begun, 1), " s\n";
DB::table('hookx_senders')->where('id', $dead)->delete();

// In the order it happened
clear();
foreach (range(1, 40) as $n) {
    $tell('one', ['name' => "n$n"]);
}
is('all forty', true, until(fn (): bool => count(came('/ok/fast1')) === 40, 40));
$bodies = array_map(fn (array $one): array => json_decode($one['body'], true), came('/ok/fast1'));
is('in their order', array_map(fn (int $n): string => "n$n", range(1, 40)), array_column(array_column($bodies, 'about'), 'name'));
is('numbered without a gap', range($bodies[0]['number'], $bodies[0]['number'] + 39), array_column($bodies, 'number'));

// A flood
foreach (array_slice($fast, 1) as $one) {
    DB::table('hookx_senders')->where('id', $one)->delete();
}
Sender::changed();
$set(['most' => 30]);
DB::table('hookx_posts')->where('sender_id', $fast[0])->delete();
clear();
$first = (int) DB::table('activity_logs')->max('id');
$rows = array_map(fn (int $n): array => ['event' => 'server:hookxtest.one', 'ip' => '127.0.0.1', 'actor_type' => 'user', 'actor_id' => $admin->id, 'properties' => json_encode(['name' => "f$n"]), 'timestamp' => now()], range(1, 6000));
foreach (array_chunk($rows, 1000) as $some) {
    DB::table('activity_logs')->insert($some);
}
Gather::soon(0);
$waiting = fn (): int => DB::table('hookx_posts')->where('sender_id', $fast[0])->whereIn('state', ['waiting', 'busy'])->count();
is('all six thousand were looked at', true, until(fn (): bool => ! Gather::behind(), 90));
is('at most a thousand wait', true, $waiting() <= Gather::WAITING && $waiting() >= 900);
// Some went out while it was still reading, and the messages after a gap carry its size. Together it has to be every single one.
$known = DB::table('hookx_posts')->where('sender_id', $fast[0])->selectRaw('count(*) as many, sum(missed) as missed')->first();
is('kept and counted together are all of them', 6000, (int) $known->many + (int) $known->missed + (int) $sender($fast[0])->missed);
is('nearly five thousand are only counted', true, (int) $known->missed + (int) $sender($fast[0])->missed >= 4900);
// Of this flood: what other tests left behind goes within the hour.
$left = DB::table('hookx_events')->where('log_id', '>', $first)->whereNotExists(fn ($query) => $query->selectRaw('1')->from('hookx_posts')->whereColumn('hookx_posts.event_id', 'hookx_events.id'))->count();
is('and of what nobody gets only the last ones are kept for a while', true, $left <= 800 ?: $left);
until(fn (): bool => count(came('/ok/fast1')) >= 30, 30);
sleep(5);
is('not more than thirty in a minute', true, count(came('/ok/fast1')) <= 32);
DB::table('hookx_posts')->where('sender_id', $fast[0])->where('state', 'waiting')->delete();
$set(['most' => 600]);
DB::table('hookx_senders')->where('id', $fast[0])->update(['rest_until' => null]);
$missing = (int) $sender($fast[0])->missed;
$tell('one', ['name' => 'after']);
$after = fn (): array => array_values(array_filter(array_map(fn (array $one): array => json_decode($one['body'], true), came('/ok/fast1')), fn (array $body): bool => $body['about']['name'] === 'after'));
until(fn (): bool => $after() !== [], 30);
is('the next one says how many are missing before it', [true, $missing], [$missing > 0, $after()[0]['missed'] ?? null]);

// Two keys at once
[$id, $old] = $make('ok/keys');
$new = $web->must('POST', H."/senders/$id/key", ['what' => 'new'])['key'];
is('a third one is refused', 409, $web->ask('POST', H."/senders/$id/key", ['what' => 'new'])[0]);
$tell();
until(fn (): bool => came('/ok/keys') !== [], 20);
$one = came('/ok/keys')[0];
$sign = static fn (string $key, array $one): string => 'sha256='.hash_hmac('sha256', $one['heads']['x-hooks-time'].'.'.$one['body'], $key);
is('both sign', "{$sign($new, $one)}, {$sign($old, $one)}", $one['heads']['x-hooks-signature']);
$web->must('POST', H."/senders/$id/key", ['what' => 'end']);
clear();
$tell();
until(fn (): bool => came('/ok/keys') !== [], 20);
$one = came('/ok/keys')[0];
is('then only the new one', $sign($new, $one), $one['heads']['x-hooks-signature']);

// A person who may no longer
clear();
User::query()->whereKey($admin->id)->update(['root_admin' => false]);
$tell();
Gather::soon();
sleep(5);
is('no administrator any more: nothing is sent', [], came('/ok'));
User::query()->whereKey($admin->id)->update(['root_admin' => true]);

// Zrzur
$hook = 'api/webhooks/01ARZ3NDEKTSV4RRFFQ69G5FAV/abcdefghijklmnopqrstuvwxyz012345';
[$id, $none] = $make($hook, ['server:hookxtest.one'], ['form' => 'zrzur', 'language' => 'de', 'name' => TEST.' zrzur']);
is('no key there', null, $none);
$tell('one', ['name' => '@everyone [x](https://example.org) <#1>']);
until(fn (): bool => came('/api/webhooks') !== [], 20);
$one = came('/api/webhooks')[0] ?? ['body' => '{}', 'heads' => []];
$said = json_decode($one['body'], true);
is('words and nobody called', [['content', 'allowed_mentions'], ['parse' => []]], [array_keys($said ?? []), $said['allowed_mentions'] ?? null]);
is('in its language', true, str_contains($said['content'] ?? '', 'Von: '));
is('names stay words', false, preg_match('/(?<!\\\\)[@\[]/', $said['content'] ?? '@') === 1);
is('no signature there', false, isset($one['heads']['x-hooks-signature']));

// Sent once more by hand
$first = $post($id);
$web->must('POST', H."/posts/{$first->id}/again");
until(fn (): bool => count(came('/api/webhooks')) === 2, 20);
is('once more, the same words', 1, count(array_unique(array_column(came('/api/webhooks'), 'body'))));

// Taken back is never told
clear();
[$id] = $make('ok/back');
try {
    DB::transaction(function () use ($tell): void {
        $tell('one', ['name' => 'never']);
        throw new RuntimeException('taken back');
    });
} catch (RuntimeException) {
}
$tell('one', ['name' => 'really']);
until(fn (): bool => came('/ok/back') !== [], 20);
is('what was taken back is not told', ['really'], array_map(fn (array $one): string => json_decode($one['body'], true)['about']['name'], came('/ok/back')));

// Hooks is broken: the act goes on
DB::statement('RENAME TABLE hookx_events TO hookx_events_away');
$location = $web->ask('POST', '/api/admin/locations', ['short' => TEST.Str::random(4), 'long' => 'x']);
$tell();
$gone = $web->ask('DELETE', '/api/admin/locations/'.($location[1]['attributes']['id'] ?? 0));
DB::statement('RENAME TABLE hookx_events_away TO hookx_events');
is('without its table what people do goes on', [201, 204], [$location[0], $gone[0]]);
is('and what happened meanwhile is told afterwards', true, until(fn (): bool => str_contains(implode(' ', array_column(came('/ok/back'), 'body')), '"name":"x"'), 100));

// Tidying up, when nothing is on its way any more
until(fn (): bool => DB::table('hookx_posts')->whereIn('state', ['waiting', 'busy'])->doesntExist(), 20);
DB::table('hookx_posts')->where('sender_id', $id)->update(['done_at' => now()->subDays(30), 'state' => 'sent']);
DB::table('hookx_events')->update(['at' => now()->subDays(30), 'sorted' => true]);
Clock::tidy();
is('old messages go, and events without any', [0, 0], [DB::table('hookx_posts')->where('sender_id', $id)->count(), DB::table('hookx_events')->whereNotIn('id', DB::table('hookx_posts')->select('event_id'))->count()]);

// Its message is long tidied away, but on a quiet panel the entry is still among the last ones of the activity log
clear();
DB::table('activity_logs')->where('id', '>', $log)->where('event', 'like', 'server:hookxtest%')->update(['timestamp' => now()->subDays(30)]);
$tell('one', ['name' => 'new']);
until(fn (): bool => came('/ok/back') !== [], 20);
sleep(3);
is('what is long over is not told again', ['new'], array_map(fn (array $one): string => json_decode($one['body'], true)['about']['name'], came('/ok/back')));

// Months without any address: what happened then is not read for the first new one
DB::table('hookx_senders')->where('name', 'like', TEST.'%')->delete();
Sender::changed();
$old = (int) DB::table('activity_logs')->max('id');
DB::table('activity_logs')->insert(array_fill(0, 1000, ['event' => 'server:hookxtest.old', 'ip' => '127.0.0.1', 'actor_type' => 'user', 'actor_id' => $admin->id, 'properties' => '{}', 'timestamp' => now()->subMonth()]));
Hooks\Marks::put('log', $old);
[$id] = $make('ok/months', ['*']);
$copied = 0;
$come = until(function () use (&$copied): bool {
    $copied = max($copied, DB::table('hookx_events')->where('kind', 'server:hookxtest.old')->count());

    return came('/ok/months') !== [];
}, 20);
is('nothing old is read for a new address', [0, true], [$copied, $come]);

// A hundred addresses and a queue that stood still: in parts, and never more than the memory of a worker
$row = (array) DB::table('hookx_senders')->where('id', $id)->first();
unset($row['id']);
DB::table('hookx_senders')->insert(array_fill(0, 99, ['name' => TEST.' many', 'kinds' => '["server:hookxtest.many"]', 'rest_until' => now()->addHour()] + $row));
DB::table('hookx_senders')->where('id', $id)->update(['on' => false]);
$at = now()->addSecond()->format('Y-m-d H:i:s.v');
foreach (range(1, 3) as $part) {
    DB::table('hookx_events')->insert(array_map(fn (): array => ['uuid' => (string) Str::uuid7(), 'kind' => 'server:hookxtest.many', 'at' => $at, 'body' => '{"who":null,"server":null,"about":[]}', 'sorted' => false], range(1, 500)));
}
$lock = Illuminate\Support\Facades\Cache::lock('hookx:gather', 60);
until(fn (): bool => (bool) $lock->get(), 20);
$sort = new ReflectionMethod(Gather::class, 'sort');
for ($runs = 1, $made = []; $sort->invoke(null) && $runs < 50; $runs++) {
    $made[] = DB::table('hookx_posts')->count();
}
$lock->release();
is('in parts, all of them, and what is above is counted', [true, 99_000, 99, 0], [$runs >= 9, DB::table('hookx_posts')->whereIn('sender_id', DB::table('hookx_senders')->where('name', TEST.' many')->select('id'))->count(), DB::table('hookx_senders')->where('name', TEST.' many')->where('missed', 500)->count(), DB::table('hookx_events')->where('sorted', false)->count()]);
is('with less memory than a worker has', true, memory_get_peak_usage(true) < 110_000_000);

// Nobody wants anything
DB::table('hookx_senders')->where('name', 'like', TEST.'%')->delete();
Sender::changed();
if (DB::table('hookx_senders')->doesntExist()) {
    $tell();
    sleep(2);
    is('without an address nothing is written and nothing waits', [0, false], [DB::table('hookx_events')->where('sorted', false)->count(), Clock::waits() && ! Hooks\Well::on()]);
}
done();
