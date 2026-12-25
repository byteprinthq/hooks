<?php

// What Hooks writes: messages to a channel on Zrzur and the mail about an address that was switched off.
return [
    'test' => '来自面板的测试消息',
    'server' => '服务器：:name',
    'who' => '操作者：:name',
    'about' => '对象：:name',
    'missed' => '此前略去的事件：:count',
    'stopped' => 'Hooks 关闭了一个地址：:name',
    'stopped_where' => '它指向 :host，属于 :server。',
    'stopped_dead' => ':days 天内没有消息送达那里。',
    'stopped_gone' => '接收方答复称它已不复存在（410）。',
    'stopped_then' => '在您重新开启之前，不会再向那里发送。期间发生的事不会补发。',
    'open' => '打开 Hooks',
];
