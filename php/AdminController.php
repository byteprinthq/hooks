<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;

/** What only administrators have: the health address, and a look at the addresses of all servers. */
final class AdminController
{
    private const int PAGE = 50;

    public function well(Request $request): JsonResponse
    {
        abort_unless(Guard::whole($request->user()), 403);

        return new JsonResponse($this->state());
    }

    public function set(Request $request): JsonResponse
    {
        abort_unless(Guard::whole($request->user()), 403);
        $mode = $request->input('mode');
        throw_unless(in_array($mode, Well::MODES, true), new Refused('mode'));
        $key = Well::set($mode, $request->input('renew') === true);
        Activity::event('admin:hooks.'.($request->input('renew') === true ? 'well-renew' : "well-$mode"))->log();

        return new JsonResponse($this->state() + ['key' => $key]);
    }

    /** What a program with the key would see now. */
    public function look(Request $request): JsonResponse
    {
        abort_unless(Guard::whole($request->user()), 403);

        return new JsonResponse(Well::look());
    }

    /** @return array<string, mixed> */
    private function state(): array
    {
        return ['mode' => Well::state()['mode'], 'up' => url('/extensions/hooks/up'), 'well' => url('/extensions/hooks/health'), 'fresh' => Well::FRESH, 'nodes' => Options::nodes(), 'disk' => Options::disk()];
    }

    /** Servers to pick from. */
    public function servers(Request $request): JsonResponse
    {
        abort_unless(Guard::whole($request->user()), 403);
        $search = trim($request->string('search')->toString());
        $like = '%'.addcslashes($search, '\\%_').'%';

        return new JsonResponse(Server::query()->when($search !== '', fn ($query) => $query->where(fn ($either) => $either->where('name', 'like', $like)->orWhere('uuidShort', 'like', $like)))->orderBy('name')->limit(20)->get(['id', 'name', 'uuidShort'])
            ->map(fn (Server $server): array => ['id' => $server->id, 'name' => $server->name, 'short' => $server->uuidShort]));
    }

    /** What owners send. Without the address itself: only where it leads. */
    public function others(Request $request): JsonResponse
    {
        abort_unless(Guard::whole($request->user()), 403);
        $senders = Sender::query()->whereNotNull('server_id')->with(['user', 'server.subusers'])->orderByDesc('id')->when($request->integer('before') > 0, fn ($query) => $query->where('id', '<', $request->integer('before')))->limit(self::PAGE + 1)->get();

        return new JsonResponse(['senders' => $senders->take(self::PAGE)->map(fn (Sender $sender): array => [
            'id' => $sender->id, 'name' => $sender->name, 'host' => $sender->host, 'by' => $sender->user_name, 'stops' => $sender->stops(), 'failures' => $sender->failures, 'good' => $sender->good_at !== null, 'server' => $sender->server === null ? null : ['id' => $sender->server->uuidShort, 'name' => $sender->server->name],
        ])->values(), 'more' => $senders->count() > self::PAGE]);
    }

    public function dropOther(Request $request): JsonResponse
    {
        abort_unless(Guard::whole($request->user()), 403);
        $sender = Sender::query()->whereNotNull('server_id')->with('server')->findOrFail((int) $request->route('sender'));
        $sender->delete();
        $log = Activity::event('server:hooks.delete')->property('name', $sender->name);
        ($sender->server === null ? $log : $log->subject($sender->server))->log();

        return new JsonResponse(null, 204);
    }
}
