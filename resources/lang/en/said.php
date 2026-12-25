<?php

// What Hooks writes: messages to a channel on Zrzur and the mail about an address that was switched off.
return [
    'test' => 'Trial message from the panel',
    'server' => 'Server: :name',
    'who' => 'By: :name',
    'about' => 'What: :name',
    'missed' => 'Events left out before this one: :count',
    'stopped' => 'Hooks switched an address off: :name',
    'stopped_where' => 'It led to :host and belongs to :server.',
    'stopped_dead' => 'No message arrived there for :days days.',
    'stopped_gone' => 'The receiver answered that it is gone for good (410).',
    'stopped_then' => 'Nothing more is sent there until you switch it on again. What happens in between is not sent later.',
    'open' => 'Open Hooks',
];
