<?php

// What Hooks writes: messages to a channel on Zrzur and the mail about an address that was switched off.
return [
    'test' => 'Message d’essai du panel',
    'server' => 'Serveur : :name',
    'who' => 'Par : :name',
    'about' => 'Quoi : :name',
    'missed' => 'Événements omis avant celui-ci : :count',
    'stopped' => 'Hooks a désactivé une adresse : :name',
    'stopped_where' => 'Elle menait à :host et appartient à :server.',
    'stopped_dead' => 'Aucun message n’y est arrivé pendant :days jours.',
    'stopped_gone' => 'Le destinataire a répondu qu’il n’existe plus (410).',
    'stopped_then' => 'Plus rien n’y est envoyé tant que vous ne la réactivez pas. Ce qui se passe entre-temps ne sera pas envoyé plus tard.',
    'open' => 'Ouvrir Hooks',
];
