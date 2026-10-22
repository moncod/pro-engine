<?php

namespace App\Domain\Generation;

use RuntimeException;

final class PresetValidationException extends RuntimeException
{
    /** @param list<string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(implode(' ', $errors));
    }
}
