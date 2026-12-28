<?php

declare(strict_types=1);

namespace Players\Pictures;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

/** Gets the pictures of one version, in the queue: nobody waits for thirty megabytes at a page. One at a time for the whole panel. */
final class Fetch implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;

    public int $tries = 1;

    /** Above what fetch() may need, below the time after which the queue would hand it out again (90). */
    public int $timeout = 80;

    public string $queue = 'standard';

    /** When a worker dies with it, the next one may come after this time. */
    public int $uniqueFor = 120;

    public function __construct(private readonly string $wish) {}

    public static function soon(string $wish): void
    {
        // Without a queue of its own a panel would do it before it answers. Then rather after.
        config('queue.default') === 'sync' ? self::dispatchAfterResponse($wish) : self::dispatch($wish);
    }

    public function handle(): void
    {
        gc_collect_cycles();
        Store::fetch($this->wish, microtime(true) + 55);
    }
}
