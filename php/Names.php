<?php

declare(strict_types=1);

namespace Hooks;

/**
 * Asks the name service of the machine for many names at the same time, and stops when the time is over. The lookup of PHP cannot be stopped: one name whose
 * service never answers would hold everything up for as long as the machine likes to wait.
 */
final class Names
{
    /** Seconds for all names of one run together. */
    public const float SECONDS = 3.0;

    /** Seconds after which the next server of the list is asked too. */
    private const float NEXT = 1.0;

    private const int A = 1;

    private const int AAAA = 28;

    /**
     * @param list<string> $names
     * @return array<string, list<string>|null> the addresses of each name; none: it does not exist; null: no answer in time
     */
    public static function ask(array $names, float $seconds = self::SECONDS): array
    {
        $names = array_values(array_unique($names));
        $open = $found = $lines = [];
        foreach ($names as $name) {
            $question = self::question($name);
            foreach ($question === null ? [] : [self::A, self::AAAA] as $type) {
                $open["$name $type"] = [$name, $type, $question];
            }
            $found[$name] = [];
        }
        $end = microtime(true) + $seconds;
        $servers = self::servers();
        for ($round = 0; $open !== [] && ($now = microtime(true)) < $end; $round++) {
            $server = $servers[$round % count($servers)];
            foreach ($open as [$name, $type, $question]) {
                // Each question has a door and a number of its own, so that nobody can slip in an answer.
                $line = @stream_socket_client('udp://'.(str_contains($server, ':') ? "[$server]" : $server).':53', $code, $text, 0.2);
                if ($line !== false) {
                    stream_set_blocking($line, false);
                    $id = random_bytes(2);
                    @fwrite($line, $id."\x01\x00\x00\x01\x00\x00\x00\x00\x00\x00".$question.pack('nn', $type, 1));
                    $lines[(int) $line] = [$line, $name, $type, $id, $question];
                }
            }
            $until = min($end, $now + self::NEXT);
            while ($open !== [] && ($left = $until - microtime(true)) > 0) {
                $ready = array_column($lines, 0);
                $none = null;
                if ($ready === [] || ! @stream_select($ready, $none, $none, 0, max(1, (int) min(999_999, $left * 1e6)))) {
                    $ready === [] && usleep((int) min(50_000, $left * 1e6));

                    continue;
                }
                foreach ($ready as $line) {
                    [, $name, $type, $id, $question] = $lines[(int) $line];
                    $said = @fread($line, 4096);
                    $all = is_string($said) ? self::read($said, $id, $question, $type) : null;
                    if ($all === null) {
                        // Nobody at the door, or something that is no answer: this line is done with, the next round asks again.
                        fclose($line);
                        unset($lines[(int) $line]);

                        continue;
                    }
                    if (isset($open["$name $type"])) {
                        $found[$name] = [...$found[$name], ...$all];
                        unset($open["$name $type"]);
                    }
                }
            }
        }
        foreach ($lines as [$line]) {
            is_resource($line) && fclose($line);
        }
        foreach ($open as [$name]) {
            // Half an answer is enough when there is an address in it: a message only ever goes to one that was looked at.
            $found[$name] = $found[$name] ?: null;
        }

        return $found;
    }

    private static function question(string $name): ?string
    {
        $parts = explode('.', rtrim($name, '.'));
        if (strlen($name) > 253 || array_any($parts, fn (string $part): bool => $part === '' || strlen($part) > 63)) {
            return null;
        }

        return implode('', array_map(fn (string $part): string => chr(strlen($part)).$part, $parts))."\0";
    }

    /** @return list<string>|null null: this is no answer to the question */
    private static function read(string $said, string $id, string $question, int $type): ?array
    {
        $size = strlen($said);
        $asked = 12 + strlen($question) + 4;
        if ($size < $asked || substr($said, 0, 2) !== $id || (ord($said[2]) & 0x80) === 0 || strcasecmp(substr($said, 12, strlen($question)), $question) !== 0) {
            return null;
        }
        // 0: here it is, 3: there is no such name. Everything else is a service with a trouble of its own; another one may know.
        if (! in_array(ord($said[3]) & 0x0F, [0, 3], true)) {
            return null;
        }
        $all = [];
        $at = $asked;
        for ($left = unpack('n', $said, 6)[1]; $left > 0 && $at < $size; $left--) {
            while ($at < $size && ($long = ord($said[$at])) !== 0 && $long < 0xC0) {
                $at += $long + 1;
            }
            $at += $at < $size && ord($said[$at]) >= 0xC0 ? 2 : 1;
            if ($at + 10 > $size) {
                break;
            }
            ['kind' => $kind, 'long' => $long] = unpack('nkind/nclass/Nlife/nlong', $said, $at);
            $at += 10;
            if ($kind === $type && $long === ($type === self::A ? 4 : 16) && $at + $long <= $size) {
                $all[] = (string) inet_ntop(substr($said, $at, $long));
            }
            $at += $long;
        }

        return $all;
    }

    /** @return non-empty-list<string> */
    private static function servers(): array
    {
        preg_match_all('/^\s*nameserver\s+([0-9a-fA-F.:]+)/m', (string) @file_get_contents('/etc/resolv.conf'), $all);

        return $all[1] ?: ['127.0.0.1'];
    }
}
