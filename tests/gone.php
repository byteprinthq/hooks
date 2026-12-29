<?php

// gone.php: switched off and on again, and removed: nothing of Hooks stays. Puts it back from its own files at the end. Only on a panel of its own: it forgets every address.
declare(strict_types=1);

require __DIR__.'/web.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$copy = '/tmp/hookx-copy/hooks';
$run = static function (string $what): int {
    exec("php /app/artisan $what --no-interaction 2>&1", $lines, $code);
    $code === 0 || print implode("\n", $lines)."\n";

    return $code;
};
exec("rm -rf /tmp/hookx-copy && mkdir -p /tmp/hookx-copy && cp -r /app/extensions/hooks $copy");
register_shutdown_function(static function () use ($run, $copy): void {
    DB::table('extensions')->where('identifier', 'hooks')->exists() || is('it can be installed again', 0, $run("p:extension:install $copy --enable"));
    is('and starts with nothing', [true, 0], [Schema::hasTable('hookx_senders'), DB::table('hookx_senders')->count()]);
    exec('rm -rf /tmp/hookx-copy');
    done();
});
sweep();
clear();
$admin = person('admin', true);
$web = new Web($admin);
$web->must('POST', '/api/admin/extensions/hooks/senders', ['form' => 'json', 'name' => TEST, 'url' => 'https://hooks.example.net/ok/gone', 'kinds' => ['*']]);
$web->must('PUT', '/api/admin/extensions/hooks/well', ['mode' => 'word']);
$web->must('PATCH', '/api/admin/extensions/hooks/settings', ['settings' => ['own' => 7]]);
$place = static fn (string $short): array => $web->ask('POST', '/api/admin/locations', ['short' => $short, 'long' => 'x']);
$made = [$place(TEST.'-1')[1]['attributes']['id'] ?? 0];
is('it tells', true, until(fn (): bool => came('/ok/gone') !== [], 20));

is('off', 0, $run('p:extension:disable hooks'));
sleep(4);
clear();
$made[] = $place(TEST.'-2')[1]['attributes']['id'] ?? 0;
sleep(8);
is('off: nothing is told', [], came('/ok/gone'));
is('off: its pages are gone', 404, $web->ask('GET', '/api/admin/extensions/hooks/kinds')[0]);
// The panel answers every address it does not know with its own page and 200. The word is what tells.
foreach (['up', 'health'] as $one) {
    is("off: nobody says ok at $one", false, trim((string) @file_get_contents("http://localhost/extensions/hooks/$one", false, stream_context_create(['http' => ['ignore_errors' => true]]))) === 'ok');
}
is('off: everything is kept', 1, DB::table('hookx_senders')->where('name', TEST)->count());

is('on', 0, $run('p:extension:enable hooks'));
sleep(4);
$made[] = $place(TEST.'-3')[1]['attributes']['id'] ?? 0;
is('on: it tells again', true, until(fn (): bool => str_contains(implode(' ', array_column(came('/ok/gone'), 'body')), TEST.'-3'), 90));

is('removed', 0, $run('p:extension:remove hooks'));
$tables = array_values(array_filter(Schema::getTableListing(), fn (string $table): bool => str_contains($table, 'hookx')));
is('no table', [], $tables);
is('no migration', 0, DB::table('migrations')->where('migration', 'like', '%hookx%')->count());
is('no setting', 0, DB::table('extension_settings')->where('extension', 'hooks')->count());
// Another extension may have a file with this word in its name, such as Apps.
is('no file', [], array_values(array_filter(explode("\n", (string) shell_exec("find /app/storage /app/public -iname '*hook*' 2>/dev/null; find /app/extensions -maxdepth 1 -iname '*hook*'")), fn (string $one): bool => $one !== '')));
is('no line in the scheduler', false, str_contains((string) shell_exec('php /app/artisan schedule:list 2>&1'), 'ooks'));
foreach ($made as $id) {
    is('what people do goes on', 204, $web->ask('DELETE', "/api/admin/locations/$id")[0]);
}
DB::table('users')->where('id', $admin->id)->delete();
