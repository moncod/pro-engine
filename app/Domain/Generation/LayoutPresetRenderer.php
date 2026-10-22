<?php

namespace App\Domain\Generation;

interface LayoutPresetRenderer
{
    public function id(): string;

    public function version(): string;

    /**
     * @param  array<string, string>  $files
     * @return array<string, string>
     */
    public function apply(array $files, bool $restrictedValidation = false): array;
}
