<?php

declare(strict_types=1);

namespace Hooks;

use Pterodactyl\Models\Server;

/** What comes in, looked at piece by piece. */
final class Shape
{
    public const array LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'];

    /** @param array<string, mixed> $in @return array{name: string, language: string, kinds: list<string>, servers: list<int>|null, ips: bool} */
    public static function sender(array $in, ?Server $server): array
    {
        $name = is_string($in['name'] ?? null) ? trim(preg_replace('/[\p{C}\s]+/u', ' ', mb_scrub($in['name'])) ?? '') : '';
        throw_if($name === '' || mb_strlen($name) > 60, new Refused('name'));

        return ['name' => $name, 'language' => self::language($in['language'] ?? 'en'), 'kinds' => self::kinds($in['kinds'] ?? null, $server), 'servers' => $server === null ? self::servers($in['servers'] ?? null) : null, 'ips' => ($in['ips'] ?? false) === true];
    }

    public static function language(mixed $language): string
    {
        $language = is_string($language) ? $language : 'en';

        return str_starts_with($language, 'zh') ? 'zh-Hans' : (in_array($language, self::LANGUAGES, true) ? $language : 'en');
    }

    /** @return list<string> */
    private static function kinds(mixed $kinds, ?Server $server): array
    {
        throw_unless(is_array($kinds) && $kinds !== [] && count($kinds) <= 500 && array_all($kinds, static fn (mixed $one): bool => is_string($one)), new Refused('kinds'));
        $kinds = array_values(array_unique($kinds));
        if (in_array('*', $kinds, true)) {
            return ['*'];
        }
        $known = [...Kinds::all(), ...array_keys(Kinds::offered())];
        foreach ($kinds as $kind) {
            // Names of the activity log that nobody described may be typed or picked from what was seen.
            throw_unless(in_array($kind, $known, true) || preg_match('/^(?:server|admin|user|auth):[a-z0-9][a-z0-9._-]{0,100}$/', $kind) === 1, new Refused('kinds'));
            throw_unless($server === null || Kinds::forOwner($kind), new Refused('kinds'));
        }

        return $kinds;
    }

    /** @return list<int>|null null: all, also what is about no server */
    private static function servers(mixed $ids): ?array
    {
        if ($ids === null) {
            return null;
        }
        throw_unless(is_array($ids) && $ids !== [] && count($ids) <= 500 && array_all($ids, static fn (mixed $one): bool => is_int($one)), new Refused('servers'));
        $found = Server::query()->whereIn('id', $ids)->pluck('id')->map(intval(...))->all();
        throw_if(array_diff($ids, $found) !== [], new Refused('servers'));

        return $found;
    }
}
