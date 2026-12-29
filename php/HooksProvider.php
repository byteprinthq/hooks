<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Events\ActivityLogged;
use Pterodactyl\Events\Extensions\ExtensionDisabled;
use Pterodactyl\Events\Extensions\ExtensionEnabled;
use Pterodactyl\Events\Extensions\ExtensionInstalled;
use Pterodactyl\Events\Extensions\ExtensionRemoved;
use Pterodactyl\Events\Extensions\ExtensionRemoving;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerTransfer;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class HooksProvider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $say = fn (string $key): string => (string) trans("ext-hooks::settings.$key");
        $this->registerPermissions($say('rights'), ['manage' => $say('right_manage')]);
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
            Setting::make('people', 'people', false, ['boolean'])->field('toggle')->label($say('people'))->help($say('people_help')),
            Setting::make('own', 'own', 5, ['integer', 'between:1,50'])->field('number')->label($say('own'))->help($say('own_help')),
            Setting::make('most', 'most', 120, ['integer', 'between:1,600'])->field('number')->label($say('most'))->help($say('most_help')),
            Setting::make('hours', 'hours', 24, ['integer', 'between:1,168'])->field('number')->label($say('hours'))->help($say('hours_help')),
            Setting::make('dead', 'dead', 3, ['integer', 'between:1,30'])->field('number')->label($say('dead'))->help($say('dead_help')),
            Setting::make('days', 'days', 14, ['integer', 'between:1,90'])->field('number')->label($say('days'))->help($say('days_help')),
            Setting::make('http', 'http', false, ['boolean'])->field('toggle')->label($say('http'))->help($say('http_help')),
            Setting::make('ports', 'ports', [])->list(['integer', 'between:1,65535'], 20)->label($say('ports'))->help($say('ports_help')),
            Setting::make('inside', 'inside', [])->list(['string', 'max:200', 'regex:/^(?:\[[0-9A-Fa-f:.]+\]|[A-Za-z0-9.-]+)(?::\d{1,5})?$/'], 20)->label($say('inside'))->help($say('inside_help')),
            Setting::make('nodes', 'nodes', true, ['boolean'])->field('toggle')->label($say('nodes'))->help($say('nodes_help')),
            Setting::make('disk', 'disk', 5, ['integer', 'between:1,50'])->field('number')->label($say('disk'))->help($say('disk_help')),
        ]));
        Along::with($this->id(), fn (User $user, Server $server): array => ['open' => Options::own($server) > 0 && Guard::own($user, $server)]);
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
            $this->registerWebRoutes($this->extensionPath('routes', 'web.php'));
        }
        $this->registerSchedule(function (Schedule $schedule): void {
            $schedule->call(Clock::tick(...))->everyMinute()->when(Clock::waits(...))->name('hooks:clock')->withoutOverlapping(5);
            $schedule->call(Clock::tidy(...))->hourlyAt(17)->when(static fn (): bool => rescue(fn (): bool => DB::table('hookx_events')->exists(), false, false))->name('hooks:tidy')->withoutOverlapping(30);
        });
        $this->listenToServerOperations(Ear::operation(...));

        // By name, so that no model is loaded for a request that has nothing to do with it. Nothing in Ear ever throws.
        Event::listen(ActivityLogged::class, static fn (ActivityLogged $event) => Ear::logged($event));
        Event::listen('eloquent.created: '.Server::class, static fn (Server $server) => Ear::serverMade($server));
        Event::listen('eloquent.updated: '.Server::class, static fn (Server $server) => Ear::serverChanged($server));
        Event::listen('eloquent.deleted: '.Server::class, static fn (Server $server) => Ear::serverGone($server));
        Event::listen('eloquent.updated: '.ServerTransfer::class, static fn (ServerTransfer $transfer) => Ear::transfer($transfer));
        Event::listen('eloquent.deleted: '.User::class, static fn (User $user) => Ear::userGone($user));
        Event::listen('eloquent.created: '.Node::class, static fn (Node $node) => Ear::node($node, 'created'));
        Event::listen('eloquent.updated: '.Node::class, static fn (Node $node) => Ear::nodeChanged($node));
        Event::listen('eloquent.deleted: '.Node::class, static fn (Node $node) => Ear::node($node, 'deleted'));
        foreach (['installed' => ExtensionInstalled::class, 'enabled' => ExtensionEnabled::class, 'disabled' => ExtensionDisabled::class] as $what => $class) {
            Event::listen($class, static function (object $event) use ($what): void {
                // When it is Hooks itself that goes, its files may be gone already.
                $event->manifest->id !== 'hooks' && Ear::extension($what, ['id' => $event->manifest->id, 'name' => $event->manifest->name, 'version' => $event->manifest->version]);
            });
        }
        // When the panel says that Hooks is removed, its files are gone. What clears up is read before.
        Event::listen(static function (ExtensionRemoving $event): void {
            $event->manifest->id === 'hooks' && rescue(static fn () => Well::forget());
        });
        Event::listen(static function (ExtensionRemoved $event): void {
            if ($event->identifier !== 'hooks') {
                Ear::extension('removed', ['id' => $event->identifier]);

                return;
            }
            foreach (['posts', 'events', 'senders', 'marks'] as $table) {
                Schema::dropIfExists("hookx_$table");
            }
            DB::table('migrations')->where('migration', 'like', '%_create_hookx_tables')->delete();
        });
    }
}
