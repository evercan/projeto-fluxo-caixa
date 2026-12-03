<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Middleware;

use App\Application\Identity\VerifiedIdentity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class RequireScope
{
    public function handle(Request $request, Closure $next, string $scope): mixed
    {
        $identity = $request->attributes->get('identity');
        if (! $identity instanceof VerifiedIdentity || ! $identity->hasScope($scope)) {
            throw new HttpException(403, 'The required scope is missing.');
        }

        return $next($request);
    }
}
