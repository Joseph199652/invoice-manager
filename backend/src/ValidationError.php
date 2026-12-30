<?php

class ValidationError extends Exception
{
    /** @param array<string, string> $errors one message per field */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Invalid input');
    }
}
