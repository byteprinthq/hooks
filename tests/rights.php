<?php

// rights.php: who may do what, over real requests, and what happens to an address when its server gets another owner. About a minute.
declare(strict_types=1);

require __DIR__.'/web.php';

use Hooks\Sender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

sweep();
$settings = DB::table('extension_settings')->where('extension', 'hooks')->get();
$log = (int) DB::table('activity_logs')->max('id');
$rows = [];
register_shutdown_function(static function () use ($settings, $log, &$rows): void {
    DB::table('allocations')->whereIn('server_id', $rows)->update(['server_id' => null]);
    DB::table('servers')->whereIn('id', $rows)->delete();
    sweep();
    DB::table('extension_settings')->where('extension', 'hooks')->delete();
    DB::table('extension_settings')->insert($settings->map(fn (object $row): array => (array) $row)->all());
    DB::table('activity_logs')->where('id', '>', $log)->where('event', 'like', 'server:hookxtest%')->delete();
});
clear();
[$admin, $owner, $other, $few, $much] = [person('admin', true), person('owner'), person('other'), person('few'), person('much')];
/** A server that is only a row: no machine is asked. */
$server = static function (User $of): Server {
    $like = (array) DB::table('servers')->orderBy('id')->first();
    $free = DB::table('allocations')->whereNull('server_id')->orderByDesc('port')->value('id');
    unset($like['id']);
    $uuid = (string) Str::uuid();
    $id = DB::table('servers')->insertGetId(['uuid' => $uuid, 'uuidShort' => substr($uuid, 0, 8), 'external_id' => null, 'name' => TEST." of {$of->id}", 'owner_id' => $of->id, 'allocation_id' => $free, 'status' => null] + $like);
    DB::table('allocations')->where('id', $free)->update(['server_id' => $id]);

    return Server::query()->findOrFail($id);
};
[$mine, $theirs] = [$server($owner), $server($other)];
$rows = [$mine->id, $theirs->id];
$help = static fn (User $user, array $may) => DB::table('subusers')->insert(['user_id' => $user->id, 'server_id' => $mine->id, 'permissions' => json_encode(['websocket.connect', ...$may]), 'created_at' => now(), 'updated_at' => now()]);
$help($few, ['control.console']);
$help($much, ['activity.read', 'ext.hooks.manage']);
$web = array_map(fn (User $user): Web => new Web($user), compact('admin', 'owner', 'other', 'few', 'much'));
const A = '/api/admin/extensions/hooks';
$at = static fn (Server $server): string => "/api/client/servers/{$server->uuidShort}/extensions/hooks";
$new = static fn (string $name, array $more = []): array => $more + ['form' => 'json', 'name' => TEST." $name", 'url' => "https://hooks.example.net/ok/$name", 'kinds' => ['*']];
$set = static function (array $values) use ($web): void {
    $web['admin']->must('PATCH', A.'/settings', ['settings' => $values]);
};

// Not allowed at first
$set(['people' => false]);
is('owners have none unless the administrator allows it', 403, $web['owner']->ask('POST', $at($mine).'/senders', $new('no'))[0]);
$set(['people' => true, 'own' => 2]);

[$code, $made] = $web['owner']->ask('POST', $at($mine).'/senders', $new('mine'));
is('then they have', 201, $code);
$id = $made['sender']['id'];
is('the whole address is not shown again', false, str_contains((string) json_encode($web['owner']->must('GET', $at($mine).'/')), '/ok/mine'));
is('nor the key', false, str_contains((string) json_encode($web['owner']->must('GET', $at($mine).'/')), $made['key']));
is('trial', 201, $web['owner']->ask('POST', $at($mine)."/senders/$id/test")[0]);
$post = (int) DB::table('hookx_posts')->where('sender_id', $id)->value('id');

// Everybody against everything
$whole = $web['admin']->must('POST', A.'/senders', $new('whole'))['sender']['id'];
$acts = [
    ['GET', '/', []], ['GET', '/kinds', []], ['GET', '/verify', []], ['GET', "/senders/$id/posts", []], ['GET', "/posts/$post", []], ['POST', '/senders', $new('x')], ['PUT', "/senders/$id", $new('x')],
    ['PUT', "/senders/$id/on", ['on' => false]], ['POST', "/senders/$id/key", ['what' => 'new']], ['POST', "/senders/$id/test", []], ['POST', "/posts/$post/again", []], ['DELETE', "/senders/$id", []],
];
foreach ($acts as [$method, $path, $body]) {
    is("a helper with few rights: $method $path", 403, $web['few']->ask($method, $at($mine).$path, $body)[0]);
    is("a stranger: $method $path", 404, $web['other']->ask($method, $at($mine).$path, $body)[0]);
    is("an owner at the pages of administrators: $method $path", 403, $web['owner']->ask($method, A.$path, $body)[0]);
    is("nobody: $method $path", 401, (new Web)->ask($method, $at($mine).$path, $body)[0]);
}
foreach ([['GET', '/servers'], ['GET', '/others'], ['GET', '/well'], ['GET', '/well/now'], ['PUT', '/well'], ['DELETE', "/others/$id"]] as [$method, $path]) {
    is("only administrators: $method $path", 403, $web['owner']->ask($method, A.$path, ['mode' => 'word'])[0]);
}
// The number of an address of another server, at one's own server
foreach (array_slice($acts, 3) as [$method, $path, $body]) {
    $path === '/senders' || is("an ID of another server: $method $path", 404, $web['other']->ask($method, $at($theirs).$path, $body)[0]);
}
is('an address of the whole panel at a server', 404, $web['owner']->ask('GET', $at($mine)."/senders/$whole/posts")[0]);
is('one of a server among those of the panel', 404, $web['admin']->ask('GET', A."/senders/$id/posts")[0]);
is('nothing of all that changed it', ['on' => 1, 'name' => TEST.' mine'], (array) DB::table('hookx_senders')->where('id', $id)->first(['on', 'name']));
is('a helper who may', 201, $web['much']->ask('POST', $at($mine).'/senders', $new('helper'))[0]);
is('more than allowed', 409, $web['owner']->ask('POST', $at($mine).'/senders', $new('third'))[0]);

// What an owner may not choose
is('an event for administrators', 422, $web['other']->ask('POST', $at($theirs).'/senders', $new('y', ['kinds' => ['admin:user.create']]))[0]);
is('other servers', true, (static function () use ($web, $at, $theirs, $new, $mine): bool {
    [$code, $said] = $web['other']->ask('POST', $at($theirs).'/senders', $new('z', ['servers' => [$mine->id]]));

    return $code === 422 || ($said['sender']['servers'] ?? null) === null;
})());
is('an address inside', 422, $web['other']->ask('POST', $at($theirs).'/senders', ['url' => 'https://inside.example.net/ok/a'] + $new('inside'))[0]);
[$no, $say] = $web['other']->ask('POST', $at($theirs).'/senders', ['url' => 'https://inside.example.net/ok/a'] + $new('inside'));
[$no2, $say2] = $web['other']->ask('POST', $at($theirs).'/senders', ['url' => 'https://nobody.example.net/ok/a'] + $new('inside'));
is('owners do not learn which names exist inside', $say, $say2);

// With a key of the panel nobody makes an address
$key = $web['owner']->must('POST', '/api/client/account/api-keys', ['description' => TEST, 'allowed_ips' => []]);
$bearer = $key['attributes']['identifier'].$key['meta']['secret_token'];
$http = new GuzzleHttp\Client(['http_errors' => false, 'headers' => ['Accept' => 'application/json', 'Authorization' => "Bearer $bearer"]]);
is('a key may read', 200, $http->get('http://localhost'.$at($mine).'/')->getStatusCode());
is('but not make one', 403, $http->post('http://localhost'.$at($mine).'/senders', ['json' => $new('key')])->getStatusCode());

// What an owner hears: only of the own server, and nothing for administrators. First what the helper did above has to be through.
until(fn (): bool => str_contains(implode(' ', array_column(came('/ok/mine'), 'body')), 'server:hooks.create'), 25);
sleep(3);
clear();
$tell = static fn (string $event, ?Server $server, User $by) => ($server === null ? Activity::event($event)->actor($by) : Activity::event($event)->actor($by)->subject($server))->property('name', 'x')->log();
$tell('server:hookxtest.mine', $mine, $owner);
$tell('server:hookxtest.theirs', $theirs, $other);
$tell('admin:hookxtest.secret', $mine, $admin);
$tell('admin:server.suspend', null, $admin);
until(fn (): bool => came('/ok/mine') !== [] && count(came('/ok/whole')) >= 4, 25);
sleep(3);
$kinds = static fn (string $path): array => array_map(fn (array $one): string => $one['heads']['x-hooks-kind'], came($path));
is('the owner hears of the own server only', ['server:hookxtest.mine'], $kinds('/ok/mine'));
is('no address of the person in it', false, str_contains((string) came('/ok/mine')[0]['body'], '"ip"'));
is('the administrator of all', [], array_values(array_diff(['server:hookxtest.mine', 'server:hookxtest.theirs', 'admin:hookxtest.secret', 'admin:server.suspend'], $kinds('/ok/whole'))));

// The IP address of the owner goes to the owner's receiver, but no helper sees it in the history: the panel does not show it to them either
$web['owner']->must('PUT', $at($mine)."/senders/$id", ['ips' => true] + $new('mine'));
clear();
$tell('server:hookxtest.ip', $mine, $owner);
until(fn (): bool => came('/ok/mine') !== [], 20);
is('it goes out', true, str_contains((string) (came('/ok/mine')[0]['body'] ?? ''), '"ip"'));
$last = (int) DB::table('hookx_posts')->where('sender_id', $id)->max('id');
is('the owner sees it, a helper does not', [true, false], array_map(fn (string $who): bool => str_contains((string) $web[$who]->must('GET', $at($mine)."/posts/$last")['body'], '"ip"'), ['owner', 'much']));
// A name that led outside when it was saved: later its history says no more about the network inside than the form did
$notes = [];
foreach (['inside', 'nobody'] as $where) {
    $one = Sender::query()->findOrFail($id);
    $was = $one->secret;
    $one->forceFill(['secret' => ['url' => "https://$where.example.net/ok/x"] + $was, 'rest_until' => null])->save();
    $before = (int) DB::table('hookx_posts')->max('id');
    $tell('server:hookxtest.ip', $mine, $owner);
    until(fn (): bool => DB::table('hookx_posts')->where('id', '>', $before)->where('sender_id', $id)->whereNotNull('note')->exists(), 20);
    $notes[] = DB::table('hookx_posts')->where('id', '>', $before)->where('sender_id', $id)->value('note');
    DB::table('hookx_posts')->where('sender_id', $id)->where('state', 'waiting')->delete();
    $one->forceFill(['secret' => $was, 'rest_until' => null])->save();
}
is('nor which names exist inside', ['unreachable', 'unreachable'], $notes);
until(fn (): bool => DB::table('hookx_posts')->whereIn('state', ['waiting', 'busy'])->doesntExist(), 20);

// The helper loses a right, then the server gets another owner
clear();
DB::table('subusers')->where('user_id', $much->id)->update(['permissions' => json_encode(['websocket.connect', 'ext.hooks.manage'])]);
$tell('server:hookxtest.mine', $mine, $owner);
until(fn (): bool => came('/ok/mine') !== [], 20);
sleep(2);
is('who may not read the activity any more hears nothing', [1, 0], [count(came('/ok/mine')), count(came('/ok/helper'))]);
clear();
$tell('server:hookxtest.mine', $mine, $owner);
$mine->fresh()->forceFill(['owner_id' => $other->id])->save();
$tell('server:hookxtest.mine', $mine, $other);
sleep(8);
is('an owner who loses the server hears nothing more, not even what waited', [], came('/ok/mine'));
is('and cannot look at it', 404, $web['owner']->ask('GET', $at($mine)."/senders/$id/posts")[0]);
is('the new owner does not see the address of the old one', false, str_contains((string) json_encode($web['other']->must('GET', $at($mine).'/')), TEST.' mine'));
is('it is told which server changed hands', true, in_array('panel:server.owner-changed', $kinds('/ok/whole'), true));

// Switched off for everybody
[$code, $made] = $web['other']->ask('POST', $at($mine).'/senders', $new('last'));
is('the new owner has one', 201, $code);
$set(['people' => false]);
clear();
$tell('server:hookxtest.mine', $mine, $other);
until(fn (): bool => came('/ok/whole') !== [], 20);
sleep(2);
is('not allowed any more: nothing is sent', [], came('/ok/last'));

// The administrator sees what owners send, without where exactly, and can take it away
$others = (string) json_encode($web['admin']->must('GET', A.'/others'));
is('what owners send', [true, false], [str_contains($others, TEST.' last'), str_contains($others, '/ok/last')]);
is('taken away', 204, $web['admin']->ask('DELETE', A."/others/{$made['sender']['id']}")[0]);
is('no whole-panel one that way', 404, $web['admin']->ask('DELETE', A."/others/$whole")[0]);

// The server goes
DB::table('servers')->where('id', $mine->id)->delete();
is('its addresses go with it', 0, DB::table('hookx_senders')->where('server_id', $mine->id)->count());

// Every change is in the activity log, and never the address or the key
$lines = DB::table('activity_logs')->where('id', '>', $log)->where('event', 'like', '%:hooks.%')->pluck('properties', 'event');
is('changes are in the activity log', [], array_values(array_diff(['server:hooks.create', 'admin:hooks.create'], $lines->keys()->all())));
is('without address and key', false, str_contains($lines->implode(' '), 'example.net'));
done();
