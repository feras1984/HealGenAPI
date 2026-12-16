<?php

namespace App\Exceptions;

use RuntimeException;

class UnknownDrugCodeException extends RuntimeException
{
    /**
     * @param array<int, string> $unknownCodes
     */
    public function __construct(
        private readonly array $unknownCodes,
        ?string $message = null
    ) {
        $codesList = implode(', ', $this->unknownCodes);
        $resolvedMessage = $message
            ?? "Import rejected: unconfigured drug code(s): {$codesList}.";

        parent::__construct($resolvedMessage);
    }

    /**
     * @return array<int, string>
     */
    public function getUnknownCodes(): array
    {
        return $this->unknownCodes;
    }
}
