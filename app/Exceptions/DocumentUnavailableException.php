<?php

namespace App\Exceptions;

use RuntimeException;

/** A customer document (CustomerDocumentService) that cannot be made right now. */
class DocumentUnavailableException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $missingTemplate = false)
    {
        parent::__construct($message);
    }
}
