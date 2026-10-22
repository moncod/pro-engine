<?php

namespace App\Domain\Generation;

interface PresetRenderer
{
    public function id(): string;

    public function version(): string;

    /** @param array<string, mixed> $input */
    public function validate(array $input, bool $maintainerValidation = false): void;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public function render(array $input, bool $maintainerValidation = false): array;
}
