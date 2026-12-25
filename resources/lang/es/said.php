<?php

// What Hooks writes: messages to a channel on Zrzur and the mail about an address that was switched off.
return [
    'test' => 'Mensaje de prueba del panel',
    'server' => 'Servidor: :name',
    'who' => 'Por: :name',
    'about' => 'Qué: :name',
    'missed' => 'Eventos omitidos antes de este: :count',
    'stopped' => 'Hooks desactivó una dirección: :name',
    'stopped_where' => 'Llevaba a :host y pertenece a :server.',
    'stopped_dead' => 'Durante :days días no llegó allí ningún mensaje.',
    'stopped_gone' => 'El receptor respondió que ya no existe (410).',
    'stopped_then' => 'No se envía nada más allí hasta que la actives de nuevo. Lo que ocurra entretanto no se envía después.',
    'open' => 'Abrir Hooks',
];
