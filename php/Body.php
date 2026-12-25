<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Support\Str;

/** What is sent. The same message has the same text at every try; only its time and signature are new. */
final class Body
{
    public const int VERSION = 1;

    public static function of(Sender $sender, Post $post): string
    {
        return $sender->form === 'zrzur' ? self::zrzur($sender, $post) : self::text(self::json($sender, $post));
    }

    /** @return array<string, mixed> */
    public static function json(Sender $sender, Post $post): array
    {
        $event = $post->event;
        $body = $event->body;
        if ($sender->ips && ($sender->server_id === null || $event->actor_id !== null && $event->actor_id === $sender->user_id)) {
            // Of a server: only one's own address, as on the activity page of the panel.
            $body['who'] !== null && isset($event->ips['ip']) && $body['who']['ip'] = $event->ips['ip'];
            $body['who'] === null && isset($event->ips['ip']) && $body['who'] = ['type' => 'nobody', 'ip' => $event->ips['ip']];
            isset($event->ips['address']) && $body['about']['address'] = $event->ips['address'];
        }

        return [
            'version' => self::VERSION, 'id' => $event->uuid, 'kind' => $event->kind, 'time' => $event->at->utc()->format('Y-m-d\TH:i:s.v\Z'), 'number' => $post->number, 'missed' => $post->missed, 'test' => $post->test,
            'who' => $body['who'], 'server' => $body['server'], 'about' => (object) $body['about'], 'panel' => url('/'),
        ];
    }

    /** @param array<string, mixed> $body */
    public static function text(array $body, int $more = 0): string
    {
        return (string) json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | $more);
    }

    /** The message of a channel webhook of Zrzur. */
    private static function zrzur(Sender $sender, Post $post): string
    {
        $event = $post->event;
        $say = fn (string $word, array $with = []): string => (string) trans("ext-hooks::said.$word", $with, $sender->language);
        $lines = ['**'.self::tidy($post->test ? $say('test') : Kinds::sentence($event->kind, $sender->language)).'**'];
        $server = $event->body['server'];
        $server !== null && $lines[] = $say('server', ['name' => self::tidy($server['name'])]);
        isset($event->body['who']['name']) && $lines[] = $say('who', ['name' => self::tidy($event->body['who']['name'])]);
        $name = $event->body['about']['name'] ?? $event->body['about']['file'] ?? null;
        is_string($name) && $name !== '' && $name !== ($server['name'] ?? null) && $lines[] = $say('about', ['name' => self::tidy($name)]);
        $post->missed > 0 && $lines[] = $say('missed', ['count' => $post->missed]);
        $server !== null && $lines[] = '<'.url("/server/{$server['id']}").'>';

        // Nobody is called by a message of ours, whatever a server or a file is named.
        return self::text(['content' => Str::limit(implode("\n", $lines), 1800, '…'), 'allowed_mentions' => ['parse' => []]]);
    }

    /** What somebody named stays words: no link, no heading, nobody called. */
    private static function tidy(string $text): string
    {
        return preg_replace('/([\\\\`*_~|<>\[\]()#@:])/', '\\\\$1', Str::limit(preg_replace('/[\p{C}\s]+/u', ' ', mb_scrub($text)) ?? '', 200, '…')) ?? '';
    }

    /** @return array<string, string> */
    public static function headers(Sender $sender, Post $post, string $body, ?int $time = null): array
    {
        $headers = ['Content-Type' => 'application/json', 'User-Agent' => 'Byteprint-Hooks/1.0', 'Accept' => 'application/json'];
        if ($sender->form === 'zrzur') {
            return $headers;
        }
        $time = (string) ($time ?? time());

        return $headers + ['X-Hooks-Id' => $post->event->uuid, 'X-Hooks-Kind' => $post->event->kind, 'X-Hooks-Try' => (string) $post->tries, 'X-Hooks-Time' => $time, 'X-Hooks-Signature' => self::sign($sender->keys(), $time, $body)];
    }

    /** One signature for each key, the newest first. @param list<string> $keys */
    public static function sign(array $keys, string $time, string $body): string
    {
        return implode(', ', array_map(fn (string $key): string => 'sha256='.hash_hmac('sha256', "$time.$body", $key), $keys));
    }
}
