<?php

declare(strict_types=1);

namespace Hooks;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message to one address.
 *
 * @property int $id
 * @property int $sender_id
 * @property int $event_id
 * @property int $number
 * @property int $missed
 * @property bool $test
 * @property bool $again a person sent it once more
 * @property string $state waiting, busy, sent, failed or dropped
 * @property string|null $note
 * @property int|null $code
 * @property int|null $ms
 * @property string|null $answer
 * @property int $tries
 * @property CarbonImmutable $made_at
 * @property CarbonImmutable|null $due_at
 * @property CarbonImmutable|null $busy_at
 * @property CarbonImmutable|null $done_at
 * @property Happened $event
 */
final class Post extends Model
{
    public $timestamps = false;

    protected $table = 'hookx_posts';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['test' => 'boolean', 'again' => 'boolean', 'made_at' => 'immutable_datetime', 'due_at' => 'immutable_datetime', 'busy_at' => 'immutable_datetime', 'done_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Happened, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Happened::class, 'event_id');
    }

    /** @return array<string, mixed> */
    public function shown(string $language): array
    {
        return [
            'id' => $this->id, 'kind' => $this->event->kind, 'sentence' => $this->test ? null : Kinds::sentence($this->event->kind, $language), 'uuid' => $this->event->uuid, 'at' => $this->event->at->toIso8601ZuluString(),
            'server' => $this->event->body['server']['name'] ?? null, 'who' => $this->event->body['who']['name'] ?? null, 'number' => $this->number, 'test' => $this->test, 'again' => $this->again,
            'state' => $this->state, 'note' => $this->note, 'code' => $this->code, 'ms' => $this->ms, 'tries' => $this->tries,
            'made' => $this->made_at->toIso8601ZuluString(), 'due' => $this->due_at?->toIso8601ZuluString(), 'done' => $this->done_at?->toIso8601ZuluString(),
        ];
    }
}
