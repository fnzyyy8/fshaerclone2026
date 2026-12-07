<?php

namespace App\Exceptions;

use RuntimeException;

/** A business rule was broken (e.g. reff ID already used). The message is shown to the user as is. */
class BusinessException extends RuntimeException
{
    public function __construct(string $message, private readonly int $status = 409)
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }
}
