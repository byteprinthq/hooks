<?php

declare(strict_types=1);

namespace Hooks;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * An address that gets messages.
 *
 * @property int $id
 * @property int|null $server_id null: the whole panel
 * @property int|null $owner_id
 * @property int|null $user_id
 * @property string $user_name
 * @property string $name
 * @property string $form json or zrzur
 * @property string $language
 * @property array{url: string, key?: string, old?: string}|null $secret
 * @property string $host
 * @property list<string> $kinds names, or only "*"
 * @property list<int>|null $servers
 * @property bool $ips
 * @property bool $on
 * @property string|null $stopped
 * @property CarbonImmutable|null $old_until
 * @property int $failures
 * @property CarbonImmutable|null $failing_since
 * @property CarbonImmutable|null $rest_until
 * @property CarbonImmutable|null $good_at
 * @property int $number
 * @property int $missed
 * @property int $from_log
 * @property CarbonImmutable $from_at
 * @property Server|null $server
 * @property User|null $user
 */
final class Sender extends Model
{
    public const array FORMS = ['json', 'zrzur'];

    private const string WANTED = 'hookx:wanted';

    protected $table = 'hookx_senders';

    protected $guarded = [];

    protected $hidden = ['secret'];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted:array', 'kinds' => 'array', 'servers' => 'array', 'ips' => 'boolean', 'on' => 'boolean', 'old_until' => 'immutable_datetime', 'failing_since' => 'immutable_datetime',
            'rest_until' => 'immutable_datetime', 'good_at' => 'immutable_datetime', 'from_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        self::saved(static fn () => self::changed());
        self::deleted(static fn () => self::changed());
    }

    /** @return BelongsTo<Server, $this> */
    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Why nothing is sent there; null when all is well. Asked when a message is made and again when it goes out. */
    public function stops(): ?string
    {
        if ($this->server_id !== null && ($this->server === null || $this->server->owner_id !== $this->owner_id)) {
            return 'owner';
        }
        if (! $this->on) {
            return $this->stopped ?? 'off';
        }
        if ($this->user === null) {
            return 'person';
        }
        if ($this->server_id === null) {
            return Guard::whole($this->user) ? null : 'access';
        }
        if (Options::own($this->server) === 0) {
            return 'closed';
        }

        return Guard::own($this->user, $this->server) ? null : 'access';
    }

    public function wants(string $kind, ?int $server): bool
    {
        if ($this->kinds !== ['*'] && ! in_array($kind, $this->kinds, true)) {
            return false;
        }
        if ($this->server_id !== null) {
            return $this->server_id === $server && Kinds::forOwner($kind);
        }

        return $this->servers === null || in_array($server, $this->servers, true);
    }

    /** One key, or the new and the old one while they are being changed. @return list<string> */
    public function keys(): array
    {
        $keys = [$this->secret['key'] ?? ''];
        if (isset($this->secret['old']) && $this->old_until?->isFuture()) {
            $keys[] = $this->secret['old'];
        }

        return array_values(array_filter($keys));
    }

    /** From now on, and nothing of before. */
    public function fromNow(): self
    {
        return $this->forceFill(['from_log' => (int) DB::table('activity_logs')->max('id'), 'from_at' => now()]);
    }

    /** The kinds anybody wants, or "*". Without an address there is nothing here, and nothing else of Hooks runs. @return list<string> */
    public static function wanted(): array
    {
        $kept = rescue(fn (): mixed => Cache::get(self::WANTED), null, false);
        if (is_array($kept)) {
            return $kept;
        }
        $all = [];
        foreach (DB::table('hookx_senders')->where('on', true)->pluck('kinds') as $kinds) {
            $all += array_flip(json_decode((string) $kinds, true) ?: []);
        }
        $all = isset($all['*']) ? ['*'] : array_map(strval(...), array_keys($all));
        rescue(fn () => Cache::put(self::WANTED, $all, 3600), null, false);

        return $all;
    }

    public static function hears(string $kind): bool
    {
        $wanted = self::wanted();

        return $wanted === ['*'] || in_array($kind, $wanted, true);
    }

    public static function changed(): void
    {
        rescue(fn () => Cache::forget(self::WANTED), null, false);
        // Also when the change is part of something larger that only counts at its end.
        DB::afterCommit(static fn () => rescue(fn () => Cache::forget(self::WANTED), null, false));
    }
}
