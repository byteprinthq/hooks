<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Support\Str;

/**
 * What of an event may leave the panel. For the panel's own events it is a list of what goes out, so that something new in a later version of the panel stays
 * here until somebody looked at it. For events of others everything goes that does not look like a secret, a mail address or an IP address.
 */
final class Safe
{
    /** Values that go out as they are. */
    private const array PLAIN = ['name', 'file', 'files', 'directory', 'old', 'new', 'fingerprint', 'permissions', 'locked', 'failed', 'truncate', 'active', 'action', 'status', 'node_id', 'short', 'slug', 'tags', 'eggs', 'nodes', 'egg', 'node',
        'theme', 'setting', 'settings', 'port', 'ports', 'alias', 'variable', 'method', 'catalog_id', 'mode', 'to', 'from'];

    private const int MOST = 50;

    /** @param array<array-key, mixed> $values @return array{array<string, mixed>, array<string, mixed>} what goes out, and the addresses that go out only when somebody wants them */
    public static function about(string $kind, array $values): array
    {
        $about = $ips = [];
        $own = in_array($kind, Kinds::all(), true);
        foreach ($values as $key => $value) {
            $key = (string) $key;
            if (! $own) {
                if (! self::hides($key) && ($value = self::other($value)) !== null) {
                    $about[$key] = $value;
                }

                continue;
            }
            match (true) {
                // Somebody may have typed a password where the name belongs, and who tried is in "who" as far as the panel knows it.
                $kind === 'auth:fail', $key === 'email' => null,
                $kind === 'user:account.email-changed' => null,
                // 192.0.2.10:25565
                $key === 'allocation' => [$about['port'], $ips['address']] = [(int) Str::afterLast((string) $value, ':'), (string) $value],
                $key === 'address' => $ips['address'] = self::plain($value),
                // A command can hold a password: "login secret". Its first word says what it was.
                $key === 'command' => $about['command'] = self::word($value),
                $key === 'payload' => ($values['action'] ?? null) === 'power' ? $about['payload'] = self::word($value) : (($values['action'] ?? null) === 'command' ? $about['command'] = self::word($value) : null),
                // The way to a file often ends with a key.
                $key === 'url' => $about['host'] = is_string($value) ? (parse_url($value, PHP_URL_HOST) ?: null) : null,
                $key === 'revoked' => null,
                in_array($key, self::PLAIN, true) => $about[$key] = self::plain($value),
                default => null,
            };
        }
        // A value of the startup, a note, a description: when the name or the value looks like a secret, only that it was changed goes out.
        if ($kind !== 'server:startup.image' && (self::hides((string) ($about['variable'] ?? '')) || self::secret($about['old'] ?? null) || self::secret($about['new'] ?? null))) {
            unset($about['old'], $about['new']);
            $about['hidden'] = true;
        }

        return [$about, $ips];
    }

    /** A name that sounds as if a secret belongs to it. */
    public static function hides(string $name): bool
    {
        return preg_match('/pass|pwd|(?:^|[_-])pw(?:$|[_-])|psk|secret|token|key|auth|credential|cookie|session|private|signature|webhook|dsn|rcon|login|license|licence|cert|salt|hash|pin$|otp|totp|mail|^ip$|_ip$|ip_|address|user_?agent/i', $name) === 1;
    }

    /** A value that looks like one: long, without spaces, letters and digits mixed, or an address with a name and a password in it. */
    public static function secret(mixed $value): bool
    {
        if (! is_string($value)) {
            return false;
        }

        return preg_match('#://[^/\s@]+@|-----BEGIN |\bBearer\s#i', $value) === 1
            || preg_match('#[?&](?:[^=&\s]*(?:key|token|secret|sig|pass|auth)[^=&\s]*)=#i', $value) === 1
            || preg_match('/(?<![\w.-])(?=[\w+\/=-]*\d)(?=[\w+\/=-]*[A-Za-z])[\w+\/=-]{20,}(?![\w.-])/', $value) === 1;
    }

    private static function word(mixed $value): string
    {
        // One word can be everything somebody typed, also a password in the wrong window. Then it says only as much as a command would.
        $word = is_string($value) ? (string) (preg_split('/\s+/', trim($value))[0] ?? '') : '';

        return preg_match('/^[\/.]?[A-Za-z][\w:-]{0,30}$/', $word) === 1 && ! self::secret($word) ? $word : '';
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            is_string($value) => Str::limit(mb_scrub($value), 500, '…'),
            is_int($value), is_bool($value), is_float($value), $value === null => $value,
            is_array($value) => array_map(self::plain(...), array_slice($value, 0, self::MOST, true)),
            default => null,
        };
    }

    private static function other(mixed $value, int $deep = 0): mixed
    {
        if (is_array($value)) {
            $some = [];
            foreach (array_slice($value, 0, self::MOST, true) as $key => $one) {
                if ($deep < 3 && ! (is_string($key) && self::hides($key)) && ($one = self::other($one, $deep + 1)) !== null) {
                    $some[$key] = $one;
                }
            }

            return $value !== [] && $some === [] ? null : (array_is_list($value) ? array_values($some) : $some);
        }
        if (! is_string($value)) {
            return is_scalar($value) ? $value : null;
        }

        return self::secret($value) || preg_match('/[^\s@]+@[^\s@]+\.[^\s@]+/', $value) === 1 || preg_match('/\b\d{1,3}(?:\.\d{1,3}){3}\b|(?:[0-9a-f]{0,4}:){3,}[0-9a-f]{0,4}/i', $value) === 1 ? null : self::plain($value);
    }
}
