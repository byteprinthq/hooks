<?php

// What Hooks writes: messages to a channel on Zrzur and the mail about an address that was switched off.
return [
    'test' => 'Пробное сообщение от панели',
    'server' => 'Сервер: :name',
    'who' => 'Кто: :name',
    'about' => 'Что: :name',
    'missed' => 'Пропущено событий перед этим: :count',
    'stopped' => 'Hooks выключил адрес: :name',
    'stopped_where' => 'Он вёл на :host и относится к :server.',
    'stopped_dead' => 'Туда не дошло ни одного сообщения за :days дн.',
    'stopped_gone' => 'Получатель ответил, что его больше нет (410).',
    'stopped_then' => 'Туда ничего не отправляется, пока вы не включите его снова. То, что произойдёт за это время, потом не досылается.',
    'open' => 'Открыть Hooks',
];
