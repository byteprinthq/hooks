<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Events\ActivityLogged;
use Pterodactyl\Events\Server\OperationCompleted;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerTransfer;
use Pterodactyl\Models\User;
use Throwable;

/**
 * Listens to the panel. It writes one row at most and never throws: whatever goes wrong here, what the person did goes on. The row is part of the same
 * transaction, so what is taken back was never told.
 */
final class Ear
{
    /** Where the server or the account of an entry waits for Gather. */
    public const string AT = 'hookx:at:';

    /** Seconds it waits there: a queue that stood still over a weekend still knows which server it was. */
    private const int KEEP = 604_800;

    /** What the panel wrote into its activity log is read there later: here only a sign that there is something new. */
    public static function logged(ActivityLogged $event): void
    {
        self::softly(static function () use ($event): void {
            if (! Sender::hears($event->model->event)) {
                return;
            }
            // For some acts of administrators the panel does not write down which server or account it was, or it is gone a moment later.
            $about = match (true) {
                str_starts_with($event->model->event, 'admin:server') => request()->route('server'),
                // Of a new account it writes down only the e-mail address.
                $event->model->event === 'admin:user.create' => User::query()->firstWhere('email', $event->model->properties['email'] ?? ''),
                str_starts_with($event->model->event, 'admin:user.') => request()->route('user'),
                default => null,
            };
            $about instanceof Server && Cache::put(self::AT.$event->model->id, $about->id, self::KEEP);
            $about instanceof User && Cache::put(self::AT.$event->model->id, ['id' => $about->uuid, 'name' => $about->username], self::KEEP);
            Gather::soon();
        });
    }

    public static function serverMade(Server $server): void
    {
        self::fact('panel:server.created', $server, []);
    }

    public static function serverGone(Server $server): void
    {
        self::fact('panel:server.deleted', $server, []);
    }

    public static function serverChanged(Server $server): void
    {
        self::softly(static function () use ($server): void {
            if (Sender::wanted() === []) {
                return;
            }
            $changes = $server->getChanges();
            if (array_key_exists('status', $changes)) {
                $was = $server->getPrevious()['status'] ?? null;
                $server->status === Server::STATUS_SUSPENDED && self::fact('panel:server.suspended', $server, []);
                $was === Server::STATUS_SUSPENDED && $server->status !== Server::STATUS_SUSPENDED && self::fact('panel:server.unsuspended', $server, []);
            }
            if (array_key_exists('owner_id', $changes)) {
                self::fact('panel:server.owner-changed', $server, ['old' => self::person((int) ($server->getPrevious()['owner_id'] ?? 0)), 'new' => self::person($server->owner_id)]);
            }
            // The limits with their values, of the rest only that it changed: a startup command may hold a password.
            $fields = array_values(array_diff(array_keys($changes), ['status', 'owner_id', 'updated_at', 'installed_at', 'node_id', 'allocation_id']));
            if ($fields !== []) {
                $told = array_intersect_key($changes, array_flip(['memory', 'swap', 'disk', 'io', 'cpu', 'database_limit', 'allocation_limit', 'backup_limit', 'name']));
                self::fact('panel:server.changed', $server, ['fields' => $fields, 'new' => $told, 'old' => array_intersect_key($server->getPrevious(), $told)]);
            }
        });
    }

    public static function operation(OperationCompleted $event): void
    {
        self::softly(static function () use ($event): void {
            if (! in_array($event->operation, ['install', 'reinstall'], true)) {
                return;
            }
            $kind = $event->successful ? 'panel:server.installed' : 'panel:server.install-failed';
            if (Sender::hears($kind) && ($server = Server::query()->where('uuid', $event->serverUuid)->first()) !== null) {
                self::fact($kind, $server, ['again' => $event->operation === 'reinstall']);
            }
        });
    }

    public static function transfer(ServerTransfer $transfer): void
    {
        if ($transfer->wasChanged('successful') && $transfer->successful !== null) {
            self::fact($transfer->successful ? 'panel:server.moved' : 'panel:server.move-failed', static fn () => $transfer->server, static fn (): array => [
                'from' => Node::query()->whereKey($transfer->old_node)->value('name'), 'to' => Node::query()->whereKey($transfer->new_node)->value('name'),
            ]);
        }
    }

    public static function userGone(User $user): void
    {
        self::fact('panel:user.deleted', null, ['user' => ['id' => $user->uuid, 'name' => $user->username]]);
    }

    public static function node(Node $node, string $what): void
    {
        self::fact("panel:node.$what", null, ['node' => ['id' => $node->id, 'name' => $node->name]]);
    }

    public static function nodeChanged(Node $node): void
    {
        $node->wasChanged('maintenance_mode') && self::node($node, $node->maintenance_mode ? 'maintenance-on' : 'maintenance-off');
    }

    /** @param array<string, mixed> $about */
    public static function extension(string $what, array $about): void
    {
        self::fact("panel:extension.$what", null, $about);
    }

    /**
     * @param Server|(callable(): ?Server)|null $server
     * @param array<string, mixed>|(callable(): array<string, mixed>) $about
     */
    public static function fact(string $kind, Server|callable|null $server, array|callable $about): void
    {
        self::softly(static function () use ($kind, $server, $about): void {
            if (! Sender::hears($kind)) {
                return;
            }
            $server = $server instanceof Server || $server === null ? $server : $server();
            $who = Auth::user();
            Happened::query()->create([
                'uuid' => (string) Str::uuid7(), 'kind' => $kind, 'at' => now(), 'server_id' => $server?->id, 'actor_id' => $who instanceof User ? $who->id : null,
                'body' => ['who' => $who instanceof User ? self::who($who) : null, 'server' => $server === null ? null : self::server($server), 'about' => is_array($about) ? $about : $about()],
                'ips' => $who instanceof User && app()->runningInConsole() === false ? ['ip' => request()->ip()] : null,
            ]);
            Gather::soon();
        });
    }

    /** @return array<string, mixed> */
    public static function who(Model $user, bool $key = false): array
    {
        return ['type' => 'user', 'id' => $user->uuid, 'name' => $user->username, 'admin' => (bool) $user->root_admin, 'key' => $key];
    }

    /** @return array<string, mixed> */
    public static function server(Server $server): array
    {
        return ['id' => $server->uuidShort, 'uuid' => $server->uuid, 'name' => $server->name];
    }

    /** @return array{id: string, name: string}|null */
    private static function person(int $id): ?array
    {
        $user = User::query()->find($id);

        return $user === null ? null : ['id' => $user->uuid, 'name' => $user->username];
    }

    private static function softly(callable $do): void
    {
        try {
            $do();
        } catch (Throwable $trouble) {
            rescue(fn () => report($trouble), null, false);
        }
    }
}
