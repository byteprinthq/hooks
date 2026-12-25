<?php

declare(strict_types=1);

namespace Hooks;

use InvalidArgumentException;

/** What other extensions tell of themselves. docs/for-extensions.md */
final class Offers
{
    /** @var array<string, array{by: string, texts: array<string, string>, owner: bool, example: array<string, mixed>}> */
    private array $all = [];

    /**
     * @param array<string, string> $texts one sentence for each language, "en" at least
     * @param array<string, mixed> $example what "about" looks like
     * @param bool $owner whether the owner of the server it is about may hear of it
     */
    public function add(string $extension, string $name, array $texts, array $example = [], bool $owner = false): self
    {
        if (preg_match('/^[a-z][a-z0-9-]{1,40}$/', $extension) !== 1 || in_array($extension, ['panel', 'server', 'admin', 'user', 'auth', 'hooks'], true) || preg_match('/^[a-z][a-z0-9.-]{1,60}$/', $name) !== 1 || ($texts['en'] ?? '') === '') {
            throw new InvalidArgumentException("Hooks: $extension:$name cannot be offered.");
        }
        $this->all["$extension:$name"] = ['by' => $extension, 'texts' => $texts, 'owner' => $owner, 'example' => $example];

        return $this;
    }

    /** @return array<string, array{by: string, texts: array<string, string>, owner: bool, example: array<string, mixed>}> */
    public function all(): array
    {
        return $this->all;
    }
}
