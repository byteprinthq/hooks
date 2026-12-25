<?php

declare(strict_types=1);

namespace Hooks;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Who may do what. The panel lets every person of a server through to the routes of an extension. */
final class Guard
{
    /** Addresses of the whole panel hear what the activity page of the administrators shows, and more. */
    public static function whole(User $user): bool
    {
        return (bool) $user->root_admin;
    }

    /** The messages tell what the activity page of a server tells, so whoever has an address there must be allowed to read that. */
    public static function own(User $user, Server $server): bool
    {
        return $user->can('ext.hooks.manage', $server) && $user->can('activity.read', $server);
    }
}
