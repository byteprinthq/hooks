<?php

declare(strict_types=1);

namespace Hooks;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * What happened, once.
 *
 * @property int $id
 * @property string $uuid
 * @property string $kind
 * @property CarbonImmutable $at
 * @property int|null $log_id
 * @property int|null $server_id
 * @property int|null $actor_id
 * @property array{who: array<string, mixed>|null, server: array<string, mixed>|null, about: array<string, mixed>} $body
 * @property array<string, mixed>|null $ips
 * @property bool $sorted
 */
final class Happened extends Model
{
    public $timestamps = false;

    protected $table = 'hookx_events';

    protected $guarded = [];

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return ['at' => 'immutable_datetime', 'body' => 'array', 'ips' => 'array', 'sorted' => 'boolean'];
    }
}
