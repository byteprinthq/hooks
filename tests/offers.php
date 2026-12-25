<?php

// offers.php: an event of another extension, offered and told through share/Hooked.php as docs/for-extensions.md says.
declare(strict_types=1);

require __DIR__.'/web.php';

use Hooks\Kinds;
use Hooks\Sender;
use Illuminate\Support\Facades\DB;

sweep();
register_shutdown_function(static fn () => sweep());
// The file as another extension would have it
file_put_contents($copy = tempnam('/tmp', 'hookx-'), str_replace('__NAMESPACE__', 'Shop', (string) file_get_contents(__DIR__.'/../share/Hooked.php')));
require $copy;
unlink($copy);
Shop\Hooked::offer(static function (Hooks\Offers $offers): void {
    $offers->add(extension: 'shop', name: 'order.paid', texts: ['en' => 'An order was paid', 'de' => 'Eine Bestellung wurde bezahlt'], example: ['order' => 1042], owner: false);
    $offers->add(extension: 'shop', name: 'gift.sent', texts: ['en' => 'A gift was sent'], example: ['gift' => 'a hat'], owner: true);
});
is('they are in the list', ['shop:order.paid', 'shop:gift.sent'], array_keys(Kinds::offered()));
is('with a sentence', ['An order was paid', 'Eine Bestellung wurde bezahlt', 'An order was paid'], [Kinds::sentence('shop:order.paid', 'en'), Kinds::sentence('shop:order.paid', 'de'), Kinds::sentence('shop:order.paid', 'fr')]);
is('who may choose them', [false, true], [Kinds::forOwner('shop:order.paid'), Kinds::forOwner('shop:gift.sent')]);

// Nobody wants it: nothing is written
Shop\Hooked::tell('shop:order.paid', null, ['order' => 1]);
is('without an address nothing is written', 0, DB::table('hookx_events')->where('kind', 'shop:order.paid')->count());

clear();
$admin = person('admin', true);
(new Sender)->forceFill(['server_id' => null, 'user_id' => $admin->id, 'user_name' => $admin->username, 'form' => 'json', 'name' => TEST, 'secret' => ['url' => 'https://hooks.example.net/ok/shop', 'key' => 'k'], 'host' => 'hooks.example.net', 'kinds' => ['shop:order.paid'], 'on' => true, 'language' => 'en', 'ips' => false])->fromNow()->save();
usleep(20_000);
try {
    DB::transaction(static function (): void {
        Shop\Hooked::tell('shop:order.paid', null, ['order' => 1, 'note' => 'taken back']);
        throw new RuntimeException('taken back');
    });
} catch (RuntimeException) {
}
Shop\Hooked::tell('shop:order.paid', null, ['order' => 1042, 'amount' => 4.99, 'currency' => 'EUR', 'token' => 'secret-word', 'email' => 'a@example.org', 'ip' => '192.0.2.1']);
Shop\Hooked::tell('not a name at all', null, []);
until(fn (): bool => came('/ok/shop') !== [], 20);
$all = came('/ok/shop');
is('it arrives once', 1, count($all));
$body = json_decode($all[0]['body'] ?? '{}', true);
is('with what was told, without what looks like a secret', ['shop:order.paid', ['order' => 1042, 'amount' => 4.99, 'currency' => 'EUR']], [$body['kind'] ?? null, $body['about'] ?? null]);
done();
