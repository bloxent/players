<?php

declare(strict_types=1);

namespace Players;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Something cannot be done. The message is a word the page has a sentence for (resources/lang, "stop"). */
final class Refused extends RuntimeException
{
    public function __construct(string $word, public readonly int $status = 409, public readonly string $about = '')
    {
        parent::__construct($word);
    }

    /** Where no route of ours catches it, the panel would call it an unexpected error. */
    public function render(): JsonResponse
    {
        return new JsonResponse(['stop' => $this->getMessage(), 'about' => $this->about, 'message' => "Not done: {$this->getMessage()}"], $this->status);
    }

    /** Nothing broke: it does not belong into the panel's log. */
    public function report(): bool
    {
        return true;
    }
}
