<?php

declare(strict_types=1);

namespace Hooks;

/** Where a message may go. An address people type never leads back into the owner's own network. */
final class Outside
{
    /** Everything that is not the open internet. */
    private const array CLOSED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24',
        '224.0.0.0/4', '240.0.0.0/4', '168.63.129.16/32',
        // Of IPv6 only 2000::/3 is given out. In it: Teredo and others for protocols, examples, and 6to4, which hides an IPv4 address.
        '2001::/23', '2001:db8::/32', '2002::/16', '3fff::/20',
    ];

    /** Never, not even when an administrator names it: there the keys of a rented machine are given out. */
    private const array NEVER = ['169.254.0.0/16', 'fe80::/10', 'fd00:ec2::/32', '168.63.129.16/32', '100.100.100.200/32'];

    /**
     * An address as it is kept: whole, without a name or password in it, and leading to the outside right now.
     *
     * @return array{url: string, host: string}
     *
     * @throws Refused
     */
    public static function clean(mixed $url, string $form, bool $trusted): array
    {
        $url = is_string($url) ? trim($url) : '';
        // What browsers and curl understand differently is not taken at all.
        if ($url === '' || strlen($url) > 1000 || preg_match('/[\x00-\x20\x7f-\xff"<>\\\\^`{|}]/', $url) === 1 || ($parts = parse_url($url)) === false || ! isset($parts['host'], $parts['scheme'])) {
            throw new Refused('address');
        }
        $scheme = strtolower($parts['scheme']);
        throw_if(isset($parts['user']) || isset($parts['pass']), new Refused('address_name'));
        throw_unless(in_array($scheme, ['https', 'http'], true), new Refused('https'));
        $host = strtolower($parts['host']);
        // 190 letters: with a port it has to fit into its column.
        throw_unless(strlen($host) <= 190 && preg_match('/^(?:\[[0-9a-f:.]+\]|[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?)$/', $host) === 1, new Refused('address'));
        $rest = ($parts['path'] ?? '/').(isset($parts['query']) ? "?{$parts['query']}" : '');
        if ($form === 'zrzur') {
            throw_unless(preg_match('#^(?:/[\w.-]+)*/webhooks/[0-9A-HJKMNP-TV-Z]{26}/[\w-]{20,200}/?(?:\?thread_id=[0-9A-HJKMNP-TV-Z]{26})?$#', $rest) === 1, new Refused('address_zrzur'));
        }
        $clean = "$scheme://$host".(isset($parts['port']) ? ":{$parts['port']}" : '').$rest;
        self::way($clean, $trusted);

        return ['url' => $clean, 'host' => $host.(isset($parts['port']) ? ":{$parts['port']}" : '')];
    }

    /**
     * The one IP address a message goes to now. Asked anew in every run, and curl connects to exactly this one: a name cannot change its mind in between.
     *
     * @param array<string, list<string>|null>|null $names what Names::ask() found; without it the name is asked for now
     * @return array{host: string, port: int, ip: string}
     *
     * @throws Refused
     */
    public static function way(string $url, bool $trusted, ?array $names = null): array
    {
        $parts = (array) parse_url($url);
        $host = self::host($url);
        $port = $parts['port'] ?? (($parts['scheme'] ?? '') === 'http' ? 80 : 443);
        // An address inside that an administrator named on purpose may be without encryption and on any port.
        $named = $trusted && array_intersect([$host, "$host:$port", "[$host]", "[$host]:$port"], Options::inside()) !== [];
        throw_unless($named || ($parts['scheme'] ?? '') === 'https' || Options::http(), new Refused('https'));
        throw_unless($named || in_array($port, Options::ports(), true), new Refused('port', 422, ['ports' => implode(', ', Options::ports())]));
        // The panel's own address would only talk to itself.
        throw_if(! $named && $host === strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST)), new Refused('itself'));
        // 127.1, 2130706433 and 0x7f.1 are names for a name service, but curl takes them for 127.0.0.1 and goes there, whatever it was told.
        throw_if(filter_var($host, FILTER_VALIDATE_IP) === false && preg_match('/(?:^|\.)(?:\d+|0x[0-9a-f]*)$/', $host) === 1, new Refused('address'));
        $all = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($names ?? Names::ask([$host]))[$host] ?? throw new Refused('silent');
        throw_if($all === [], new Refused('unknown'));
        // One closed address among several is enough: which one is taken would be up to somebody else.
        foreach ($all as $ip) {
            throw_if(self::in($ip, self::NEVER) || ! $named && ! self::open($ip), new Refused('private'));
        }

        return ['host' => $host, 'port' => $port, 'ip' => $all[0]];
    }

    /** Whoever is no administrator does not find out with a name of their own what there is in the network of the panel: for them these are all the same. */
    public static function veiled(string $word): string
    {
        return in_array($word, ['private', 'unknown', 'silent', 'itself'], true) ? 'unreachable' : $word;
    }

    public static function host(string $url): string
    {
        return trim(strtolower((string) parse_url($url, PHP_URL_HOST)), '[]');
    }

    public static function open(string $ip): bool
    {
        $raw = @inet_pton($ip);
        if ($raw === false) {
            return false;
        }

        // The other coats of an IPv4 address (::ffff:, 64:ff9b::, ::a.b.c.d) are outside 2000::/3.
        return (strlen($raw) === 4 || (ord($raw[0]) & 0xE0) === 0x20) && ! self::in($ip, self::CLOSED);
    }

    /** @param list<string> $ranges */
    private static function in(string $ip, array $ranges): bool
    {
        $raw = (string) @inet_pton($ip);
        // ::ffff:169.254.169.254 is 169.254.169.254.
        if (strlen($raw) === 16 && str_starts_with($raw, str_repeat("\0", 10)."\xff\xff")) {
            $raw = substr($raw, 12);
        }
        foreach ($ranges as $range) {
            [$net, $bits] = explode('/', $range);
            $net = (string) inet_pton($net);
            if (strlen($net) !== strlen($raw)) {
                continue;
            }
            $whole = intdiv((int) $bits, 8);
            $mask = 0xFF << (8 - (int) $bits % 8) & 0xFF;
            if (substr($net, 0, $whole) === substr($raw, 0, $whole) && ((int) $bits % 8 === 0 || (ord($net[$whole]) & $mask) === (ord($raw[$whole]) & $mask))) {
                return true;
            }
        }

        return false;
    }
}
