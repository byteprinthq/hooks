<?php

declare(strict_types=1);

namespace Hooks;

use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** What the owner of the panel allows. */
final class Options
{
    private static ?ExtensionSettings $settings = null;

    /** The worker of the panel runs for hours and would keep what it read first. */
    public static function read(): void
    {
        self::$settings = null;
    }

    /** How many addresses a server may have. 0: only administrators have any. */
    public static function own(Server $server): int
    {
        return self::yes('people', false) && Allowed::open($server) ? max(0, (int) Allowed::limit($server, 'addresses', self::number('own', 5, 1, 50))) : 0;
    }

    public static function http(): bool
    {
        return self::yes('http', false);
    }

    /** @return list<int> */
    public static function ports(): array
    {
        $ports = self::value('ports');

        return array_values(array_unique([443, ...(self::http() ? [80] : []), ...array_map(intval(...), is_array($ports) ? $ports : [])]));
    }

    /** Names and addresses inside the own network that addresses of administrators may lead to, as "name" or "name:port". @return list<string> */
    public static function inside(): array
    {
        $all = self::value('inside');

        return array_values(array_filter(array_map(fn (mixed $one): string => strtolower(trim((string) $one)), is_array($all) ? $all : [])));
    }

    /** Messages to one address in a minute. */
    public static function most(): int
    {
        return self::number('most', 120, 1, 600);
    }

    /** Hours after which a message is given up. */
    public static function hours(): int
    {
        return self::number('hours', 24, 1, 168);
    }

    /** Days without one success after which an address is switched off. */
    public static function dead(): int
    {
        return self::number('dead', 3, 1, 30);
    }

    /** Days the history is kept. */
    public static function days(): int
    {
        return self::number('days', 14, 1, 90);
    }

    /** Percent of the disk that must be free. */
    public static function disk(): int
    {
        return self::number('disk', 5, 1, 50);
    }

    /** Whether a silent node makes the whole answer "trouble". */
    public static function nodes(): bool
    {
        return self::yes('nodes', true);
    }

    private static function yes(string $name, bool $usual): bool
    {
        return filter_var(self::value($name) ?? $usual, FILTER_VALIDATE_BOOL);
    }

    private static function number(string $name, int $usual, int $least, int $most): int
    {
        $value = self::value($name);

        return is_numeric($value) ? min($most, max($least, (int) $value)) : $usual;
    }

    private static function value(string $name): mixed
    {
        return (self::$settings ??= new ExtensionSettings('hooks'))->get($name);
    }
}
