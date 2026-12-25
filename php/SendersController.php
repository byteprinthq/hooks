<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;

/** The addresses of one server, and without a server those of the whole panel. Every action asks for its own right first. */
final class SendersController
{
    private const int PAGE = 30;

    /** Addresses of the whole panel. */
    public const int MOST = 100;

    /** Days the old key still signs after there is a new one. */
    public const int OLD = 7;

    public function index(Request $request): JsonResponse
    {
        $server = $this->may($request);
        $language = Shape::language($request->user()->language);

        return new JsonResponse([
            'senders' => $this->senders($server)->with(['user', 'server.subusers'])->orderBy('id')->get()->map($this->shown(...)),
            'most' => $this->most($server), 'days' => Options::days(), 'hours' => Options::hours(), 'dead' => Options::dead(), 'http' => Options::http(), 'language' => $language,
            'elsewhere' => $server === null ? Sender::query()->whereNotNull('server_id')->count() : 0,
        ]);
    }

    /** Every event with its sentence and a message as it looked when a test made it happen. */
    public function kinds(Request $request): JsonResponse
    {
        $server = $this->may($request);
        $language = Shape::language($request->query('language', $request->user()->language));
        $examples = (array) json_decode((string) file_get_contents(__DIR__.'/../resources/examples.json'), true);
        $one = static fn (string $kind, string $group, array $example): array => ['kind' => $kind, 'group' => $group, 'sentence' => Kinds::sentence($kind, $language), 'example' => self::example($kind, $example)];
        $all = [];
        foreach (Kinds::GROUPS as $group => $kinds) {
            foreach ($kinds as $kind) {
                if ($server === null || Kinds::forOwner($kind)) {
                    $all[] = $one($kind, $group, $examples[$kind] ?? []);
                }
            }
        }
        foreach (Kinds::offered() as $kind => $offer) {
            if ($server === null || $offer['owner']) {
                $all[] = $one($kind, 'others', ['about' => $offer['example']]);
            }
        }

        return new JsonResponse(['kinds' => $all, 'seen' => Kinds::seen($server?->id)]);
    }

    /** @param array<string, mixed> $example @return array<string, mixed> */
    private static function example(string $kind, array $example): array
    {
        return ['version' => Body::VERSION, 'id' => '0199b1c4-6f0a-7c3e-9d52-3b8e61f0a7d4', 'kind' => $kind, 'time' => '2026-12-25T14:02:10.000Z', 'number' => 1, 'missed' => 0, 'test' => false,
            'who' => $example['who'] ?? null, 'server' => $example['server'] ?? null, 'about' => (object) ($example['about'] ?? []), 'panel' => url('/')];
    }

    public function make(Request $request): JsonResponse
    {
        $server = $this->may($request);
        $form = $request->input('form');
        throw_unless(in_array($form, Sender::FORMS, true), new Refused('form'));
        $shape = Shape::sender($request->all(), $server);
        $address = $this->address($request, $form, $server);
        $key = $form === 'json' ? Str::random(48) : null;
        $sender = Cache::lock('hookx:save:'.($server->id ?? 'panel'), 20)->block(10, function () use ($request, $server, $form, $shape, $address, $key): Sender {
            throw_if($this->senders($server)->count() >= $this->most($server), new Refused('full', 409, ['count' => $this->most($server)]));
            $sender = (new Sender)->forceFill($shape + ['server_id' => $server?->id, 'owner_id' => $server?->owner_id, 'user_id' => $request->user()->id, 'user_name' => $request->user()->username, 'form' => $form,
                'secret' => array_filter(['url' => $address['url'], 'key' => $key]), 'host' => $address['host'], 'on' => true])->fromNow();
            $sender->save();

            return $sender;
        });
        Gather::behind() && Gather::soon();
        $this->log('create', $server, $sender->name);

        return new JsonResponse(['sender' => $this->shown($sender->fresh()), 'key' => $key], 201);
    }

    /** Whoever saves it answers for it from now on: their rights decide what is sent. */
    public function change(Request $request): JsonResponse
    {
        $server = $this->may($request);
        $sender = $this->sender($request, $server);
        $shape = Shape::sender($request->all(), $server);
        // What was not wanted before is not told after the fact.
        if ($shape['kinds'] !== $sender->kinds || $shape['servers'] !== $sender->servers) {
            $sender->fromNow();
        }
        $sender->forceFill($shape + ['user_id' => $request->user()->id, 'user_name' => $request->user()->username]);
        if ($request->filled('url')) {
            $address = $this->address($request, $sender->form, $server);
            $sender->forceFill(['secret' => ['url' => $address['url']] + $sender->secret, 'host' => $address['host'], 'failures' => 0, 'failing_since' => null, 'rest_until' => null]);
        }
        $sender->save();
        $this->log('update', $server, $sender->name);

        return new JsonResponse(['sender' => $this->shown($sender->fresh())]);
    }

    public function turn(Request $request): JsonResponse
    {
        $server = $this->may($request);
        $sender = $this->sender($request, $server);
        $on = $request->input('on') === true;
        if ($on !== $sender->on) {
            $sender->forceFill(['on' => $on, 'stopped' => null, 'failures' => 0, 'failing_since' => null, 'rest_until' => null]);
            $on && $sender->fromNow();
            $sender->save();
            $on || Send::drop($sender->id, 'off');
            $this->log($on ? 'on' : 'off', $server, $sender->name);
        }

        return new JsonResponse(['sender' => $this->shown($sender->fresh())]);
    }

    public function drop(Request $request): JsonResponse
    {
        $server = $this->may($request);
        $sender = $this->sender($request, $server);
        $sender->delete();
        $this->log('delete', $server, $sender->name);

        return new JsonResponse(null, 204);
    }

    /** "new": a new key signs at once and the old one for some days beside it. "end": the old one stops now. */
    public function key(Request $request): JsonResponse
    {
        $server = $this->may($request);
        $sender = $this->sender($request, $server);
        throw_if($sender->form !== 'json', new Refused('form'));
        $key = null;
        if ($request->input('what') === 'end') {
            $sender->forceFill(['secret' => array_diff_key($sender->secret, ['old' => 1]), 'old_until' => null])->save();
        } else {
            // A third key would silence whoever still has the first.
            throw_if(count($sender->keys()) > 1, new Refused('keys', 409));
            $key = Str::random(48);
            $sender->forceFill(['secret' => ['url' => $sender->secret['url'], 'key' => $key, 'old' => $sender->secret['key']], 'old_until' => now()->addDays(self::OLD)])->save();
        }
        $this->log($key === null ? 'key-end' : 'key-new', $server, $sender->name);

        return new JsonResponse(['sender' => $this->shown($sender->fresh()), 'key' => $key]);
    }

    public function test(Request $request): JsonResponse
    {
        $server = $this->may($request);
        $sender = $this->sender($request, $server);
        $event = Happened::query()->create(['uuid' => (string) Str::uuid7(), 'kind' => Kinds::TEST, 'at' => now(), 'server_id' => $server?->id, 'actor_id' => $request->user()->id, 'sorted' => true, 'ips' => null,
            'body' => ['who' => Ear::who($request->user()), 'server' => $server === null ? null : Ear::server($server), 'about' => []]]);
        $post = $this->post($sender, $event->id, ['test' => true]);
        Send::soon();

        return new JsonResponse($post->shown('en'), 201);
    }

    public function posts(Request $request): JsonResponse
    {
        $server = $this->may($request);
        $sender = $this->sender($request, $server);
        $language = Shape::language($request->query('language', $request->user()->language));
        $states = ['sent' => ['sent'], 'failed' => ['failed', 'dropped'], 'waiting' => ['waiting', 'busy']][$request->query('state')] ?? null;
        $posts = Post::query()->with('event')->where('sender_id', $sender->id)->when($states !== null, fn (Builder $query) => $query->whereIn('state', $states))
            ->when($request->integer('before') > 0, fn (Builder $query) => $query->where('id', '<', $request->integer('before')))->orderByDesc('id')->limit(self::PAGE + 1)->get();

        return new JsonResponse(['posts' => $posts->take(self::PAGE)->map(fn (Post $post): array => $post->shown($language))->values(), 'more' => $posts->count() > self::PAGE]);
    }

    /** One message whole: what was sent, and what came back. */
    public function look(Request $request): JsonResponse
    {
        $server = $this->may($request);
        [$sender, $post] = $this->both($request, $server);
        $body = Body::of($sender, $post);
        $shown = (array) json_decode($body);
        // It went out with the IP address of whoever saved the address. In the panel nobody of a server sees that of another person, so not here either.
        if ($server !== null && ! $request->user()->root_admin && $post->event->actor_id !== $request->user()->id && isset($shown['who']->ip)) {
            unset($shown['who']->ip);
        }

        return new JsonResponse($post->shown(Shape::language($request->query('language', $request->user()->language))) + [
            'body' => Body::text($shown, JSON_PRETTY_PRINT), 'headers' => (object) array_diff_key(Body::headers($sender, $post, $body, 0), ['X-Hooks-Signature' => 1, 'X-Hooks-Time' => 1, 'Accept' => 1]),
            'answer' => $post->answer,
        ]);
    }

    /** The same message once more, with the same id: whoever counts ids sees it only once. */
    public function again(Request $request): JsonResponse
    {
        $server = $this->may($request);
        [$sender, $post] = $this->both($request, $server);
        throw_unless(in_array($post->state, ['sent', 'failed', 'dropped'], true), new Refused('waits', 409));
        throw_if(! $post->test && ($why = $sender->stops()) !== null, new Refused("stops_$why", 409));
        $new = $this->post($sender, $post->event_id, ['test' => $post->test, 'number' => $post->number, 'missed' => $post->missed, 'again' => true]);
        DB::table('hookx_senders')->where('id', $sender->id)->update(['rest_until' => null]);
        Send::soon();

        return new JsonResponse($new->shown('en'), 201);
    }

    /** How a receiver checks the signature. The same files tests/verify.sh runs. */
    public function verify(Request $request): JsonResponse
    {
        $this->may($request);

        return new JsonResponse(array_map(static fn (string $file): string => trim((string) file_get_contents(__DIR__."/../docs/verify/$file")), ['php' => 'receive.php', 'node' => 'receive.mjs', 'python' => 'receive.py', 'go' => 'receive.go']));
    }

    /** @param array<string, mixed> $more */
    private function post(Sender $sender, int $event, array $more): Post
    {
        return Post::query()->findOrFail(Post::query()->insertGetId($more + ['sender_id' => $sender->id, 'event_id' => $event, 'number' => 0, 'missed' => 0, 'state' => 'waiting', 'made_at' => now(), 'due_at' => now()]));
    }

    /** @return array{url: string, host: string} */
    private function address(Request $request, string $form, ?Server $server): array
    {
        try {
            return Outside::clean($request->input('url'), $form, $server === null);
        } catch (Refused $no) {
            throw $server !== null && Outside::veiled($no->getMessage()) === 'unreachable' ? new Refused('unreachable') : $no;
        }
    }

    /** @return array<string, mixed> */
    private function shown(Sender $sender): array
    {
        return [
            'id' => $sender->id, 'name' => $sender->name, 'form' => $sender->form, 'host' => $sender->host, 'secure' => str_starts_with($sender->secret['url'], 'https:'), 'language' => $sender->language, 'kinds' => $sender->kinds,
            'servers' => $sender->servers === null ? null : Server::query()->whereIn('id', $sender->servers)->orderBy('name')->get(['id', 'name', 'uuidShort'])->map(fn (Server $one): array => ['id' => $one->id, 'name' => $one->name]),
            'ips' => $sender->ips, 'on' => $sender->on, 'by' => $sender->user_name, 'stops' => $sender->stops(), 'failures' => $sender->failures, 'failing' => $sender->failing_since?->toIso8601ZuluString(),
            'good' => $sender->good_at?->toIso8601ZuluString(), 'old' => $sender->old_until?->isFuture() ? $sender->old_until->toIso8601ZuluString() : null,
            'waiting' => DB::table('hookx_posts')->where('sender_id', $sender->id)->whereIn('state', ['waiting', 'busy'])->count(), 'missed' => $sender->missed,
        ];
    }

    private function most(?Server $server): int
    {
        return $server === null ? self::MOST : Options::own($server);
    }

    /** Those of a former owner are not there for the next one. @return Builder<Sender> */
    private function senders(?Server $server): Builder
    {
        return Sender::query()->where('server_id', $server?->id)->where('owner_id', $server?->owner_id);
    }

    private function sender(Request $request, ?Server $server): Sender
    {
        return $this->senders($server)->with(['user', 'server.subusers'])->findOrFail((int) $request->route('sender'));
    }

    /** @return array{Sender, Post} */
    private function both(Request $request, ?Server $server): array
    {
        $post = Post::query()->with('event')->findOrFail((int) $request->route('post'));

        return [$this->senders($server)->with(['user', 'server.subusers'])->findOrFail($post->sender_id), $post];
    }

    private function log(string $what, ?Server $server, string $name): void
    {
        $log = Activity::event(($server === null ? 'admin' : 'server').":hooks.$what")->property('name', $name);
        ($server === null ? $log : $log->subject($server))->log();
    }

    /** @return Server|null null: the whole panel */
    private function may(Request $request): ?Server
    {
        $server = $request->route('server');
        if (! $server instanceof Server) {
            abort_unless(Guard::whole($request->user()), 403);

            return null;
        }
        abort_unless(Guard::own($request->user(), $server) && Options::own($server) > 0, 403);

        return $server;
    }
}
