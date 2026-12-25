<?php

return [
    'server' => [
        'hooks' => [
            'create' => '在 Hooks 中添加了地址 ":name"',
            'update' => '更改了 Hooks 的地址 ":name"',
            'delete' => '从 Hooks 删除了地址 ":name"',
            'on' => '开启了 Hooks 的地址 ":name"',
            'off' => '关闭了 Hooks 的地址 ":name"',
            'stopped' => 'Hooks 关闭了地址 ":name"，因为消息无法送达',
            'key-new' => '为 Hooks 的地址 ":name" 生成了新密钥',
            'key-end' => '停用了 Hooks 的地址 ":name" 的旧密钥',
        ],
    ],
    'admin' => [
        'hooks' => [
            'create' => '在 Hooks 中添加了地址 ":name"',
            'update' => '更改了 Hooks 的地址 ":name"',
            'delete' => '从 Hooks 删除了地址 ":name"',
            'on' => '开启了 Hooks 的地址 ":name"',
            'off' => '关闭了 Hooks 的地址 ":name"',
            'stopped' => 'Hooks 关闭了地址 ":name"，因为消息无法送达',
            'key-new' => '为 Hooks 的地址 ":name" 生成了新密钥',
            'key-end' => '停用了 Hooks 的地址 ":name" 的旧密钥',
            'well-off' => '关闭了“一切是否正常”地址',
            'well-key' => '开放了带密钥的“一切是否正常”地址',
            'well-word' => '向所有人开放了“一切是否正常”地址',
            'well-renew' => '为“一切是否正常”地址生成了新密钥',
        ],
    ],
];
