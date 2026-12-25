<?php

// For the tests: the installed Hooks on a running test panel with a real Wings (localhost inside the container), real requests, real sign-ins.
declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

const TEST = 'hookx-test';
const FAR = 'http://hooks.example.net:8081';
$wrong = $asked = 0;

function is(string $what, mixed $want, mixed $got): bool
{
    $GLOBALS['asked']++;
    if ($want !== $got) {
        $GLOBALS['wrong']++;
        echo "WRONG $what: wanted ", json_encode($want), ', got ', mb_substr((string) json_encode($got, JSON_INVALID_UTF8_SUBSTITUTE), 0, 600), "\n";
    }

    return $want === $got;
}

function done(): never
{
    echo "{$GLOBALS['asked']} asked, {$GLOBALS['wrong']} wrong\n";
    exit($GLOBALS['wrong'] === 0 ? 0 : 1);
}

/** Waits until it is so, not longer than the seconds say. */
function until(callable $so, int $seconds = 30): bool
{
    for ($end = microtime(true) + $seconds; microtime(true) < $end; usleep(250_000)) {
        if ($so()) {
            return true;
        }
    }

    return (bool) $so();
}

/** People of this test only, with a password of their own. @var array<int, string> $words */
$words = [];
function person(string $name, bool $admin = false): User
{
    $name = TEST."-$name-".Str::lower(Str::random(5));
    $word = Str::random(24);
    $user = User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => $name, 'email' => "$name@example.test", 'name_first' => 'Hooks', 'name_last' => 'Test', 'password' => Hash::make($word), 'language' => 'en', 'root_admin' => $admin])->fresh();
    $GLOBALS['words'][$user->id] = $word;

    return $user;
}

/** A browser that is signed in, or not yet. */
final class Web
{
    public Client $client;

    private CookieJar $jar;

    public function __construct(?User $user = null)
    {
        $this->jar = new CookieJar;
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST).':'.parse_url((string) config('app.url'), PHP_URL_PORT);
        $this->client = new Client(['base_uri' => 'http://localhost', 'cookies' => $this->jar, 'http_errors' => false, 'allow_redirects' => false, 'timeout' => 60, 'headers' => ['Host' => $host, 'Accept' => 'application/json', 'Referer' => (string) config('app.url'), 'Origin' => (string) config('app.url')]]);
        $this->client->get('/sanctum/csrf-cookie');
        $user !== null && is("sign in {$user->username}", 200, $this->ask('POST', '/auth/login', ['user' => $user->username, 'password' => $GLOBALS['words'][$user->id]])[0]);
    }

    /** @param array<string, mixed> $body @return array{int, mixed} */
    public function ask(string $method, string $path, array $body = [], bool $files = false): array
    {
        $token = $this->jar->getCookieByName('XSRF-TOKEN');
        $answer = $this->client->request($method, $path, ['headers' => ['X-XSRF-TOKEN' => urldecode((string) $token?->getValue())]] + match (true) {
            $files => ['multipart' => $body],
            $method === 'GET' => ['query' => $body],
            default => ['json' => $body === [] ? new stdClass : $body],
        });

        return [$answer->getStatusCode(), json_decode((string) $answer->getBody(), true) ?? (string) $answer->getBody()];
    }

    /** The same, and it has to work. */
    public function must(string $method, string $path, array $body = [], bool $files = false): mixed
    {
        [$code, $answer] = $this->ask($method, $path, $body, $files);
        is("$method $path", true, $code >= 200 && $code < 300 ?: [$code, $answer]);

        return $answer;
    }
}

/** What a machine says to the panel. @return int */
function wings(Node $node, string $method, string $path, array $body = []): int
{
    return (new Client(['http_errors' => false, 'timeout' => 30]))->request($method, "http://localhost/api/remote$path", ['json' => $body, 'headers' => ['Accept' => 'application/json', 'Authorization' => "Bearer {$node->daemon_token_id}.{$node->getDecryptedKey()}"]])->getStatusCode();
}

/** What the far side got. @return list<array<string, mixed>> */
function came(string $path = '', array $modes = []): array
{
    $all = json_decode((string) (new Client)->request($modes === [] ? 'GET' : 'POST', FAR.($modes === [] ? '/' : '/mode'), $modes === [] ? [] : ['json' => $modes])->getBody(), true);

    return array_values(array_filter($all, static fn (array $one): bool => str_starts_with($one['path'], $path)));
}

function clear(): void
{
    (new Client)->post(FAR.'/clear');
}

/** Everything named after this test goes, also what an earlier run left. */
function sweep(): void
{
    $people = User::query()->where('username', 'like', TEST.'-%')->pluck('id');
    DB::table('hookx_senders')->where('name', 'like', TEST.'%')->delete();
    Hooks\Sender::changed();
    foreach (DB::table('servers')->whereIn('owner_id', $people)->orWhere('name', 'like', TEST.'%')->pluck('id') as $id) {
        rescue(fn () => app(Pterodactyl\Contracts\Servers\DeletesServers::class)->force()->delete(Pterodactyl\Models\Server::query()->findOrFail($id)), null, false);
    }
    DB::table('activity_logs')->where('event', 'like', '%:hookxtest.%')->delete();
    DB::table('allocations')->where('notes', TEST)->delete();
    DB::table('users')->whereIn('id', $people)->delete();
}
