<?php

declare(strict_types=1);

namespace Hooks;

use Carbon\CarbonImmutable;
use Generator;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Coroutine;
use GuzzleHttp\Promise\Utils;
use GuzzleHttp\TransferStats;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Activity;
use Throwable;

/**
 * Brings what is due to its addresses, in the queue. Every address has a lane of its own: in a lane one message after the other, all lanes at the same time.
 * So a slow receiver holds up nobody else.
 */
final class Send implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    /** Seconds until the next try of the same message, longer every time; the last one again and again until it is given up. */
    public const array AGAIN = [10, 30, 120, 600, 1800, 3600, 7200];

    /** Seconds a whole address rests after so many failures in a row: a dead one is not asked anew for every message. */
    public const array REST = [0, 5, 15, 60, 300, 900, 1800];

    /** Failures there must have been, too, before an address is switched off. */
    public const int ENOUGH = 10;

    public const int LANES = 20;

    /** Seconds in which new messages are begun; then other work of the panel gets its turn at the worker. */
    private const float WORK = 8.0;

    private const int CONNECT = 4;

    private const int SECONDS = 8;

    private const int ANSWER = 1000;

    /** Bytes after which we hang up. */
    private const int MOST_BYTES = 16_384;

    public int $tries = 1;

    public int $timeout = 55;

    public string $queue = 'low';

    public mixed $delay = null;

    public static function soon(int $seconds = 0): void
    {
        rescue(static function () use ($seconds): void {
            // One that waits for its time never keeps one back that is needed now.
            if (Cache::add($seconds > 0 ? 'hookx:later' : 'hookx:sending', 1, $seconds + 10)) {
                $job = new self;
                $job->delay = $seconds > 0 ? $seconds : null;
                dispatch($job);
            }
        });
    }

    public function handle(): void
    {
        Cache::forget('hookx:sending');
        Cache::forget('hookx:later');
        $lock = Cache::lock('hookx:send', 60);
        if (! $lock->get()) {
            self::soon(3);

            return;
        }
        try {
            Options::read();
            self::lost();
            $client = new Client(['http_errors' => false, 'allow_redirects' => false, 'proxy' => '', 'decode_content' => false, 'connect_timeout' => self::CONNECT, 'timeout' => self::SECONDS]);
            // Those that waited longest first.
            $ids = self::due()->orderByRaw('min(hookx_posts.due_at)')->limit(self::LANES)->pluck('sender_id');
            $senders = Sender::query()->whereKey($ids)->get();
            // All names are asked for at the same time, with a few seconds for all of them together, and before anything is on its way. Whose name was not found by
            // then fails and rests like any other; the time for sending begins afterwards, so nobody else loses any of it.
            $hosts = $senders->map(static fn (Sender $sender): string => Outside::host($sender->secret['url']))->reject(static fn (string $host): bool => filter_var($host, FILTER_VALIDATE_IP) !== false);
            $names = Names::ask($hosts->values()->all());
            $ways = $senders->mapWithKeys(static fn (Sender $sender): array => [$sender->id => self::way($sender, $names)]);
            $until = microtime(true) + self::WORK;
            $lanes = $senders->map(fn (Sender $sender) => Coroutine::of(fn (): Generator => self::lane($client, $sender, $ways[$sender->id], $until)));
            Utils::settle($lanes->all())->wait();
        } finally {
            $lock->release();
        }
        self::due()->exists() ? self::soon() : self::later();
    }

    /** Messages whose worker was stopped in the middle. Nobody knows whether they arrived: they go again, with the same id. */
    public static function lost(): void
    {
        DB::table('hookx_posts')->where('state', 'busy')->where('busy_at', '<', now()->subMinutes(2))->update(['state' => 'waiting', 'note' => 'lost', 'due_at' => now()]);
    }

    /** Addresses with a message that may go now. */
    public static function due(): \Illuminate\Database\Query\Builder
    {
        return DB::table('hookx_posts')->join('hookx_senders', 'hookx_senders.id', '=', 'hookx_posts.sender_id')->where('hookx_posts.state', 'waiting')->where('hookx_posts.due_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('hookx_senders.rest_until')->orWhere('hookx_senders.rest_until', '<=', now())->orWhere('hookx_posts.test', true))->groupBy('sender_id')->select('sender_id');
    }

    /** The next one within the minute; after that the clock looks. */
    private static function later(): void
    {
        $next = DB::table('hookx_posts')->join('hookx_senders', 'hookx_senders.id', '=', 'hookx_posts.sender_id')->where('hookx_posts.state', 'waiting')
            ->selectRaw('min(greatest(hookx_posts.due_at, coalesce(hookx_senders.rest_until, hookx_posts.due_at))) as at')->value('at');
        if ($next !== null && ($wait = (int) ceil(now()->diffInSeconds(CarbonImmutable::parse($next)))) < 60) {
            self::soon(max(1, $wait));
        }
    }

    /** @param array<string, list<string>|null> $names @return array{host: string, port: int, ip: string}|Refused */
    private static function way(Sender $sender, array $names): array|Refused
    {
        try {
            return Outside::way($sender->secret['url'], $sender->server_id === null, $names);
        } catch (Refused $no) {
            return $no;
        }
    }

    /** @param array{host: string, port: int, ip: string}|Refused $way good for this run of a few seconds */
    private static function lane(Client $client, Sender $sender, array|Refused $way, float $until): Generator
    {
        $url = $sender->secret['url'];
        while (microtime(true) < $until && ($post = self::next($sender)) !== null) {
            // Somebody changed the address a moment ago: its name is asked for in the next run.
            if ($sender->secret['url'] !== $url) {
                return;
            }
            $post->tries++;
            // Whoever turns "waiting" into "busy" has it.
            if (DB::table('hookx_posts')->where('id', $post->id)->where('state', 'waiting')->update(['state' => 'busy', 'busy_at' => now(), 'tries' => $post->tries]) === 0) {
                continue;
            }
            $begun = microtime(true);
            $came = (object) ['code' => null, 'text' => '', 'ip' => null, 'wait' => 0];
            $note = null;
            try {
                throw_if($way instanceof Refused, $way);
                $body = Body::of($sender, $post);
                yield $client->requestAsync('POST', $url, self::options($way, $came) + ['headers' => Body::headers($sender, $post, $body), 'body' => $body])
                    // An answer that is too long or drips on and on is cut; by then its code is known.
                    ->otherwise(static function (mixed $why) use ($came, &$note): void {
                        $text = $why instanceof Throwable ? $why->getMessage() : '';
                        $came->code === null && $note = match (true) {
                            preg_match('/cURL error (35|51|53|54|58|59|60|64|66|77|80|82|83|90|91)\b/', $text) === 1 => 'certificate',
                            str_contains($text, 'cURL error 28') => 'slow',
                            default => 'no_answer',
                        };
                    });
                if ($came->ip !== null && @inet_pton($came->ip) !== inet_pton($way['ip'])) {
                    [$note, $came->code, $came->text] = ['private', null, ''];
                }
            } catch (Refused $no) {
                $note = $sender->server_id === null ? $no->getMessage() : Outside::veiled($no->getMessage());
            } catch (Throwable $trouble) {
                report($trouble);
                $note = 'no_answer';
            }
            $spent = microtime(true) - $begun;
            if (! self::after($sender, $post, $came, $note, $spent)) {
                return;
            }
            if ($spent > 2) {
                // An address that takes its time gets a third of ours at most.
                DB::table('hookx_senders')->where('id', $sender->id)->update(['rest_until' => now()->addSeconds((int) ceil($spent * 2))]);

                return;
            }
        }
    }

    /** @param array{host: string, port: int, ip: string} $way @return array<string, mixed> */
    private static function options(array $way, object $came): array
    {
        $ip = str_contains($way['ip'], ':') ? "[{$way['ip']}]" : $way['ip'];
        $host = str_contains($way['host'], ':') ? "[{$way['host']}]" : $way['host'];
        $bytes = 0;

        return [
            'curl' => [
                CURLOPT_RESOLVE => ["$host:{$way['port']}:$ip"], CURLOPT_PROTOCOLS_STR => 'http,https', CURLOPT_NOPROXY => '*',
                // Taking less than what was offered makes curl hang up.
                CURLOPT_WRITEFUNCTION => static function (mixed $curl, string $part) use ($came, &$bytes): int {
                    $came->text .= substr($part, 0, max(0, self::ANSWER - strlen($came->text)));

                    return ($bytes += strlen($part)) > self::MOST_BYTES ? 0 : strlen($part);
                },
            ],
            'on_headers' => static function (\Psr\Http\Message\ResponseInterface $answer) use ($came): void {
                $came->code = $answer->getStatusCode();
                $came->wait = (int) min(3600, max(0, (float) $answer->getHeaderLine('Retry-After')));
            },
            'on_stats' => static function (TransferStats $stats) use ($came): void {
                $came->ip = $stats->getHandlerStat('primary_ip') ?: null;
            },
        ];
    }

    private static function next(Sender $sender): ?Post
    {
        $sender->refresh()->load(['user', 'server.subusers']);
        $now = now();
        $query = Post::query()->with('event')->where('sender_id', $sender->id)->where('state', 'waiting')->where('due_at', '<=', $now);
        $test = (clone $query)->where('test', true)->orderBy('id')->first();
        $why = $sender->stops();
        // Whoever tries an address that is off wants to know whether it works again.
        if ($why !== null && ! ($test !== null && in_array($why, ['off', 'dead', 'gone'], true))) {
            self::drop($sender->id, $why);

            return null;
        }
        if ($test !== null) {
            return $test;
        }
        if ($sender->rest_until?->isFuture()) {
            return null;
        }
        $sent = DB::table('hookx_posts')->where('sender_id', $sender->id)->where('done_at', '>', $now->subMinute())->whereNotNull('ms')->count();
        if ($sent >= Options::most()) {
            DB::table('hookx_senders')->where('id', $sender->id)->update(['rest_until' => now()->addSeconds(10)]);

            return null;
        }

        return $query->orderBy('id')->first();
    }

    /** @return bool whether the lane goes on */
    private static function after(Sender $sender, Post $post, object $came, ?string $note, float $spent): bool
    {
        $good = $came->code >= 200 && $came->code < 300;
        $now = now()->toImmutable();
        $told = ['code' => $came->code, 'ms' => (int) round($spent * 1000), 'answer' => self::read($came->text), 'busy_at' => null];
        if ($good) {
            DB::table('hookx_posts')->where('id', $post->id)->update($told + ['state' => 'sent', 'note' => null, 'done_at' => $now, 'due_at' => null]);
            DB::table('hookx_senders')->where('id', $sender->id)->update(['failures' => 0, 'failing_since' => null, 'rest_until' => null, 'good_at' => $now]);

            return true;
        }
        $note ??= match (true) {
            $came->code === 410 => 'gone',
            $came->code === 429 => 'busy',
            $came->code >= 300 && $came->code < 400 => 'moved',
            in_array($came->code, [401, 403], true) => 'forbidden',
            $came->code === 404 => 'missing',
            $came->code >= 500 => 'trouble',
            default => 'refused',
        };
        $wait = max(self::AGAIN[$post->tries - 1] ?? 7200, $came->wait);
        // A trial says so to the person who pressed the button, and that is enough.
        $over = $post->test || $note === 'gone' || $now->addSeconds($wait)->gt($post->made_at->addHours(Options::hours()));
        DB::table('hookx_posts')->where('id', $post->id)->update($told + ['note' => $note] + ($over ? ['state' => 'failed', 'done_at' => $now, 'due_at' => null] : ['state' => 'waiting', 'due_at' => $now->addSeconds($wait)]));
        if ($post->test) {
            return true;
        }
        $failures = $sender->failures + 1;
        $since = $sender->failing_since ?? $now;
        DB::table('hookx_senders')->where('id', $sender->id)->update(['failures' => $failures, 'failing_since' => $since, 'rest_until' => $now->addSeconds(max(self::REST[min($failures, count(self::REST) - 1)], $came->code === 429 ? $came->wait : 0))]);
        if ($note === 'gone' || $failures >= self::ENOUGH && $since->lte($now->subDays(Options::dead()))) {
            self::off($sender, $note === 'gone' ? 'gone' : 'dead');
        }

        return false;
    }

    /** An address that says it is gone, or was silent for days, gets nothing more until a person switches it on. */
    private static function off(Sender $sender, string $why): void
    {
        if (DB::table('hookx_senders')->where('id', $sender->id)->where('on', true)->update(['on' => false, 'stopped' => $why]) === 0) {
            return;
        }
        Sender::changed();
        self::drop($sender->id, $why);
        rescue(static function () use ($sender, $why): void {
            $log = Activity::event($sender->server_id === null ? 'admin:hooks.stopped' : 'server:hooks.stopped')->anonymous()->property('name', $sender->name);
            ($sender->server === null ? $log : $log->subject($sender->server))->log();
        });
        rescue(static fn () => $sender->user !== null && Letter::stopped($sender, $why));
    }

    public static function drop(int $sender, string $why): void
    {
        DB::table('hookx_posts')->where('sender_id', $sender)->where('state', 'waiting')->update(['state' => 'dropped', 'note' => "stops_$why", 'done_at' => now(), 'due_at' => null]);
    }

    /** What a receiver says is shown as plain text. */
    private static function read(string $text): ?string
    {
        $text = trim(preg_replace('/[^\P{C}\n\t]+/u', '', mb_scrub($text)) ?? '');

        return $text === '' ? null : $text;
    }

    public function failed(?Throwable $trouble): void
    {
        // The look of the minute takes up what was left.
    }
}
