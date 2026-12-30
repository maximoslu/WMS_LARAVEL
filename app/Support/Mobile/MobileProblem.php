<?php

namespace App\Support\Mobile;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class MobileProblem extends HttpException
{
    public function __construct(int $status, public readonly string $problemCode, array $headers = [])
    {
        parent::__construct($status, headers: $headers);
    }
}
