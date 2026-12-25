<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Support\Facades\DB;

/** Every minute, and only while there is an address or the health address is on. */
final class Clock
{
    /** Finished messages kept of one address, however new they are. */
    public const int KEEP = 2000;

    public static function waits(): bool
    {
        return rescue(static fn (): bool => Sender::wanted() !== [] || Well::on(), false, false);
    }

    public static function tick(): void
    {
        if (Well::on()) {
            Marks::put('tick', time());
            Beat::dispatch();
        }
        if (Sender::wanted() === []) {
            return;
        }
        if (Gather::behind()) {
            Gather::soon(0);
        }
        Send::lost();
        Send::due()->exists() && Send::soon();
    }

    /** Every hour: what is too old or too much. */
    public static function tidy(): void
    {
        Options::read();
        $old = now()->subDays(Options::days());
        while (DB::table('hookx_posts')->whereIn('state', ['sent', 'failed', 'dropped'])->where('done_at', '<', $old)->limit(5000)->delete() === 5000) {
        }
        foreach (DB::table('hookx_posts')->groupBy('sender_id')->havingRaw('count(*) > ?', [self::KEEP])->pluck('sender_id') as $id) {
            $last = DB::table('hookx_posts')->where('sender_id', $id)->whereIn('state', ['sent', 'failed', 'dropped'])->orderByDesc('id')->skip(self::KEEP)->value('id');
            $last !== null && DB::table('hookx_posts')->where('sender_id', $id)->whereIn('state', ['sent', 'failed', 'dropped'])->where('id', '<=', $last)->delete();
        }
        DB::table('hookx_events')->where('sorted', true)->where('at', '<', now()->subHour())->whereNotExists(fn ($query) => $query->selectRaw('1')->from('hookx_posts')->whereColumn('hookx_posts.event_id', 'hookx_events.id'))->delete();
        DB::table('hookx_senders')->where('old_until', '<', now())->pluck('id')->each(static function (int $id): void {
            $sender = Sender::query()->find($id);
            $sender?->forceFill(['secret' => array_diff_key($sender->secret, ['old' => 1]), 'old_until' => null])->save();
        });
    }
}
