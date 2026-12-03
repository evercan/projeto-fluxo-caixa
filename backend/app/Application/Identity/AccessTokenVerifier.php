<?php

declare(strict_types=1);

namespace App\Application\Identity;

interface AccessTokenVerifier
{
    public function verify(string $token): VerifiedIdentity;
}
