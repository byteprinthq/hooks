<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pterodactyl\Models\ActivityLog;

/**
 * Every event there is. Names without "panel:" are those of the panel's own activity log: somebody did something. "panel:" is what became so, whoever or
 * whatever did it: a person, the application API, another extension. tests/every.php makes each of them happen.
 */
final class Kinds
{
    public const string TEST = 'hooks:test';

    public const array GROUPS = [
        'servers' => [
            'panel:server.created', 'panel:server.installed', 'panel:server.install-failed', 'panel:server.changed', 'panel:server.owner-changed', 'panel:server.suspended',
            'panel:server.unsuspended', 'panel:server.moved', 'panel:server.move-failed', 'panel:server.deleted',
            'server:reinstall', 'server:settings.rename', 'server:settings.description', 'server:startup.edit', 'server:startup.image',
            'server:allocation.create', 'server:allocation.delete', 'server:allocation.notes', 'server:allocation.primary',
            'admin:server.create', 'admin:server.details', 'admin:server.build', 'admin:server.startup', 'admin:server.reinstall', 'admin:server.rebuild', 'admin:server.toggle-install',
            'admin:server.suspend', 'admin:server.unsuspend', 'admin:server.transfer', 'admin:server.mount', 'admin:server.unmount', 'admin:server.delete',
        ],
        'power' => ['server:power.start', 'server:power.stop', 'server:power.restart', 'server:power.kill', 'server:console.command'],
        'backups' => [
            'server:backup.start', 'server:backup.complete', 'server:backup.fail', 'server:backup.download', 'server:backup.lock', 'server:backup.unlock', 'server:backup.restore',
            'server:backup.restore-complete', 'server:backup.restore-failed', 'server:backup.delete', 'admin:server-backup.toggle-lock',
        ],
        'files' => [
            'server:file.read', 'server:file.write', 'server:file.uploaded', 'server:file.create-directory', 'server:file.rename', 'server:file.copy', 'server:file.compress',
            'server:file.decompress', 'server:file.delete', 'server:file.chmod', 'server:file.download', 'server:file.pull',
            'server:sftp.write', 'server:sftp.create', 'server:sftp.create-directory', 'server:sftp.rename', 'server:sftp.delete',
        ],
        'databases' => [
            'server:database.create', 'server:database.rotate-password', 'server:database.delete',
            'admin:server-database.create', 'admin:server-database.rotate-password', 'admin:server-database.delete',
            'admin:database-host.create', 'admin:database-host.update', 'admin:database-host.delete',
        ],
        'schedules' => [
            'server:schedule.create', 'server:schedule.update', 'server:schedule.delete', 'server:schedule.execute', 'server:task.create', 'server:task.update', 'server:task.delete',
        ],
        'people' => [
            'server:subuser.create', 'server:subuser.update', 'server:subuser.delete', 'user:user.create', 'panel:user.deleted',
            'user:account.email-changed', 'user:account.password-changed', 'user:account.avatar-changed', 'user:account.avatar-deleted', 'user:two-factor.create', 'user:two-factor.delete',
            'user:api-key.create', 'user:api-key.delete', 'user:ssh-key.create', 'user:ssh-key.delete',
            'admin:user.create', 'admin:user.update', 'admin:user.disable-2fa', 'admin:user.avatar-changed', 'admin:user.avatar-deleted', 'admin:user.delete',
        ],
        'signin' => [
            'auth:success', 'auth:fail', 'auth:checkpoint', 'auth:token', 'auth:recovery-token', 'auth:reset-password', 'auth:password-reset', 'auth:ip-blocked', 'auth:sftp.fail', 'server:sftp.denied',
        ],
        'nodes' => [
            'panel:node.created', 'panel:node.maintenance-on', 'panel:node.maintenance-off', 'panel:node.deleted',
            'admin:node.create', 'admin:node.update', 'admin:node.delete', 'admin:node.deploy-token', 'admin:node.tags', 'admin:node.deployment-tags',
            'admin:node-allocation.create', 'admin:node-allocation.alias', 'admin:node-allocation.delete', 'admin:node-allocation.delete-block',
            'admin:location.create', 'admin:location.update', 'admin:location.delete',
        ],
        'panel' => [
            'panel:extension.installed', 'panel:extension.enabled', 'panel:extension.disabled', 'panel:extension.removed',
            'admin:api-key.create', 'admin:api-key.update', 'admin:api-key.delete',
            'admin:egg.create', 'admin:egg.update', 'admin:egg.scripts', 'admin:egg.tags', 'admin:egg.import', 'admin:egg.update-import', 'admin:egg.delete',
            'admin:egg-variable.create', 'admin:egg-variable.update', 'admin:egg-variable.reorder', 'admin:egg-variable.delete',
            'admin:mount.create', 'admin:mount.update', 'admin:mount.attach-egg', 'admin:mount.detach-egg', 'admin:mount.attach-node', 'admin:mount.detach-node', 'admin:mount.delete',
            'admin:tag.create', 'admin:tag.update', 'admin:tag.delete',
            'admin:theme.activate', 'admin:theme.settings', 'admin:theme.image', 'admin:theme.image-clear',
        ],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    /**
     * Whether the owner of a server may hear of it: what the panel shows them on the activity page of the server, and what became of the server itself.
     * Its deletion is missing: with the server go its addresses.
     */
    public static function forOwner(string $kind): bool
    {
        if (str_starts_with($kind, 'panel:server.') || str_starts_with($kind, 'admin:server.')) {
            return in_array($kind, self::GROUPS['servers'], true) && ! in_array($kind, ['panel:server.deleted', 'admin:server.delete', 'panel:server.created', 'admin:server.create', 'panel:server.owner-changed'], true);
        }

        return str_starts_with($kind, 'server:') || (self::offered()[$kind]['owner'] ?? false);
    }

    /** What other extensions say they tell. Asked only for a list of events or while sorting, never while something happens. @return array<string, array{by: string, texts: array<string, string>, owner: bool, example: array<string, mixed>}> */
    public static function offered(): array
    {
        return once(function (): array {
            $offers = new Offers;
            rescue(fn () => Event::dispatch('hooks.offers', [$offers]));

            return $offers->all();
        });
    }

    /** Names other extensions wrote into the activity log lately and nobody described. @return list<string> */
    public static function seen(?int $server): array
    {
        $lately = static fn () => DB::table('activity_logs')->where('timestamp', '>', now()->subDays(30));
        $known = [...self::all(), ...ActivityLog::DISABLED_EVENTS, ...array_keys(self::offered())];
        if ($server === null) {
            // All names there ever were come from the index at once; only the few nobody described are looked for in the last month. A busy panel has a million entries.
            $names = array_slice(array_values(array_diff(DB::table('activity_logs')->distinct()->orderBy('event')->pluck('event')->all(), $known)), 0, 500);

            return array_values(array_filter($names, static fn (string $name): bool => $lately()->where('event', $name)->exists()));
        }
        $names = $lately()->where('event', 'like', 'server:%')->whereIn('id', DB::table('activity_log_subjects')->where('subject_type', 'server')->where('subject_id', $server)->select('activity_log_id'))
            ->distinct()->orderBy('event')->limit(500)->pluck('event')->all();

        return array_values(array_diff($names, $known));
    }

    /** The plain sentence about it. */
    public static function sentence(string $kind, string $language): string
    {
        $offer = self::offered()[$kind] ?? null;
        if ($offer !== null) {
            return $offer['texts'][$language] ?? $offer['texts']['en'];
        }
        $texts = trans('ext-hooks::kinds.is', [], $language);

        return is_array($texts) && isset($texts[$kind]) ? $texts[$kind] : $kind;
    }
}
