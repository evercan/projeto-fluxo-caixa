<?php

declare(strict_types=1);

namespace App\Application\Identity;

final readonly class VerifiedIdentity
{
    /** @param list<string> $scopes @param array<string,mixed> $claims */
    public function __construct(
        public string $subject,
        public string $accountId,
        public array $scopes,
        public array $claims,
    ) {
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }
}
