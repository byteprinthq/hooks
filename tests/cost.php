<?php

// cost.php: what Hooks costs, without and with 1, 10 and 100 addresses: CPU time of an answer of the panel, of a minute, and of a real event. Nothing is asked, only shown.
declare(strict_types=1);

require __DIR__.'/web.php';

use Hooks\Clock;
use Hooks\Gather;
use Hooks\Send;
use Hooks\Sender;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Activity;

sweep();
register_shutdown_function(static function (): void {
    sweep();
    DB::table('activity_logs')->where('event', 'server:hookxtest.cost')->delete();
});
$admin = person('admin', true);
/** CPU time of this process in milliseconds: the middle of many. */
$cpu = static function (callable $do, int $times): float {
    $all = [];
    for ($i = 0; $i < $times; $i++) {
        $a = getrusage();
        $do();
        $b = getrusage();
        $all[] = ($b['ru_utime.tv_sec'] - $a['ru_utime.tv_sec'] + $b['ru_stime.tv_sec'] - $a['ru_stime.tv_sec']) * 1000 + ($b['ru_utime.tv_usec'] - $a['ru_utime.tv_usec'] + $b['ru_stime.tv_usec'] - $a['ru_stime.tv_usec']) / 1000;
    }
    sort($all);

    return round($all[intdiv($times, 2)], 2);
};
$questions = static function (callable $do): int {
    DB::flushQueryLog();
    DB::enableQueryLog();
    $do();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
};
/** CPU time of a whole answer of the panel, from the start of PHP to its end, in a process of its own: the middle of 25. */
file_put_contents('/tmp/hookx-answer.php', '<?php require "/app/vendor/autoload.php"; $app = require "/app/bootstrap/app.php"; $kernel = $app->make(Illuminate\\Contracts\\Http\\Kernel::class); $request = Illuminate\\Http\\Request::create("/auth/login"); $kernel->terminate($request, $kernel->handle($request));');
$answer = static function (): float {
    $all = [];
    for ($i = 0; $i < 25; $i++) {
        $a = getrusage(1);
        exec('php /tmp/hookx-answer.php');
        $b = getrusage(1);
        $all[] = ($b['ru_utime.tv_sec'] - $a['ru_utime.tv_sec'] + $b['ru_stime.tv_sec'] - $a['ru_stime.tv_sec']) * 1000 + ($b['ru_utime.tv_usec'] - $a['ru_utime.tv_usec'] + $b['ru_stime.tv_usec'] - $a['ru_stime.tv_usec']) / 1000;
    }
    sort($all);

    return round($all[12], 1);
};
$act = static fn () => Activity::event('server:hookxtest.cost')->actor($admin)->property('name', 'x')->log();
$minute = static function (): void {
    Clock::waits() && Clock::tick();
};
exec('php /app/artisan p:extension:disable hooks --no-interaction');
printf("a whole answer of the panel without Hooks: %.1f ms of CPU time\n", $answer());
exec('php /app/artisan p:extension:enable hooks --no-interaction');
echo "addresses | a whole answer: CPU ms | one thing happens: CPU ms, questions | a minute, nothing new: CPU ms, questions | sorting 100 events: CPU ms\n";
foreach ([0, 1, 10, 100] as $many) {
    DB::table('hookx_senders')->where('name', 'like', TEST.'%')->delete();
    for ($i = 0; $i < $many; $i++) {
        (new Sender)->forceFill(['server_id' => null, 'user_id' => $admin->id, 'user_name' => $admin->username, 'form' => 'json', 'name' => TEST." $i", 'secret' => ['url' => 'https://hooks.example.net/ok/cost', 'key' => str_repeat('k', 48)], 'host' => 'hooks.example.net', 'kinds' => ['server:hookxtest.cost'], 'on' => true, 'language' => 'en', 'ips' => false])->fromNow()->forceFill(['rest_until' => now()->addHour()])->save();
    }
    Sender::changed();
    Sender::wanted();
    $whole = $answer();
    $act();
    $one = [$cpu($act, 60), $questions($act)];
    // They rest, so that only the work before the sending is measured.
    until(fn (): bool => ! Gather::behind(), 60);
    DB::table('hookx_posts')->delete();
    $still = [$cpu($minute, 40), $questions($minute)];
    // A hundred at once.
    $rows = array_fill(0, 100, ['event' => 'server:hookxtest.cost', 'ip' => '127.0.0.1', 'actor_type' => 'user', 'actor_id' => $admin->id, 'properties' => '{"name":"x"}', 'timestamp' => now()]);
    DB::table('activity_logs')->insert($rows);
    $sort = $cpu(static fn () => (new Gather)->handle(), 1);
    DB::table('hookx_posts')->whereIn('state', ['waiting', 'busy'])->delete();
    printf("%9d | %6.1f | %6.2f, %d | %6.2f, %d | %6.1f\n", $many, $whole, $one[0], $one[1], $still[0], $still[1], $sort);
}
