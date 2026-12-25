<?php

declare(strict_types=1);

namespace Hooks;

use Pterodactyl\Models\Server;

/** The door for other extensions. They come through share/Hooked.php, so that they work without Hooks too. */
final class Hooks
{
    /** @param array<string, mixed> $about */
    public static function tell(string $kind, ?Server $server, array $about): void
    {
        if (preg_match('/^[a-z][a-z0-9-]{1,40}:[a-z][a-z0-9.-]{1,60}$/', $kind) === 1) {
            Ear::fact($kind, $server, static fn (): array => Safe::about($kind, $about)[0]);
        }
    }

    /** Whether any address wants it. For work that is only done to tell it. */
    public static function wanted(string $kind): bool
    {
        return Sender::hears($kind);
    }
}
