<?php

namespace App\Platform;

use RuntimeException;

/** A change that is not allowed; the message is written for the person who asked for it. */
class PlatformProblem extends RuntimeException
{
    /** @param ?string $field the form field it is about */
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
