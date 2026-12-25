<?php

// every.php: makes every event of php/Kinds.php happen on a real panel with a real Wings and looks for its message at the far side. What arrived is kept as
// the examples of the page: php every.php > /dev/null writes resources/examples.json next to it. Needs tests/up.sh. Takes about four minutes.
declare(strict_types=1);

require __DIR__.'/web.php';

use GuzzleHttp\Client;
use Hooks\Kinds;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use phpseclib3\Crypt\EC;
use phpseclib3\Net\SFTP;
use PragmaRX\Google2FA\Google2FA;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Themes\ThemeRepository;

$made = [];
sweep();
$theme = app(ThemeRepository::class)->active();
$settings = DB::table('extension_settings')->where('extension', 'hooks')->get();
register_shutdown_function(static function () use (&$made, $settings, $theme): void {
    DB::table('extension_settings')->where('extension', 'hooks')->delete();
    DB::table('extension_settings')->insert($settings->map(fn (object $row): array => (array) $row)->all());
    // Also after an error nothing of this test stays.
    sweep();
    foreach (array_reverse($made) as [$table, $id]) {
        rescue(fn () => DB::table($table)->where('id', $id)->delete(), null, false);
    }
    rescue(fn () => Artisan::call('p:theme:activate', ['id' => $theme]), null, false);
    rescue(fn () => Artisan::call('p:extension:remove', ['id' => 'hookstest', '--no-interaction' => true]), null, false);
});

clear();
$admin = person('admin', true);
$boss = new Web($admin);
$A = '/api/admin';
is('an address for everything', 201, $boss->ask('POST', "$A/extensions/hooks/senders", ['form' => 'json', 'name' => TEST, 'url' => 'https://hooks.example.net/ok/every', 'kinds' => ['*'], 'ips' => true])[0]);
// Nothing may stand in the way of a few hundred messages.
$boss->must('PATCH', "$A/extensions/hooks/settings", ['settings' => ['most' => 600, 'people' => true]]);

$node = Node::query()->orderBy('id')->firstOrFail();
$egg = DB::table('eggs')->where('name', 'Test game')->value('id');
$free = static fn (): int => (int) DB::table('allocations')->where('node_id', $node->id)->whereNull('server_id')->orderByDesc('port')->value('id');

// Places, machines and addresses
$location = $boss->must('POST', "$A/locations", ['short' => TEST, 'long' => 'For the test'])['attributes']['id'];
$made[] = ['locations', $location];
$boss->must('PUT', "$A/locations/$location", ['short' => TEST, 'long' => 'Changed']);
$machine = ['name' => TEST, 'location_id' => $location, 'fqdn' => '192.0.2.10', 'scheme' => 'http', 'memory' => 4096, 'memory_overallocate' => 0, 'disk' => 9000, 'disk_overallocate' => 0, 'upload_size' => 100, 'daemon_listen' => 8080, 'daemon_sftp' => 2022];
$other = $boss->must('POST', "$A/nodes", $machine)['attributes']['id'];
$made[] = ['nodes', $other];
// Nobody answers at 192.0.2.10, so the panel saves it and complains.
is('maintenance on', 400, $boss->ask('PUT', "$A/nodes/$other", ['maintenance_mode' => true] + $machine)[0]);
is('maintenance off', 400, $boss->ask('PUT', "$A/nodes/$other", ['maintenance_mode' => false] + $machine)[0]);
// Only a machine that answers can be saved without a complaint: the real one, as it is.
$boss->must('PUT', "$A/nodes/{$node->id}", array_intersect_key($node->getAttributes(), array_flip(['name', 'location_id', 'fqdn', 'scheme', 'memory', 'memory_overallocate', 'disk', 'disk_overallocate', 'upload_size'])) + ['daemon_listen' => $node->daemonListen, 'daemon_sftp' => $node->daemonSFTP, 'daemon_base' => $node->daemonBase, 'behind_proxy' => (bool) $node->behind_proxy, 'public' => (bool) $node->public, 'maintenance_mode' => false]);
$boss->must('POST', "$A/nodes/$other/deploy-token");
$boss->must('POST', "$A/nodes/$other/allocations", ['ip' => ['192.0.2.10'], 'ports' => ['25565-25569']]);
$addresses = DB::table('allocations')->where('node_id', $other)->orderBy('port')->pluck('id')->all();
$boss->must('PUT', "$A/nodes/$other/allocations/{$addresses[0]}", ['alias' => 'play.example.test']);
$boss->must('DELETE', "$A/nodes/$other/allocations/{$addresses[4]}");

// Tags, eggs, mounts
$tag = $boss->must('POST', "$A/tags", ['name' => 'Hooks test', 'slug' => TEST])['attributes']['id'];
$made[] = ['tags', $tag];
$boss->must('PUT', "$A/tags/$tag", ['name' => 'Hooks tests', 'slug' => TEST]);
$boss->must('PUT', "$A/nodes/$other/tags", ['tags' => [TEST]]);
$boss->must('PUT', "$A/nodes/$other/tags", ['tags' => []]);
$boss->must('PUT', "$A/nodes/$other/deployment-tags", ['tags' => [TEST]]);
$boss->must('PUT', "$A/nodes/$other/deployment-tags", ['tags' => []]);
$game = ['name' => TEST, 'description' => 'For the test', 'docker_images' => 'Test|~byteprint-game:1', 'startup' => 'python /game.py', 'config_stop' => 'stop', 'config_startup' => '{"done": "help"}', 'config_logs' => '{}', 'config_files' => '{}'];
$own = $boss->must('POST', "$A/eggs", $game)['attributes']['id'];
$made[] = ['eggs', $own];
$boss->must('PUT', "$A/eggs/$own", ['description' => 'Changed'] + $game);
$boss->must('PUT', "$A/eggs/$own/scripts", ['script_install' => "#!/bin/ash\ntrue"]);
$boss->must('PUT', "$A/eggs/$own/tags", ['tags' => [TEST]]);
$one = ['name' => 'One', 'env_variable' => 'ONE', 'default_value' => 'x', 'rules' => 'nullable|string', 'options' => ['user_viewable']];
$boss->must('POST', "$A/eggs/$own/variables", $one);
$variable = DB::table('egg_variables')->where('egg_id', $own)->value('id');
$boss->must('PUT', "$A/eggs/$own/variables/$variable", ['name' => 'First'] + $one);
$boss->must('PUT', "$A/eggs/$own/variables/reorder", ['order' => [(int) $variable]]);
$boss->must('DELETE', "$A/eggs/$own/variables/$variable");
$sheet = (string) $boss->client->get("$A/eggs/$own/export")->getBody();
if (! str_contains($sheet, 'startup')) {
    $sheet = json_encode(['meta' => ['version' => 'PTDL_v2'], 'name' => TEST.'-in', 'author' => 'hooks@example.test', 'description' => '', 'features' => null, 'docker_images' => ['Test' => '~byteprint-game:1'], 'file_denylist' => [], 'startup' => 'python /game.py',
        'config' => ['files' => '{}', 'startup' => '{"done": "help"}', 'logs' => '{}', 'stop' => 'stop'], 'scripts' => ['installation' => ['script' => 'true', 'container' => 'alpine:3', 'entrypoint' => 'ash']], 'variables' => []]);
}
$file = [['name' => 'import_file', 'contents' => $sheet, 'filename' => 'egg.json', 'headers' => ['Content-Type' => 'application/json']]];
$boss->must('POST', "$A/eggs/import", $file, true);
$in = (int) DB::table('eggs')->max('id');
$made[] = ['eggs', $in];
$boss->must('POST', "$A/eggs/$in/import", $file, true);
$mount = $boss->must('POST', "$A/mounts", ['name' => TEST, 'source' => '/srv/hooks-test', 'target' => '/mnt/shared', 'read_only' => true])['attributes']['id'];
$made[] = ['mounts', $mount];
$boss->must('PUT', "$A/mounts/$mount", ['name' => TEST, 'source' => '/srv/hooks-test', 'target' => '/mnt/shared', 'read_only' => true, 'description' => 'Changed']);
$boss->must('POST', "$A/mounts/$mount/eggs", ['eggs' => [(int) $egg, (int) $own]]);
$boss->must('DELETE', "$A/mounts/$mount/eggs/$own");
$boss->must('POST', "$A/mounts/$mount/nodes", ['nodes' => [(int) $node->id, (int) $other]]);
$boss->must('DELETE', "$A/mounts/$mount/nodes/$other");

// Accounts and keys
$name = TEST.'-made-'.Str::lower(Str::random(5));
$person = ['email' => "$name@example.test", 'username' => $name, 'name_first' => 'Made', 'name_last' => 'Here', 'password' => Str::random(20).'aA1!', 'root_admin' => false];
$id = $boss->must('POST', "$A/users", $person)['attributes']['id'];
$boss->must('PUT', "$A/users/$id", ['name_first' => 'Changed'] + $person);
$picture = static function (): array {
    $image = imagecreatetruecolor(64, 64);
    ob_start();
    imagepng($image);

    return [['name' => 'avatar', 'contents' => (string) ob_get_clean(), 'filename' => 'a.png', 'headers' => ['Content-Type' => 'image/png']]];
};
$boss->must('POST', "$A/users/$id/avatar", $picture(), true);
$boss->must('DELETE', "$A/users/$id/avatar");
DB::table('users')->where('id', $id)->update(['use_totp' => true, 'totp_secret' => encrypt('ABCDEFGHIJKLMNOP')]);
$boss->must('POST', "$A/users/$id/disable-2fa");
$boss->must('DELETE', "$A/users/$id");
$key = $boss->must('POST', "$A/api-keys", ['memo' => TEST, 'r_servers' => 1])['attributes']['identifier'];
$boss->must('PUT', "$A/api-keys/$key", ['memo' => TEST.' changed', 'r_servers' => 1]);
$boss->must('DELETE', "$A/api-keys/$key");

// The database host of the stand: test values that exist only inside it.
$host = ['name' => TEST, 'host' => 'database', 'port' => 3306, 'username' => 'root', 'password' => (string) (getenv('ROOT_WORD') ?: config('database.connections.'.config('database.default').'.password'))];
$host['id'] = $boss->must('POST', "$A/database-hosts", $host)['attributes']['id'];
$made[] = ['database_hosts', $host['id']];
$boss->must('PUT', "$A/database-hosts/{$host['id']}", ['name' => TEST.' changed', 'node_id' => $node->id] + $host);

// A server, truly installed by Wings
$owner = person('owner');
$sheet = ['name' => TEST.' Survival', 'description' => '', 'owner_id' => $owner->id, 'egg_id' => $egg, 'docker_image' => '~byteprint-game:1', 'startup' => 'python /game.py', 'environment' => (object) [], 'memory' => 256, 'swap' => 0, 'disk' => 1000, 'io' => 500, 'threads' => null, 'cpu' => 50,
    'database_limit' => 3, 'allocation_limit' => 4, 'backup_limit' => 4, 'primary_allocation_id' => $free(), 'start_on_completion' => false];
$server = Server::query()->findOrFail($boss->must('POST', "$A/servers", $sheet)['attributes']['id']);
is('Wings installed it', true, until(fn (): bool => $server->fresh()->status === null, 90));
$S = "$A/servers/{$server->id}";
$user = new Web($owner);
$C = "/api/client/servers/{$server->uuidShort}";
$boss->must('PUT', "$S/details", ['name' => TEST.' World', 'owner_id' => $admin->id, 'description' => '']);
$boss->must('PUT', "$S/details", ['name' => TEST.' World', 'owner_id' => $owner->id, 'description' => '']);
// Its owner has an address too, and has to get everything the list offers to owners.
is('an address of the owner', 201, $user->ask('POST', "$C/extensions/hooks/senders", ['form' => 'json', 'name' => TEST.' own', 'url' => 'https://hooks.example.net/ok/own', 'kinds' => ['*']])[0]);
$boss->must('PUT', "$S/details", ['name' => TEST.' World', 'owner_id' => $owner->id, 'description' => 'Changed']);
$boss->must('PUT', "$S/build", ['allocation_id' => $server->allocation_id, 'memory' => 300, 'swap' => 0, 'disk' => 1000, 'io' => 500, 'cpu' => 50, 'threads' => null, 'database_limit' => 3, 'allocation_limit' => 4, 'backup_limit' => 4]);
$boss->must('PUT', "$S/startup", ['startup' => 'python /game.py', 'environment' => (object) [], 'egg_id' => $egg, 'docker_image' => '~byteprint-game:1', 'skip_scripts' => false]);
$boss->must('POST', "$S/mounts", ['mount_id' => $mount]);
$boss->must('DELETE', "$S/mounts/$mount");
$boss->must('POST', "$S/settings/toggle-install");
$boss->must('POST', "$S/settings/toggle-install");
$server->fresh()->status === null || DB::table('servers')->where('id', $server->id)->update(['status' => null]);
$boss->must('POST', "$S/suspension", ['suspended' => true]);
$boss->must('POST', "$S/suspension", ['suspended' => false]);
$boss->must('POST', "$S/rebuild");

// What its owner does
$user->must('POST', "$C/settings/rename", ['name' => TEST.' Realm', 'description' => '']);
$user->must('POST', "$C/settings/rename", ['name' => TEST.' Realm', 'description' => 'With friends']);
$images = DB::table('eggs')->where('id', $egg)->value('docker_images');
DB::table('eggs')->where('id', $egg)->update(['docker_images' => json_encode(['Test' => '~byteprint-game:1', 'Second' => '~byteprint-game:2'])]);
$user->must('PUT', "$C/settings/docker-image", ['docker_image' => '~byteprint-game:2']);
$user->must('PUT', "$C/settings/docker-image", ['docker_image' => '~byteprint-game:1']);
DB::table('eggs')->where('id', $egg)->update(['docker_images' => $images]);
$variable = DB::table('egg_variables')->insertGetId(['egg_id' => $egg, 'name' => 'World size', 'description' => '', 'env_variable' => 'WORLD_SIZE', 'default_value' => '1000', 'user_viewable' => 1, 'user_editable' => 1, 'rules' => 'required|string', 'created_at' => now(), 'updated_at' => now()]);
$made[] = ['egg_variables', $variable];
$user->must('PUT', "$C/startup/variable", ['key' => 'WORLD_SIZE', 'value' => '4000']);
$boss->must('PUT', "$S/build", ['allocation_id' => $server->allocation_id, 'add_allocation_ids' => [$free()], 'memory' => 300, 'swap' => 0, 'disk' => 1000, 'io' => 500, 'cpu' => 50, 'threads' => null, 'database_limit' => 3, 'allocation_limit' => 4, 'backup_limit' => 4]);
$second = (int) DB::table('allocations')->where('server_id', $server->id)->where('id', '!=', $server->allocation_id)->value('id');
$user->must('POST', "$C/network/allocations/$second", ['notes' => 'Map']);
$user->must('POST', "$C/network/allocations/$second/primary");
$user->must('POST', "$C/network/allocations/{$server->allocation_id}/primary");
$user->must('DELETE', "$C/network/allocations/$second");
$user->must('POST', "$C/network/allocations");
$database = $user->must('POST', "$C/databases", ['database' => 'shop', 'remote' => '%'])['attributes']['id'] ?? '';
$user->must('POST', "$C/databases/$database/rotate-password");
$user->must('DELETE', "$C/databases/$database");
$boss->must('POST', "$S/databases", ['database' => 'stats', 'remote' => '%', 'database_host_id' => $host['id']]);
$database = DB::table('databases')->where('server_id', $server->id)->value('id');
$boss->must('POST', "$S/databases/$database/rotate-password");
$boss->must('DELETE', "$S/databases/$database");
$guest = TEST.'-guest-'.Str::lower(Str::random(5));
$user->must('POST', "$C/users", ['email' => "$guest@example.test", 'permissions' => ['control.console']]);
$guest = User::query()->where('email', "$guest@example.test")->firstOrFail();
DB::table('users')->where('id', $guest->id)->update(['username' => TEST.'-guest-'.$guest->id]);
$user->must('POST', "$C/users/{$guest->uuid}", ['permissions' => ['control.console', 'control.start']]);
$user->must('DELETE', "$C/users/{$guest->uuid}");

// Files, over the page and over SFTP
$user->must('POST', "$C/files/create-folder", ['root' => '/', 'name' => 'world']);
$user->client->post("$C/files/write?file=".urlencode('/world/notes.txt'), ['body' => 'hello', 'headers' => ['Content-Type' => 'text/plain', 'X-XSRF-TOKEN' => urldecode((string) $user->client->getConfig('cookies')->getCookieByName('XSRF-TOKEN')?->getValue())]]);
$user->must('GET', "$C/files/contents", ['file' => '/world/notes.txt']);
$user->must('GET', "$C/files/download", ['file' => '/world/notes.txt']);
$user->must('POST', "$C/files/copy", ['location' => '/world/notes.txt']);
$user->must('PUT', "$C/files/rename", ['root' => '/world', 'files' => [['from' => 'notes.txt', 'to' => 'plan.txt']]]);
$user->must('POST', "$C/files/chmod", ['root' => '/world', 'files' => [['file' => 'plan.txt', 'mode' => '644']]]);
$packed = $user->must('POST', "$C/files/compress", ['root' => '/world', 'files' => ['plan.txt']])['attributes']['name'] ?? '';
$user->must('POST', "$C/files/decompress", ['root' => '/world', 'file' => $packed]);
$user->must('POST', "$C/files/delete", ['root' => '/world', 'files' => [$packed]]);
$user->must('POST', "$C/files/pull", ['url' => 'http://hooks.example.net/ok/file.jar?key=abc', 'directory' => '/world', 'filename' => 'file.jar', 'foreground' => true]);
$upload = $user->must('GET', "$C/files/upload")['attributes']['url'] ?? '';
(new Client(['http_errors' => false]))->post($upload.'&directory='.urlencode('/world'), ['multipart' => [['name' => 'files', 'contents' => 'data', 'filename' => 'up.txt']]]);
$sftp = new SFTP('localhost', (int) $node->daemonSFTP);
is('SFTP lets the owner in', true, $sftp->login("{$owner->username}.{$server->uuidShort}", $words[$owner->id]));
$sftp->put('over.txt', 'over sftp');
$sftp->put('over.txt', 'over sftp again');
$sftp->mkdir('folder');
$sftp->rename('over.txt', 'moved.txt');
$sftp->delete('moved.txt', false);
unset($sftp);
is('a wrong password at SFTP', 403, wings($node, 'POST', '/sftp/auth', ['type' => 'password', 'username' => "{$owner->username}.{$server->uuidShort}", 'password' => 'wrong', 'ip' => '192.0.2.77', 'session_id' => 'a', 'client_version' => 'b']));
$stranger = person('stranger');
is('SFTP without the right', 403, wings($node, 'POST', '/sftp/auth', ['type' => 'password', 'username' => "{$stranger->username}.{$server->uuidShort}", 'password' => $words[$stranger->id], 'ip' => '192.0.2.77', 'session_id' => 'a', 'client_version' => 'b']));

// Power, console and backups
$runs = fn (string $state): bool => until(fn (): bool => ($user->ask('GET', "$C/resources")[1]['attributes']['current_state'] ?? '') === $state, 40);
$user->must('POST', "$C/power", ['signal' => 'start']);
is('it runs', true, $runs('running'));
$plan = ['name' => 'Nightly', 'is_active' => true, 'minute' => '0', 'hour' => '4', 'day_of_month' => '*', 'month' => '*', 'day_of_week' => '*', 'only_when_online' => false];
$schedule = $user->must('POST', "$C/schedules", $plan)['attributes']['id'];
$user->must('POST', "$C/schedules/$schedule", ['name' => 'Every night'] + $plan);
$task = $user->must('POST', "$C/schedules/$schedule/tasks", ['action' => 'command', 'payload' => 'say hello', 'time_offset' => 0])['attributes']['id'];
$user->must('POST', "$C/schedules/$schedule/tasks/$task", ['action' => 'command', 'payload' => 'say good night', 'time_offset' => 0]);
$user->must('POST', "$C/schedules/$schedule/execute");
sleep(1);
$user->must('DELETE', "$C/schedules/$schedule/tasks/$task");
$user->must('DELETE', "$C/schedules/$schedule");
$user->must('POST', "$C/command", ['command' => 'op somebody secret-word']);
$user->must('POST', "$C/power", ['signal' => 'restart']);
sleep(3);
is('it runs again', true, $runs('running'));
$user->must('POST', "$C/power", ['signal' => 'stop']);
$runs('offline');
$user->must('POST', "$C/power", ['signal' => 'start']);
$runs('running');
$user->must('POST', "$C/power", ['signal' => 'kill']);
is('it is off', true, $runs('offline'));
$backup = $user->must('POST', "$C/backups", ['name' => 'Before the update'])['attributes']['uuid'];
is('Wings made the backup', true, until(fn (): bool => DB::table('backups')->where('uuid', $backup)->value('completed_at') !== null, 60));
$user->must('GET', "$C/backups/$backup/download");
$user->must('POST', "$C/backups/$backup/lock");
$user->must('POST', "$C/backups/$backup/lock");
$boss->must('POST', "$S/backups/$backup/toggle");
$boss->must('POST', "$S/backups/$backup/toggle");
$user->must('POST', "$C/backups/$backup/restore", ['truncate' => false]);
is('Wings put it back', true, until(fn (): bool => $server->fresh()->status === null, 60));
$user->must('POST', "$C/backups/$backup/restore", ['truncate' => false]);
is('a machine says it could not', 204, wings($node, 'POST', "/backups/$backup/restore", ['successful' => false]));
until(fn (): bool => $server->fresh()->status === null, 30);
sleep(3);
$user->must('DELETE', "$C/backups/$backup");
$broken = (string) Str::uuid();
DB::table('backups')->insert(['server_id' => $server->id, 'uuid' => $broken, 'name' => 'Too big', 'ignored_files' => '[]', 'disk' => 'wings', 'is_successful' => 0, 'is_locked' => 0, 'bytes' => 0, 'created_at' => now(), 'updated_at' => now()]);
is('a machine says a backup failed', 204, wings($node, 'POST', "/backups/$broken", ['checksum' => null, 'checksum_type' => null, 'size' => 0, 'successful' => false, 'parts' => null]));

// Installing once more, and one that fails
$user->must('POST', "$C/settings/reinstall");
is('installed again', true, until(fn (): bool => $server->fresh()->status === null, 90));
$boss->must('POST', "$S/reinstall");
is('installed again by an administrator', true, until(fn (): bool => $server->fresh()->status === null, 90));
$boss->must('POST', "$S/reinstall");
is('a machine says it could not install', 204, wings($node, 'POST', "/servers/{$server->uuid}/install", ['successful' => false, 'reinstall' => true]));
sleep(6);
DB::table('servers')->where('id', $server->id)->update(['status' => null]);

// Wings may still be busy with the installation from before, and says so.
$move = static function () use ($boss, $S, $other, $addresses): void {
    is('it may go to the other machine', true, until(fn (): bool => $boss->ask('POST', "$S/transfer", ['node_id' => $other, 'allocation_id' => $addresses[1]])[0] < 300, 60));
};

// To another machine: the first one fails for real, because nobody is there; of the second the new machine says that it went well
$move();
$left = until(fn (): bool => DB::table('server_transfers')->where('server_id', $server->id)->whereNull('successful')->doesntExist(), 45);
$left || is('the old machine says it could not', 204, wings($node, 'POST', "/servers/{$server->uuid}/transfer/failure"));
$move();
is('the new machine has it', 204, wings(Node::query()->findOrFail($other), 'POST', "/servers/{$server->uuid}/transfer/success"));
DB::table('servers')->where('id', $server->id)->update(['node_id' => $node->id, 'allocation_id' => $server->allocation_id]);
DB::table('allocations')->where('id', $addresses[1])->update(['server_id' => null]);
DB::table('allocations')->where('id', $server->allocation_id)->update(['server_id' => $server->id]);

// One's own account
$user->must('PUT', '/api/client/account/email', ['email' => TEST.'-new-'.Str::lower(Str::random(5)).'@example.test', 'password' => $words[$owner->id]]);
$user->must('POST', '/api/client/account/avatar', $picture(), true);
$user->must('DELETE', '/api/client/account/avatar');
$key = $user->must('POST', '/api/client/account/api-keys', ['description' => TEST, 'allowed_ips' => ['192.0.2.55']]);
is('a key from the wrong address', 403, (new Client(['http_errors' => false]))->get('http://localhost/api/client', ['headers' => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$key['attributes']['identifier'].$key['meta']['secret_token']]])->getStatusCode());
$user->must('DELETE', "/api/client/account/api-keys/{$key['attributes']['identifier']}");
$user->must('POST', '/api/client/account/ssh-keys', ['name' => TEST, 'public_key' => EC::createKey('Ed25519')->getPublicKey()->toString('OpenSSH')]);
$user->must('POST', '/api/client/account/ssh-keys/remove', ['fingerprint' => DB::table('user_ssh_keys')->where('user_id', $owner->id)->value('fingerprint')]);
$secret = $user->must('GET', '/api/client/account/two-factor')['data']['secret'] ?? '';
$codes = new Google2FA;
$tokens = $user->must('POST', '/api/client/account/two-factor', ['code' => $codes->getCurrentOtp($secret), 'password' => $words[$owner->id]])['attributes']['tokens'] ?? [''];
foreach (['authentication_code' => fn (): string => $codes->getCurrentOtp($secret), 'recovery_token' => fn (): string => $tokens[0]] as $how => $code) {
    DB::table('users')->where('id', $owner->id)->update(['totp_authenticated_at' => null]);
    $web = new Web;
    $first = $web->must('POST', '/auth/login', ['user' => $owner->username, 'password' => $words[$owner->id]]);
    $web->must('POST', '/auth/login/checkpoint', ['confirmation_token' => $first['data']['confirmation_token'] ?? '', $how => $code()]);
}
$user->must('POST', '/api/client/account/two-factor/disable', ['password' => $words[$owner->id]]);
is('a wrong password', true, (new Web)->ask('POST', '/auth/login', ['user' => $owner->username, 'password' => 'my other secret-word'])[0] >= 400);
$web = new Web;
$mail = (string) DB::table('users')->where('id', $owner->id)->value('email');
// Two of these a minute, and every sign-in counts.
sleep(61);
$web->must('POST', '/auth/password', ['email' => $mail]);
$new = Str::random(20).'aA1!';
$web->must('POST', '/auth/password/reset', ['token' => Password::broker()->createToken($owner->fresh()), 'email' => $mail, 'password' => $new, 'password_confirmation' => $new]);
$words[$owner->id] = $new;
$user = new Web($owner);
$user->must('PUT', '/api/client/account/password', ['current_password' => $new, 'password' => $new.'x', 'password_confirmation' => $new.'x']);

// Extensions and themes: a theme made by the panel itself
Artisan::call('p:extension:make', ['id' => 'hookstest', '--theme' => true, '--css-only' => true, '--out' => '/tmp/hookx-theme', '--force' => true]);
@mkdir('/tmp/hookx-theme/hookstest/dist');
file_put_contents('/tmp/hookx-theme/hookstest/dist/theme.css', ':root{}');
is('installed', 0, Artisan::call('p:extension:install', ['path' => '/tmp/hookx-theme/hookstest', '--replace' => true]));
is('switched on', 0, Artisan::call('p:extension:enable', ['id' => 'hookstest']));
$boss->must('POST', "$A/themes/hookstest/activate");
$settings = json_decode((string) file_get_contents('/tmp/hookx-theme/hookstest/extension.json'), true)['theme']['settings'] ?? [];
$values = array_filter(array_map(fn (array $one): mixed => $one['default'] ?? null, $settings), fn (mixed $one): bool => $one !== null);
$boss->must('PATCH', "$A/themes/hookstest/settings", ['settings' => $values]);
$image = array_key_first(array_filter($settings, fn (array $one): bool => $one['type'] === 'image'));
$art = $picture();
$art[0]['name'] = 'file';
$boss->must('POST', "$A/themes/hookstest/settings/$image/image", $art, true);
$boss->must('DELETE', "$A/themes/hookstest/settings/$image/image");
Artisan::call('p:theme:reset');
is('switched off', 0, Artisan::call('p:extension:disable', ['id' => 'hookstest']));
is('removed', 0, Artisan::call('p:extension:remove', ['id' => 'hookstest', '--no-interaction' => true]));

// And away with everything
$boss->must('DELETE', $S);
$boss->must('DELETE', "$A/database-hosts/{$host['id']}");
$boss->must('DELETE', "$A/mounts/$mount");
$boss->must('DELETE', "$A/eggs/$own");
$boss->must('DELETE', "$A/eggs/$in");
$boss->must('DELETE', "$A/tags/$tag");
$boss->must('POST', "$A/nodes/$other/allocations", ['ip' => ['192.0.2.11'], 'ports' => ['25565']]);
$boss->must('DELETE', "$A/nodes/$other/allocations/block", ['ip' => '192.0.2.11']);
DB::table('allocations')->where('node_id', $other)->delete();
$boss->must('DELETE', "$A/nodes/$other");
$boss->must('DELETE', "$A/locations/$location");

// What came, compared with the list. Machines hand in what happened over SFTP once a minute.
$all = Kinds::all();
$got = fn (): array => collect(came('/ok/every'))->map(fn (array $one): array => json_decode($one['body'], true))->groupBy('kind')->all();
until(fn (): bool => array_diff($all, array_keys($got())) === [], 150);
$got = $got();
foreach ($all as $kind) {
    is("$kind arrives", true, isset($got[$kind]));
}
$own = array_values(array_unique(array_map(fn (array $one): string => json_decode($one['body'], true)['kind'], came('/ok/own'))));
is('the owner gets every event the list offers to owners', [], array_values(array_diff(array_filter($all, Kinds::forOwner(...)), $own)));
is('and none of the others', [], array_values(array_filter(array_intersect($own, $all), fn (string $kind): bool => ! Kinds::forOwner($kind))));
foreach (['admin:user.create', 'admin:user.update', 'admin:user.disable-2fa', 'admin:user.delete'] as $kind) {
    is("$kind says whose account it is", true, isset($got[$kind]) && $got[$kind]->contains(fn (array $body): bool => isset($body['about']['user']['name'])));
}
$bodies = implode("\n", array_column(came('/ok/every'), 'body'));
foreach (['a password' => 'secret-word', 'a new password' => $new, 'a mail address' => '@example.test', 'the key of a web address' => 'key=abc', 'the whole console command' => 'somebody'] as $what => $word) {
    is("no message has $what in it", false, str_contains($bodies, $word));
}
is('nothing else came that nobody described', [], array_values(array_diff(array_keys($got), $all, ['hooks:test'], array_filter(array_keys($got), fn (string $kind): bool => str_contains($kind, ':hooks.')))));

$examples = [];
foreach ($got as $kind => $some) {
    if (in_array($kind, $all, true)) {
        $one = $some->sortByDesc(fn (array $body): int => count($body['about']))->first();
        unset($one['about']['ip'], $one['about']['address'], $one['who']['ip']);
        $examples[$kind] = array_filter(['who' => $one['who'], 'server' => $one['server'], 'about' => $one['about']]);
    }
}
ksort($examples);
$tidy = str_replace(['hookstest', 'Hookstest', '~byteprint-game', 'hooks.example.net', '"Real"', TEST.' ', $admin->username, $owner->username, $guest->uuid, $server->uuid, $server->uuidShort, $admin->uuid, $owner->uuid], ['aurora', 'Aurora', 'ghcr.io/example/game', 'files.example.com', '"Node 1"', '', 'alex', 'sam', '5d2c0a4e-3f0b-4b57-9a62-1f8f4b7f2f10', 'c3a1f0d2-8b1e-4d7f-9e35-6a2b7c4d8e90', 'c3a1f0d2', '7f3b2c19-4d5e-4f60-8a71-b2c3d4e5f601', '9a8b7c6d-5e4f-4a3b-8c2d-1e0f9a8b7c6d'], (string) json_encode($examples, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
file_put_contents('/tmp/hookx-examples.json', preg_replace('/'.TEST.'[a-z0-9-]*/', 'example', $tidy)."\n");
done();
