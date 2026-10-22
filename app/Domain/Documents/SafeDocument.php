<?php

namespace App\Domain\Documents;

final readonly class SafeDocument
{
    public function __construct(public string $bytes, public string $mediaType, public string $extension) {}
}
