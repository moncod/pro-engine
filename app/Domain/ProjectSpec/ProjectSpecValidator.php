<?php

namespace App\Domain\ProjectSpec;

use InvalidArgumentException;
use Opis\JsonSchema\Validator;

final class ProjectSpecValidator
{
    /** @param array<string, mixed> $snapshot */
    public function validate(array $snapshot): void
    {
        $schemaBytes = file_get_contents(base_path('packages/project-spec/v1/schema.json'));
        if ($schemaBytes === false) {
            throw new InvalidArgumentException('ProjectSpec schema could not be read.');
        }
        $schema = json_decode($schemaBytes, false, 512, JSON_THROW_ON_ERROR);
        $data = json_decode(json_encode($snapshot, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR);
        $result = (new Validator)->validate($data, $schema);

        if (! $result->isValid()) {
            throw new InvalidArgumentException('ProjectSpec does not satisfy schema v1.');
        }
    }
}
