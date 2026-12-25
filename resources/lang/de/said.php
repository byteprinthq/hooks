<?php

// What Hooks writes: messages to a channel on Zrzur and the mail about an address that was switched off.
return [
    'test' => 'Probe vom Panel',
    'server' => 'Server: :name',
    'who' => 'Von: :name',
    'about' => 'Was: :name',
    'missed' => 'Davor ausgelassene Ereignisse: :count',
    'stopped' => 'Hooks hat eine Adresse ausgeschaltet: :name',
    'stopped_where' => 'Sie führte zu :host und gehört zu :server.',
    'stopped_dead' => ':days Tage lang kam dort keine Nachricht an.',
    'stopped_gone' => 'Der Empfänger hat geantwortet, dass es ihn nicht mehr gibt (410).',
    'stopped_then' => 'Dorthin wird nichts mehr gesendet, bis du sie wieder einschaltest. Was dazwischen passiert, wird nicht nachgeholt.',
    'open' => 'Hooks öffnen',
];
