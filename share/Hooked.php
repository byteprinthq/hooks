<?php

// Copied from ext/hooks/share, the same file in every extension that has it: change it there, not here.

declare(strict_types=1);

namespace __NAMESPACE__;

use Illuminate\Support\Facades\Event;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionRepository;
use Throwable;

/** Tells the extension Hooks that something happened. Without Hooks, or if Hooks fails, everything goes on as if this were not here. */
final class Hooked
{
    /** In boot() of the provider. $offer gets a \Hooks\Offers; it is called only for the list of events and in the queue. */
    public static function offer(callable $offer): void
    {
        Event::listen('hooks.offers', static function (object $offers) use ($offer): void {
            $offer($offers);
        });
    }

    /**
     * Right where it happens, also inside a transaction: when that is taken back, nothing was told.
     *
     * @param string $kind "<your id>:<name>", for example "shop:order.paid"
     * @param array<string, mixed> $about never a password, a key, a mail address or an IP address
     */
    public static function tell(string $kind, ?Server $server = null, array $about = []): void
    {
        try {
            if (class_exists(\Hooks\Hooks::class) && app(ExtensionRepository::class)->enabled()->has('hooks')) {
                \Hooks\Hooks::tell($kind, $server, $about);
            }
        } catch (Throwable $trouble) {
            report($trouble);
        }
    }
}
