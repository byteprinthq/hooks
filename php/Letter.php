<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Says that an address was switched off: no news is not good news. Always sent from the queue. */
final class Letter extends Notification
{
    /** @param list<string> $lines */
    private function __construct(private readonly string $title, private readonly array $lines, private readonly string $link, private readonly string $open) {}

    public static function stopped(Sender $sender, string $why): void
    {
        $say = fn (string $word): string => (string) trans("ext-hooks::said.$word", ['name' => $sender->name, 'host' => $sender->host, 'server' => $sender->server->name ?? config('app.name', 'Pterodactyl'), 'days' => Options::dead()], $sender->language);
        $link = $sender->server === null ? url('/panel/hooks') : url("/server/{$sender->server->uuidShort}/hooks");
        if (! Zrzur::person($sender->user, 'stopped', ['title' => $say('stopped'), 'text' => $say("stopped_$why")], $link)) {
            $sender->user->notifyNow(new self($say('stopped'), [$say('stopped_where'), $say("stopped_$why"), $say('stopped_then')], $link, $say('open')));
        }
    }

    /** @return list<string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        $mail = (new MailMessage)->subject($this->title)->greeting($this->title);
        foreach ($this->lines as $line) {
            // Lines of a mail understand signs like # and [ ]; what somebody wrote must not become a link.
            $mail->line(preg_replace('/([\\\\`*_{}\[\]()#+\-!|<>])/', '\\\\$1', $line));
        }

        return $mail->action($this->open, $this->link);
    }
}
