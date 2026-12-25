<?php

declare(strict_types=1);

namespace Hooks;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Goes through the queue once a minute while the health address is on. When it stops arriving, the queue stands still. */
final class Beat implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public int $tries = 1;

    public string $queue = 'standard';

    public function handle(): void
    {
        Marks::put('beat', time());
    }
}
