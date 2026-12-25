<?php

declare(strict_types=1);

namespace Hooks;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Throwable;

/** Makes messages out of what happened: reads on in the activity log, takes what Ear wrote down, and asks each address whether it wants it. In the queue. */
final class Gather implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    /** Entries looked at once more: a slow request may finish writing a smaller number later than a quick one a bigger. */
    private const int OVERLAP = 200;

    /** Minutes after which nobody is still writing one. What is older was told, and its message may be tidied away already. */
    private const int LATE = 15;

    private const int CHUNK = 500;

    /** Entries in one run; the rest is for the next one, so that others get their turn at the worker. */
    private const int MOST = 3000;

    /** Seconds in which reading goes on. On a slow disk a run must end long before the worker is stopped, or it would never get further. */
    private const float WORK = 15.0;

    /** Messages made in one go; the rest is for the next run. A hundred addresses and a long queue would otherwise need more memory than the worker has. */
    private const int POSTS = 10_000;

    /** Messages one address may have waiting. What comes after is counted, not kept. */
    public const int WAITING = 1000;

    public int $tries = 1;

    public int $timeout = 50;

    public string $queue = 'low';

    public mixed $delay = null;

    /** One run for everything that happens within a moment. After the transaction, or the worker would look too early. */
    public static function soon(int $seconds = 1): void
    {
        DB::afterCommit(static function () use ($seconds): void {
            rescue(static function () use ($seconds): void {
                if (Cache::add('hookx:soon', 1, 30)) {
                    $job = new self;
                    $job->delay = $seconds;
                    dispatch($job);
                }
            });
        });
    }

    public function handle(): void
    {
        // Taken back first: what happens from here on asks for a run of its own.
        Cache::forget('hookx:soon');
        $lock = Cache::lock('hookx:gather', 60);
        if (! $lock->get()) {
            self::soon(3);

            return;
        }
        try {
            Options::read();
            $more = self::read();
            $more = self::sort() || $more;
        } finally {
            $lock->release();
        }
        $more && self::soon(0);
        Send::soon();
    }

    /** Whether there is something new in the activity log. What comes from the machines (SFTP) is written there past every event. */
    public static function behind(): bool
    {
        return (int) DB::table('activity_logs')->max('id') > (int) Marks::get('log') || DB::table('hookx_events')->where('sorted', false)->exists();
    }

    /** @return bool whether there is more */
    private static function read(): bool
    {
        $top = (int) DB::table('activity_logs')->max('id');
        $kept = Marks::get('log');
        $wanted = Sender::wanted();
        if ($wanted === []) {
            Marks::put('log', $top);

            return false;
        }
        // From where the oldest address begins: the first time, or what happened before this run would be lost, and also after months without any address, or
        // everything of those months would be read for nobody.
        $first = DB::table('hookx_senders')->where('on', true)->min('from_log') ?? $top;
        $kept = max((int) ($kept ?? $first), (int) $first);
        $at = max(0, (int) $kept - self::OVERLAP);
        $known = array_flip(DB::table('hookx_events')->where('log_id', '>', $at)->pluck('log_id')->all());
        $until = microtime(true) + self::WORK;
        for ($read = 0; $read < self::MOST && microtime(true) < $until; $read += self::CHUNK) {
            $rows = DB::table('activity_logs')->where('id', '>', $at)->where('id', '<=', $top)
                ->where(fn ($query) => $query->where('id', '>', (int) $kept)->orWhere('timestamp', '>', now()->subMinutes(self::LATE)))
                ->when($wanted !== ['*'], fn ($query) => $query->whereIn('event', $wanted))->whereNotIn('event', ActivityLog::DISABLED_EVENTS)
                ->orderBy('id')->limit(self::CHUNK)->get(['id', 'event', 'ip', 'actor_type', 'actor_id', 'api_key_id', 'properties', 'timestamp']);
            self::take($rows->reject(fn (object $row): bool => isset($known[$row->id])));
            if ($rows->count() < self::CHUNK) {
                Marks::put('log', $top);

                return false;
            }
            $at = (int) $rows->last()->id;
            Marks::put('log', $at);
        }

        return true;
    }

    /** @param Collection<int, object> $rows */
    private static function take(Collection $rows): void
    {
        if ($rows->isEmpty()) {
            return;
        }
        $subjects = DB::table('activity_log_subjects')->whereIn('activity_log_id', $rows->pluck('id'))->get()->groupBy('activity_log_id');
        $people = User::query()->whereIn('id', $rows->where('actor_type', 'user')->pluck('actor_id')->merge($subjects->flatten(1)->where('subject_type', 'user')->pluck('subject_id'))->unique())->get()->keyBy('id');
        $servers = self::servers($rows, $subjects);
        $all = [];
        foreach ($rows as $row) {
            $of = $subjects->get($row->id, collect());
            $server = $servers[$row->id] ?? null;
            $actor = $row->actor_type === 'user' ? $people->get($row->actor_id) : null;
            [$about, $ips] = Safe::about($row->event, (array) json_decode((string) $row->properties, true));
            // A person it is about, not the one who did it.
            $user = $people->get($of->firstWhere('subject_type', 'user')->subject_id ?? 0);
            $kept = str_starts_with($row->event, 'admin:user.') ? Cache::get(Ear::AT.$row->id) : null;
            if (is_array($kept)) {
                $about['user'] = $kept;
            } elseif ($user !== null && ! $user->is($actor)) {
                $about['user'] = ['id' => $user->uuid, 'name' => $user->username];
            }
            // Which node, egg, mount: the number the API of the panel knows it by.
            if (str_starts_with($row->event, 'admin:') && ($thing = $of->first(fn (object $one): bool => ! in_array($one->subject_type, ['server', 'user', 'api_key'], true))) !== null) {
                $about['subject'] = ['type' => $thing->subject_type, 'id' => (int) $thing->subject_id];
            }
            $all[] = [
                'uuid' => (string) Str::uuid7(), 'kind' => Str::limit($row->event, 120, ''), 'at' => $row->timestamp, 'log_id' => $row->id, 'server_id' => $server?->id, 'actor_id' => $actor?->id,
                'body' => json_encode(['who' => $actor === null ? null : Ear::who($actor, $row->api_key_id !== null), 'server' => $server === null ? null : Ear::server($server), 'about' => $about], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'ips' => json_encode(array_filter(['ip' => $row->ip]) + $ips), 'sorted' => false,
            ];
        }
        // Two workers never write the same entry twice. Many at once: one by one, a day of entries would keep the worker busy for many minutes.
        foreach (array_chunk($all, 100) as $some) {
            DB::table('hookx_events')->insertOrIgnore($some);
        }
    }

    /** The server an entry is about: named itself, or by its backup, database, address or schedule. @param Collection<int, object> $rows @param Collection<int, Collection<int, object>> $subjects @return array<int, Server> */
    private static function servers(Collection $rows, Collection $subjects): array
    {
        $by = [];
        foreach ($subjects as $id => $of) {
            foreach (['server' => null, 'backup' => 'backups', 'server_database' => 'databases', 'database' => 'databases', 'allocation' => 'allocations', 'schedule' => 'schedules'] as $type => $table) {
                if (($one = $of->firstWhere('subject_type', $type)) !== null) {
                    $by[$id] = $table === null ? (int) $one->subject_id : DB::table($table)->where('id', $one->subject_id)->value('server_id');
                    break;
                }
            }
        }
        foreach ($rows as $row) {
            if (! isset($by[$row->id]) && str_starts_with($row->event, 'admin:server')) {
                $by[$row->id] = Cache::get(Ear::AT.$row->id);
            }
        }
        $servers = Server::query()->whereIn('id', array_unique(array_filter($by)))->get()->keyBy('id');

        return array_filter(array_map(fn (mixed $id): ?Server => $servers->get($id), $by));
    }

    /** @return bool whether there is more */
    private static function sort(): bool
    {
        $events = Happened::query()->where('sorted', false)->orderBy('at')->orderBy('id')->limit(self::MOST)->get();
        if ($events->isEmpty()) {
            return false;
        }
        // Of thousands of servers only those something happened to.
        $senders = Sender::query()->where('on', true)->where(fn ($query) => $query->whereNull('server_id')->orWhereIn('server_id', $events->pluck('server_id')->filter()->unique()->values()))->with(['user', 'server.subusers'])->get()->filter(fn (Sender $sender): bool => $sender->stops() === null);
        $waiting = DB::table('hookx_posts')->whereIn('state', ['waiting', 'busy'])->groupBy('sender_id')->selectRaw('sender_id, count(*) as many')->pluck('many', 'sender_id')->all();
        $count = $senders->mapWithKeys(fn (Sender $sender): array => [$sender->id => ['number' => $sender->number, 'missed' => $sender->missed]])->all();
        $hides = (bool) config('activity.hide_admin_activity');
        $admins = $hides ? array_flip(User::query()->where('root_admin', true)->pluck('id')->all()) : [];
        $posts = $taken = $rest = [];
        $now = now()->format('Y-m-d H:i:s');
        $more = $events->count() === self::MOST;
        foreach ($events as $event) {
            if (count($posts) >= self::POSTS) {
                $more = true;
                break;
            }
            foreach ($senders as $sender) {
                if (! $sender->wants($event->kind, $event->server_id) || ($event->log_id === null ? $event->at->lt($sender->from_at) : $event->log_id <= $sender->from_log)) {
                    continue;
                }
                // The panel can be told not to show owners what administrators did. Then nobody hears of it here either.
                if ($sender->server_id !== null && isset($admins[$event->actor_id]) && $event->actor_id !== $sender->owner_id && ! $sender->server->subusers->contains('user_id', $event->actor_id)) {
                    continue;
                }
                if (($waiting[$sender->id] ?? 0) >= self::WAITING) {
                    $count[$sender->id]['missed']++;

                    continue;
                }
                $waiting[$sender->id] = ($waiting[$sender->id] ?? 0) + 1;
                $posts[] = ['sender_id' => $sender->id, 'event_id' => $event->id, 'number' => ++$count[$sender->id]['number'], 'missed' => $count[$sender->id]['missed'], 'state' => 'waiting', 'made_at' => $now, 'due_at' => $now];
                $count[$sender->id]['missed'] = 0;
                $taken[$event->id] = true;
            }
            isset($taken[$event->id]) || $rest[] = $event->id;
        }
        $passed = (int) Marks::get('log') - self::OVERLAP;
        DB::transaction(static function () use ($posts, $taken, $rest, $senders, $count, $passed): void {
            foreach (array_chunk($posts, 500) as $some) {
                DB::table('hookx_posts')->insert($some);
            }
            foreach (array_chunk(array_keys($taken), 1000) as $some) {
                DB::table('hookx_events')->whereIn('id', $some)->update(['sorted' => true]);
            }
            foreach (array_chunk($rest, 1000) as $some) {
                // Nobody gets these. The last ones stay until they are not read again, or they would be counted twice.
                DB::table('hookx_events')->whereIn('id', $some)->where(fn ($query) => $query->whereNull('log_id')->orWhere('log_id', '<=', $passed))->delete();
                DB::table('hookx_events')->whereIn('id', $some)->update(['sorted' => true]);
            }
            foreach ($senders as $sender) {
                if ($count[$sender->id] !== ['number' => $sender->number, 'missed' => $sender->missed]) {
                    DB::table('hookx_senders')->where('id', $sender->id)->update($count[$sender->id]);
                }
            }
        });

        return $more;
    }

    public function failed(?Throwable $trouble): void
    {
        // The look of the minute begins again where the last one stopped.
    }
}
