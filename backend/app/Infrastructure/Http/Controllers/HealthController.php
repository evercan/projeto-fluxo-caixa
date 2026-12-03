<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

final class HealthController
{
    public function live(): array
    {
        return ['status' => 'ok'];
    }

    public function ready(): array
    {
        try {
            DB::select('select 1');
        } catch (Throwable $exception) {
            throw new HttpException(503, 'A required dependency is unavailable.', $exception);
        }

        return ['status' => 'ready'];
    }
}
