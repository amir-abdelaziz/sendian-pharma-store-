<?php

namespace App\Exceptions;

use RuntimeException;

/** A request that is well-formed but not allowed by a business rule. Message is user-safe and translated. */
class BusinessRuleException extends RuntimeException
{
    /** @param array<string, mixed> $context */
    public function __construct(string $message, public readonly string $reasonCode = 'rule', public readonly array $context = [])
    {
        parent::__construct($message);
    }
}
