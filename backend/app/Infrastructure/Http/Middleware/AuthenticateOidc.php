<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Middleware;

use App\Application\Identity\AccessTokenVerifier;
use App\Application\Identity\IdentityProviderUnavailable;
use App\Application\Identity\InvalidAccessToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

final readonly class AuthenticateOidc
{
    public function __construct(private AccessTokenVerifier $verifier)
    {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        $token = $request->bearerToken();
        if ($token === null || $token === '') {
            throw new HttpException(401, 'A valid access token is required.');
        }

        try {
            $identity = $this->verifier->verify($token);
        } catch (InvalidAccessToken $exception) {
            throw new HttpException(401, 'The access token is invalid or expired.', $exception);
        } catch (IdentityProviderUnavailable $exception) {
            throw new HttpException(503, 'Identity verification is temporarily unavailable.', $exception);
        }

        $request->attributes->set('identity', $identity);
        $request->attributes->set('account_id', $identity->accountId);

        return $next($request);
    }
}
