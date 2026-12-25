<?php

// units.php: what may leave the panel, where it may go, the signature, and the words. Changes nothing.
declare(strict_types=1);

require __DIR__.'/web.php';

use Hooks\Body;
use Hooks\Kinds;
use Hooks\Offers;
use Hooks\Outside;
use Hooks\Refused;
use Hooks\Safe;

$refused = static function (callable $do): string {
    try {
        $do();
    } catch (Refused $no) {
        return $no->getMessage();
    }

    return 'taken';
};

// Closed ranges, in every coat
foreach (['127.0.0.1', '127.255.255.254', '0.0.0.0', '10.0.0.1', '100.64.0.1', '169.254.169.254', '172.16.0.1', '172.31.255.255', '192.168.1.1', '192.0.0.1', '192.0.2.1', '198.18.0.1', '198.51.100.7', '203.0.113.9', '224.0.0.1', '255.255.255.255', '168.63.129.16',
    '::', '::1', 'fe80::1', 'fc00::1', 'fd12::1', 'ff02::1', '::ffff:127.0.0.1', '::ffff:10.0.0.1', '::127.0.0.1', '64:ff9b::7f00:1', '64:ff9b:1::1', '2001::1', '2001:db8::1', '2002:7f00:1::1', '3fff::1', '5f00::1', 'fd00:ec2::254', 'nonsense', ''] as $ip) {
    is("closed: $ip", false, Outside::open($ip));
}
foreach (['1.1.1.1', '8.8.8.8', '11.77.43.2', '172.15.0.1', '172.32.0.1', '192.0.1.1', '223.255.255.255', '2606:4700::1111', '2a00:1450::1'] as $ip) {
    is("open: $ip", true, Outside::open($ip));
}
foreach (['' => 'address', 'hooks.example.net' => 'address', 'ftp://hooks.example.net/' => 'https', 'gopher://127.0.0.1/' => 'https', 'http://hooks.example.net/' => 'https', 'https://user:word@hooks.example.net/' => 'address_name', 'https://hooks.example.net\\@127.0.0.1/' => 'address',
    "https://hooks.example.net/\r\nX: y" => 'address', 'https://hooks.example.net/a b' => 'address', 'https://127.0.0.1/' => 'private', 'https://[::1]/' => 'private', 'https://[::ffff:127.0.0.1]/' => 'private', 'https://169.254.169.254/latest' => 'private', 'https://2130706433/' => 'taken?', 'https://0x7f.1/' => 'taken?', 'https://127.1/' => 'taken?',
    'https://localhost/' => 'taken?', 'https://inside.example.net/' => 'private', 'https://nobody.example.net/' => 'unknown', 'https://hooks.example.net:8081/' => 'port', 'https://hooks.example.net:22/' => 'port', 'https://database/' => 'private', 'https://hooks.example.net/ok' => 'taken'] as $url => $want) {
    $got = $refused(fn () => Outside::clean($url, 'json', true));
    // Other ways to write 127.0.0.1 are no names a name service knows; what matters is that they are not taken.
    $want === 'taken?' ? is("not taken: $url", true, $got !== 'taken') : is("address $url", $want, $got);
}
foreach (['2130706433', '0x7f000001', '0x7f.1', '127.1', '017700000001', '0177.0.0.1', '127.0.0.01', '0x', 'example.0x7f'] as $host) {
    is("a number is no name, whatever a name service says: $host", 'address', $refused(fn () => Outside::way("https://$host/", true, [$host => ['93.184.216.34']])));
}
is('names with numbers in them are fine', 'taken', $refused(fn () => Outside::way('https://1.2.3.example.net/', false, ['1.2.3.example.net' => ['93.184.216.34']])));
is('longer than its column', 'address', $refused(fn () => Outside::clean('https://'.str_repeat(str_repeat('a', 49).'.', 4).'example.net/', 'json', true)));
is('an address of Zrzur that is none', 'address_zrzur', $refused(fn () => Outside::clean('https://hooks.example.net/ok', 'zrzur', true)));
is('one that is', 'taken', $refused(fn () => Outside::clean('https://hooks.example.net/api/webhooks/01ARZ3NDEKTSV4RRFFQ69G5FAV/abcdefghijklmnopqrstuvwxyz012345', 'zrzur', true)));

// What goes out of the panel's own events: only what is on the list
$about = static fn (string $kind, array $values): array => Safe::about($kind, $values);
is('a command: its first word', [['command' => 'op'], []], $about('server:console.command', ['command' => 'op somebody hunter2']));
is('a command that is one long secret', [['command' => ''], []], $about('server:console.command', ['command' => 'aB3dE5gH7jK9mN1pQ3sT5vX7']));
is('a startup value named like a secret', [['variable' => 'RCON_PASSWORD', 'hidden' => true], []], $about('server:startup.edit', ['variable' => 'RCON_PASSWORD', 'old' => 'a', 'new' => 'b']));
is('a startup value named PW', [['variable' => 'SERVER_PW', 'hidden' => true], []], $about('server:startup.edit', ['variable' => 'SERVER_PW', 'old' => 'a', 'new' => 'b']));
is('a startup value that looks like one', [['variable' => 'EXTRA', 'hidden' => true], []], $about('server:startup.edit', ['variable' => 'EXTRA', 'old' => '', 'new' => '-x https://me:word@example.org/']));
is('a harmless one', [['variable' => 'WORLD_SIZE', 'old' => '1000', 'new' => '4000'], []], $about('server:startup.edit', ['variable' => 'WORLD_SIZE', 'old' => '1000', 'new' => '4000']));
is('a web address: only where', [['directory' => '/', 'host' => 'example.org'], []], $about('server:file.pull', ['directory' => '/', 'url' => 'https://a:b@example.org/x?token=abc']));
is('an address of a server', [['port' => 25565], ['address' => '192.0.2.10:25565']], $about('server:allocation.create', ['allocation' => '192.0.2.10:25565']));
is('a sign-in that failed says nothing', [[], []], $about('auth:fail', ['username' => 'hunter2', 'email' => 'a@example.org']));
is('mail addresses stay', [['permissions' => ['a']], []], $about('server:subuser.create', ['email' => 'a@example.org', 'permissions' => ['a']]));
is('what a later panel adds stays', [['name' => 'a'], []], $about('server:backup.start', ['name' => 'a', 'new_thing' => 'b']));
is('others: nothing that looks like a secret', [['amount' => 3, 'note' => 'thanks'], []], $about('shop:order.paid', ['amount' => 3, 'note' => 'thanks', 'api_key' => 'x', 'email' => 'a@example.org', 'ip' => '192.0.2.1', 'link' => 'https://me:word@example.org/', 'from' => 'a@example.org', 'seen' => '192.0.2.1']));

// The signature
is('one key', 'sha256='.hash_hmac('sha256', '1700000000.{"a":1}', 'first'), Body::sign(['first'], '1700000000', '{"a":1}'));
is('two keys, the new one first', true, str_starts_with(Body::sign(['new', 'old'], '1', 'x'), 'sha256='.hash_hmac('sha256', '1.x', 'new').', sha256='.hash_hmac('sha256', '1.x', 'old')));

// The list
is('no event is there twice', count(Kinds::all()), count(array_unique(Kinds::all())));
foreach (['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh', 'zh-Hans'] as $language) {
    $texts = trans('ext-hooks::kinds.is', [], $language);
    is("$language has a sentence for every event and for nothing else", [], array_merge(array_diff(Kinds::all(), array_keys((array) $texts)), array_diff(array_keys((array) $texts), Kinds::all())));
    $language === 'en' || is("$language is not English", [], array_keys(array_intersect_assoc((array) $texts, trans('ext-hooks::kinds.is', [], 'en'))));
}
foreach (['auth:success', 'admin:user.create', 'admin:api-key.create', 'user:api-key.create', 'panel:node.deleted', 'panel:server.deleted', 'panel:server.owner-changed', 'admin:server.create'] as $kind) {
    is("not for owners: $kind", false, Kinds::forOwner($kind));
}
foreach (['server:power.start', 'panel:server.suspended', 'admin:server.build', 'server:backup.fail'] as $kind) {
    is("for owners: $kind", true, Kinds::forOwner($kind));
}
foreach ([['panel', 'a.b'], ['server', 'a.b'], ['shop', 'A B'], ['', 'a.b']] as [$by, $name]) {
    is("cannot be offered: $by:$name", true, rescue(fn () => (bool) (new Offers)->add($by, $name, ['en' => 'x']), 'no', false) === 'no');
}
$examples = json_decode((string) file_get_contents(__DIR__.'/../resources/examples.json'), true);
is('every event has an example that a test saw', [], array_values(array_diff(Kinds::all(), array_keys($examples))));
is('and none of them has an address of mail or a key in it', 0, preg_match('/@example|secret-word|sha256=/', (string) json_encode($examples)));
done();
