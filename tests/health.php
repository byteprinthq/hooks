<?php

// health.php <what>: the health address over real requests. "well": how it answers; "down <name> [why]": that this one part is said to be missing; "gone <name>": the
// panel cannot start without it. health.sh takes the parts away.
declare(strict_types=1);

$base = 'http://localhost/extensions/hooks';
$wrong = $asked = 0;
function same(string $what, mixed $want, mixed $got): void
{
    $GLOBALS['asked']++;
    if ($want !== $got) {
        $GLOBALS['wrong']++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', json_encode($got), "\n";
    }
}
/** @return array{int, string, float} */
function get(string $url, array $heads = []): array
{
    $line = curl_init($url);
    curl_setopt_array($line, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => $heads]);
    $text = (string) curl_exec($line);

    return [curl_getinfo($line, CURLINFO_RESPONSE_CODE), $text, curl_getinfo($line, CURLINFO_TOTAL_TIME)];
}
$file = '/tmp/hookx-health-key';
if (($argv[1] ?? '') === 'version') {
    // The panel writes its version into the cache again every five seconds and falls over when it cannot. Kept for good, our own look at the cache can be seen.
    require '/app/vendor/autoload.php';
    (require '/app/bootstrap/app.php')->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $cache = Illuminate\Support\Facades\Cache::store();
    ($argv[2] ?? '') === 'keep' ? $cache->forever('git-version', $cache->get('git-version')) : $cache->forget('git-version');
    exit;
}
if (($argv[1] ?? '') === 'gone') {
    // The panel keeps its settings and the list of its extensions there, so without it nobody of us is even asked. What counts: nothing says that all is well.
    foreach (['health', 'up'] as $one) {
        $line = get("$base/$one");
        same("{$argv[2]} is gone: $one never says that all is well", true, $line[0] !== 200 && trim($line[1]) !== 'ok');
        echo "{$argv[2]} gone: $one answers ", $line[0] ?: 'nothing', ' after ', round($line[2], 1), " s\n";
    }
    echo "$asked asked, $wrong wrong\n";
    exit($wrong ? 1 : 0);
}
if (($argv[1] ?? '') === 'down') {
    // Not without the panel: the test itself must not need what is missing.
    $key = trim((string) file_get_contents($file));
    sleep(11);
    [$code, $text, $took] = get("$base/health", ["Authorization: Bearer $key"]);
    $said = json_decode($text, true);
    $bad = array_values(array_map(fn (array $one): string => $one['name'], array_filter($said['checks'] ?? [], fn (array $one): bool => ! $one['ok'])));
    array_filter($said['nodes'] ?? [], fn (array $one): bool => ! $one['ok']) !== [] && $bad[] = 'node';
    same("{$argv[2]} is missing: 503", 503, $code);
    same("{$argv[2]} is said", true, in_array($argv[2], $bad, true));
    same('one word for the public', [503, 'trouble'], array_slice(get("$base/health"), 0, 2));
    same('within the time limits', true, $took < 15);
    isset($argv[3]) && same("{$argv[2]}: why", $argv[3], array_column($said['checks'] ?? [], 'note', 'name')[$argv[2]] ?? null);
    same('the panel answers all the same', 200, get("$base/up")[0]);
    echo "$asked asked, $wrong wrong\n{$argv[2]}: $code after ", round($took, 1), ' s, missing: ', implode(', ', $bad), ', up says ', get("$base/up")[0], "\n";
    exit($wrong ? 1 : 0);
}
require __DIR__.'/web.php';
use Hooks\Well;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

sweep();
$web = new Web(person('admin', true));
$A = '/api/admin/extensions/hooks';
$web->must('PUT', "$A/well", ['mode' => 'off']);
is('off at first: nothing there', [404, 'not found'], array_slice(get("$base/health"), 0, 2));
is('the trivial address answers all the same', [200, 'ok'], array_slice(get("$base/up"), 0, 2));
$key = $web->must('PUT', "$A/well", ['mode' => 'key', 'renew' => true])['key'];
is('a key, once', [48, null], [strlen((string) $key), $web->must('GET', "$A/well")['key'] ?? null]);
file_put_contents($file, $key);
chmod($file, 0600);
$well = until(function () use ($base, $key): bool {
    $all = get("$base/health/$key");

    return $all[0] === 200;
}, 100);
is('all is well after at most two minutes', true, $well ?: get("$base/health/$key"));
[$code, $text] = get("$base/health", ["X-Hooks-Key: $key"]);
is('every part is looked at', ['database', 'cache', 'scheduler', 'queue', 'disk'], array_column(json_decode($text, true)['checks'] ?? [], 'name'));
is('and every node', DB::table('nodes')->count(), count(json_decode($text, true)['nodes'] ?? []));
is('no address of a machine in it', 0, preg_match('/\d+\.\d+\.\d+\.\d+|https?:/', $text));
is('three ways to give the key', [200, 200, 200], [get("$base/health/$key")[0], get("$base/health", ["Authorization: Bearer $key"])[0], $code]);
is('without a key: nothing there', 404, get("$base/health")[0]);
is('with a wrong one too', 404, get("$base/health/wrong")[0]);
$new = $web->must('PUT', "$A/well", ['mode' => 'word', 'renew' => true])['key'];
is('the old key is over', 404, get("$base/health/$key")[0]);
is('one word for everybody', [200, 'ok'], array_slice(get("$base/health"), 0, 2));
is('and never kept by anybody between', true, str_contains((string) implode('', get_headers("$base/health")), 'no-store'));
file_put_contents($file, $new);
$looks = [];
$start = microtime(true);
for ($i = 0; $i < 60; $i++) {
    $looks[] = json_decode(get("$base/health/$new")[1], true)['checked_at'] ?? uniqid();
}
// One look serves everybody for ten seconds. On a slow panel sixty questions take longer than that.
is('sixty questions, one look every ten seconds', true, count(array_unique($looks)) <= 2 + intdiv((int) (microtime(true) - $start), 10));
// The clock ran ahead and was set back: what was seen "tomorrow" is not good until tomorrow
$kept = storage_path('framework/cache/hookx-well.json');
$look = json_decode((string) file_get_contents($kept), true);
file_put_contents($kept, json_encode(['look' => ['at' => time() + 86_400, 'status' => 'trouble', 'checks' => [], 'nodes' => []]] + $look));
is('a look from the future does not count', [200, 'ok'], array_slice(get("$base/health"), 0, 2));
done();
