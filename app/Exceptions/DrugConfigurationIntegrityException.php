<?php

namespace App\Exceptions;

use RuntimeException;

class DrugConfigurationIntegrityException extends RuntimeException
{
    /**
     * @param array<int, string> $duplicateCodes
     */
    public function __construct(
        private readonly array $duplicateCodes,
        ?string $message = null
    ) {
        $codesList = implode(', ', $this->duplicateCodes);
        $resolvedMessage = $message
            ?? "Drug configuration integrity error: multiple records found for code(s): {$codesList}.";

        parent::__construct($resolvedMessage);
    }

    /**
     * @return array<int, string>
     */
    public function getDuplicateCodes(): array
    {
        return $this->duplicateCodes;
    }
}
