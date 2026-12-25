<?php

// names.php: a customer whose name service never answers, beside one where all is well. Started by names.sh, which puts names.py in front of the name service.
declare(strict_types=1);

require __DIR__.'/web.php';

use Hooks\Names;
use Hooks\Sender;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Activity;

sweep();
register_shutdown_function(static function (): void {
    sweep();
    DB::table('activity_logs')->where('event', 'server:hookxtest.names')->delete();
});
clear();
$begun = microtime(true);
$found = Names::ask(['hooks.example.net', 'silent.example.net', 'nobody.example.net', 'silent2.example.net', 'inside.example.net']);
is('it stops when its time is over', true, ($took = microtime(true) - $begun) >= 2.9 && $took < 3.4);
is('who answers is found, who does not is known as silent, and who does not exist as none', [true, null, [], null, true], [($found['hooks.example.net'][0] ?? '') !== '', $found['silent.example.net'], $found['nobody.example.net'], $found['silent2.example.net'], ($found['inside.example.net'][0] ?? '') !== '']);
$begun = microtime(true);
Names::ask(['hooks.example.net', 'other.example.net']);
is('without a silent one it does not wait', true, microtime(true) - $begun < 1);
// To see that this test can fail at all: the lookup of PHP waits much longer.
$begun = microtime(true);
@dns_get_record('silent.example.net.', DNS_A);
echo 'the lookup of PHP itself waits ', round($usual = microtime(true) - $begun, 1), " s for one name\n";
is('which is longer than ours for all', true, $usual > 3.4);

$admin = person('admin', true);
$web = new Web($admin);
$make = static fn (string $name): int => $web->must('POST', '/api/admin/extensions/hooks/senders', ['form' => 'json', 'name' => TEST." $name", 'url' => "https://hooks.example.net/ok/$name", 'kinds' => ['server:hookxtest.names']])['sender']['id'];
// More silent ones than one, and older than the healthy one, so that they are taken first.
$silent = [$make('silent1'), $make('silent2'), $make('silent3'), $make('silent4')];
foreach ($silent as $n => $id) {
    $one = Sender::query()->findOrFail($id);
    $one->forceFill(['secret' => ['url' => "https://silent$n.example.net/ok"] + $one->secret])->save();
}
$well = $make('well');
$tell = static fn () => Activity::event('server:hookxtest.names')->actor($admin)->property('name', 'x')->log();
// Twelve seconds: one until it is gathered, three the worker may be asleep, three for the names, the same three once more when a run was already going on, and two
// to spare. With the lookup of PHP it was five for each kind of address of each silent one, so forty here.
foreach ([1, 2] as $run) {
    $begun = microtime(true);
    $tell();
    until(fn (): bool => count(came('/ok/well')) >= $run, 20);
    $took = microtime(true) - $begun;
    echo "run $run: the healthy one has its message after ", round($took, 1), " s\n";
    is("run $run: in time", true, count(came('/ok/well')) === $run && $took < 12);
    is("run $run: each silent one failed, and says why", 4, until(fn (): bool => DB::table('hookx_posts')->whereIn('sender_id', $silent)->where('note', 'silent')->distinct()->count('sender_id') === 4, 10) ? 4 : DB::table('hookx_posts')->whereIn('sender_id', $silent)->pluck('note')->all());
    is("run $run: and rests", 4, DB::table('hookx_senders')->whereIn('id', $silent)->where('failures', '>=', 1)->whereNotNull('rest_until')->count());
    if ($run === 1) {
        // The next run has the silent ones in it again.
        DB::table('hookx_senders')->whereIn('id', $silent)->update(['rest_until' => null]);
        DB::table('hookx_posts')->whereIn('sender_id', $silent)->where('state', 'waiting')->update(['due_at' => now()->subMinute()]);
    }
}
is('nothing was sent to the silent ones', 0, count(came('/ok')) - count(came('/ok/well')));

// A name that led outside when the address was saved and leads inside now
$turn = $web->must('POST', '/api/admin/extensions/hooks/senders', ['form' => 'json', 'name' => TEST.' turn', 'url' => 'https://turn.example.net/ok/turn', 'kinds' => ['server:hookxtest.names']])['sender']['id'];
$tell();
until(fn (): bool => DB::table('hookx_posts')->where('sender_id', $turn)->where('tries', 1)->where('state', 'waiting')->exists(), 20);
is('a name that turns: refused when it is sent', 'private', DB::table('hookx_posts')->where('sender_id', $turn)->value('note'));
[$code, $said] = $web->ask('POST', '/api/admin/extensions/hooks/senders', ['form' => 'json', 'name' => TEST.' mixed', 'url' => 'https://mixed.example.net/ok/mixed', 'kinds' => ['server:hookxtest.names']]);
is('a name that leads to both: refused at once', [422, 'private'], [$code, $said['stop'] ?? null]);
is('nothing went to either', [], array_merge(came('/ok/turn'), came('/ok/mixed')));
is('the queue lives', 0, DB::table('failed_jobs')->where('failed_at', '>', now()->subMinute())->where('payload', 'like', '%Hooks%')->count());
done();
