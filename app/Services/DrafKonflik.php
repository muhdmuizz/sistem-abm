<?php

namespace App\Services;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Only already-authorised, relevant draft information may accompany a conflict. */
final class DrafKonflik extends HttpException
{
    public function __construct(string $message, public readonly array $conflicts = [])
    {
        parent::__construct(409, $message);
    }
}
