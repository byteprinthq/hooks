<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Http\Client\Response as Answer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Redis\RedisManager;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PDO;
use Pterodactyl\Models\Node;
use Throwable;

/**
 * "Is everything well", for programs that watch the panel. Every part has a time limit, and one look serves everybody for some seconds. What is remembered lies in
 * a file, because the database and the cache are what may be missing.
 */
final class Well
{
    public const array MODES = ['off', 'key', 'word'];

    /** Seconds one look is good for. */
    public const int FRESH = 10;

    /** Seconds without a sign of life after which the scheduler and the queue count as standing still. */
    private const int TICK = 180;

    private const int BEAT = 300;

    private const int LIMIT = 2;

    private const int NODE = 4;

    /** The trivial address: PHP answers. */
    public static function up(): Response
    {
        return self::plain('ok', 200);
    }

    public static function serve(Request $request, ?string $key = null): Response|JsonResponse
    {
        $state = self::state();
        if ($state['mode'] === 'off') {
            return self::plain('not found', 404);
        }
        $key ??= $request->bearerToken() ?? $request->header('X-Hooks-Key');
        $knows = is_string($key) && $key !== '' && hash_equals((string) $state['hash'], hash('sha256', $key));
        // A wrong key gets what somebody without one gets, but never the word: whoever set it up should notice.
        if (! $knows && ($state['mode'] !== 'word' || $key !== null)) {
            return self::plain('not found', 404);
        }
        $look = self::look();
        $status = $look['status'] === 'ok' ? 200 : 503;

        return $knows ? self::bare(new JsonResponse($look, $status, options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : self::plain($look['status'], $status);
    }

    public static function on(): bool
    {
        $mode = rescue(fn (): mixed => Cache::get('hookx:well'), null, false);
        if (! is_string($mode)) {
            $mode = self::state()['mode'];
            rescue(fn () => Cache::put('hookx:well', $mode, 3600), null, false);
        }

        return $mode !== 'off';
    }

    /** @return array{mode: string, hash: string|null, made: int} */
    public static function state(): array
    {
        try {
            $state = json_decode((string) Marks::get('well'), true);
        } catch (Throwable) {
            // Without the database the last thing known counts.
            $state = self::file()['state'] ?? null;
        }

        return ['mode' => in_array($state['mode'] ?? null, self::MODES, true) ? $state['mode'] : 'off', 'hash' => $state['hash'] ?? null, 'made' => (int) ($state['made'] ?? 0)];
    }

    /** @return string|null the key, when there is a new one: shown now and never again */
    public static function set(string $mode, bool $renew): ?string
    {
        $state = self::state();
        $key = $mode !== 'off' && ($renew || $state['hash'] === null) ? Str::random(48) : null;
        if ($mode === 'off') {
            Marks::drop('tick', 'beat');
        }
        $state = ['mode' => $mode, 'hash' => $key === null ? $state['hash'] : hash('sha256', $key), 'made' => $state['mode'] === 'off' ? time() : $state['made']];
        Marks::put('well', (string) json_encode($state));
        rescue(fn () => Cache::forget('hookx:well'), null, false);
        self::keep(['state' => $state]);

        return $key;
    }

    /** What was seen a moment ago, or a new look. However many ask, one looks. @return array<string, mixed> */
    public static function look(): array
    {
        $kept = self::file()['look'] ?? null;
        if (is_array($kept) && self::age($kept['at']) < self::FRESH) {
            return self::told($kept);
        }
        $lock = @fopen(self::path().'.lock', 'c');
        if ($lock === false) {
            return self::told(['at' => time(), 'status' => 'trouble', 'checks' => [['name' => 'disk', 'ok' => false, 'ms' => 0, 'note' => 'not_written']], 'nodes' => []]);
        }
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                if (is_array($kept) && self::age($kept['at']) < 60) {
                    return self::told($kept);
                }
                for ($i = 0; $i < 50; $i++) {
                    usleep(200_000);
                    $kept = self::file()['look'] ?? null;
                    if (is_array($kept) && self::age($kept['at']) < self::FRESH) {
                        return self::told($kept);
                    }
                }

                return self::told(['at' => time(), 'status' => 'trouble', 'checks' => [], 'nodes' => []]);
            }
            $look = self::now();
            self::keep(['look' => $look]);

            return self::told($look);
        } finally {
            fclose($lock);
        }
    }

    /** @return array<string, mixed> */
    private static function now(): array
    {
        $checks = [
            self::check('database', self::database(...)),
            self::check('cache', self::cache(...)),
            self::check('scheduler', static fn (): ?string => self::sign('tick', self::TICK)),
            self::check('queue', static fn (): ?string => self::sign('beat', self::BEAT)),
            self::check('disk', self::disk(...)),
        ];
        $nodes = rescue(self::nodes(...), [], false);
        $counts = rescue(static fn (): bool => Options::nodes(), true, false);
        $well = array_all($checks, static fn (array $one): bool => $one['ok']) && (! $counts || array_all($nodes, static fn (array $one): bool => $one['ok']));

        return ['at' => time(), 'status' => $well ? 'ok' : 'trouble', 'checks' => $checks, 'nodes' => $nodes];
    }

    /** @param callable(): ?string $look null when all is well, else the word for what is wrong @return array{name: string, ok: bool, ms: int, note: string|null} */
    private static function check(string $name, callable $look): array
    {
        $begun = hrtime(true);
        try {
            $note = $look();
        } catch (Throwable) {
            $note = 'no_answer';
        }

        return ['name' => $name, 'ok' => $note === null || $note === 'starting', 'ms' => (int) ((hrtime(true) - $begun) / 1e6), 'note' => $note];
    }

    /** A connection of its own, so that its time limits touch nobody else. It writes and reads. */
    private static function database(): ?string
    {
        $name = (string) config('database.default');
        $own = config("database.connections.$name");
        ini_set('mysqlnd.net_read_timeout', (string) (self::LIMIT + 1));
        $own['options'] = [PDO::ATTR_TIMEOUT => self::LIMIT] + ($own['options'] ?? []);
        config(['database.connections.hookx_well' => $own]);
        try {
            $link = DB::connection('hookx_well');
            $link->select('select 1');
            in_array($own['driver'] ?? '', ['mysql', 'mariadb'], true) && $link->statement('set session innodb_lock_wait_timeout = '.self::LIMIT);
            $sign = Str::random(12);

            // It answers up to here. Whatever goes wrong now is about writing: read-only, or the disk is full.
            return self::kept(static function () use ($link, $sign): bool {
                $link->table('hookx_marks')->upsert(['name' => 'write', 'value' => $sign], ['name'], ['value']);

                return $link->table('hookx_marks')->where('name', 'write')->value('value') === $sign;
            });
        } finally {
            DB::purge('hookx_well');
        }
    }

    private static function cache(): ?string
    {
        $sign = Str::random(12);
        $store = config('cache.stores.'.config('cache.default'));
        if (($store['driver'] ?? '') === 'redis') {
            $all = (array) config('database.redis');
            $link = $store['connection'] ?? 'default';
            $all[$link] = ['timeout' => self::LIMIT, 'read_timeout' => self::LIMIT] + (array) ($all[$link] ?? []);
            $redis = (new RedisManager(app(), (string) ($all['client'] ?? 'phpredis'), $all))->connection($link);
            $redis->command('get', ['hookx:sign']);

            return self::kept(static function () use ($redis, $sign): bool {
                $redis->command('setex', ['hookx:sign', 30, $sign]);

                return $redis->command('get', ['hookx:sign']) === $sign;
            });
        }
        Cache::get('hookx:sign');

        return self::kept(static fn (): bool => Cache::put('hookx:sign', $sign, 30) && Cache::get('hookx:sign') === $sign);
    }

    /** @param callable(): bool $write */
    private static function kept(callable $write): ?string
    {
        try {
            return $write() ? null : 'not_written';
        } catch (Throwable) {
            return 'not_written';
        }
    }

    /** Seconds between then and now. When the clock was set back, "then" lies ahead, and an old "all is well" must not count until the clock is there again. */
    private static function age(int $then): int
    {
        return abs(time() - $then);
    }

    private static function sign(string $name, int $most): ?string
    {
        $at = Marks::get($name);
        if ($at !== null && self::age((int) $at) <= $most) {
            return null;
        }

        // Just switched on: the first sign has not come yet.
        return self::age(self::state()['made']) <= $most ? 'starting' : 'stands';
    }

    private static function disk(): ?string
    {
        $folder = storage_path();
        $all = @disk_total_space($folder);
        $free = @disk_free_space($folder);
        if (! $all || $free === false) {
            return 'no_answer';
        }
        $file = self::path().'.try';
        $wrote = @file_put_contents($file, str_repeat('.', 4096)) === 4096;
        @unlink($file);

        return $wrote ? ($free / $all * 100 < Options::disk() ? 'full' : null) : 'not_written';
    }

    /** All at the same time, each with its own limit. @return list<array{id: int, name: string, ok: bool, ms: int, note: string|null}> */
    private static function nodes(): array
    {
        $nodes = Node::query()->orderBy('id')->get();
        $asked = $nodes->reject(fn (Node $node): bool => $node->isUnderMaintenance());
        $answers = [];
        foreach ($asked->chunk(50) as $some) {
            $answers += Http::pool(static fn ($pool): array => $some->map(static fn (Node $node) => $pool->as((string) $node->id)->withToken($node->getDecryptedKey())->acceptJson()->connectTimeout(self::NODE)->timeout(self::NODE)
                ->withOptions(['allow_redirects' => false, 'verify' => App::isProduction()])->get($node->getConnectionAddress().'/api/system'))->all());
        }

        return $nodes->map(static function (Node $node) use ($answers): array {
            $answer = $answers[$node->id] ?? null;
            $note = match (true) {
                $node->isUnderMaintenance() => 'maintenance',
                ! $answer instanceof Answer => 'no_answer',
                in_array($answer->status(), [401, 403], true) => 'forbidden',
                ! $answer->successful() || ! is_string(rescue(fn () => $answer->json('version'), null, false)) => 'strange',
                default => null,
            };

            return ['id' => $node->id, 'name' => $node->name, 'ok' => $note === null || $note === 'maintenance', 'ms' => $answer instanceof Answer ? (int) round(($answer->transferStats?->getTransferTime() ?? 0) * 1000) : 0, 'note' => $note];
        })->values()->all();
    }

    /** @param array<string, mixed> $look @return array<string, mixed> */
    private static function told(array $look): array
    {
        return ['status' => $look['status'], 'checked_at' => gmdate('Y-m-d\TH:i:s\Z', $look['at']), 'checks' => $look['checks'], 'nodes' => $look['nodes']];
    }

    private static function path(): string
    {
        return storage_path('framework/cache/hookx-well.json');
    }

    /** @return array<string, mixed> */
    private static function file(): array
    {
        return (array) json_decode((string) @file_get_contents(self::path()), true);
    }

    /** @param array<string, mixed> $new */
    private static function keep(array $new): void
    {
        $path = self::path();
        // Whole or not at all: another process may be reading.
        $some = $path.'.'.getmypid();
        if (@file_put_contents($some, (string) json_encode($new + self::file())) === false || ! @rename($some, $path)) {
            @unlink($some);
        }
    }

    /** Nothing of the look stays when Hooks is removed. */
    public static function forget(): void
    {
        foreach (glob(self::path().'*') ?: [] as $file) {
            @unlink($file);
        }
    }

    private static function plain(string $word, int $status): Response
    {
        return self::bare(new Response($word, $status, ['Content-Type' => 'text/plain; charset=utf-8']));
    }

    /** @template T of \Symfony\Component\HttpFoundation\Response @param T $answer @return T */
    private static function bare(\Symfony\Component\HttpFoundation\Response $answer): \Symfony\Component\HttpFoundation\Response
    {
        $answer->headers->add(['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff']);

        return $answer;
    }
}
