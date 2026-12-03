<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\View\View;

final class ApiDocumentationController
{
    public function show(): View
    {
        return view('api.documentation');
    }

    public function openapi(): Response
    {
        $specificationPath = base_path('../docs/api/openapi.yaml');
        if (! is_file($specificationPath) || ! is_readable($specificationPath)) {
            abort(503, 'The OpenAPI specification is unavailable.');
        }

        $specification = file_get_contents($specificationPath);
        if ($specification === false) {
            abort(503, 'The OpenAPI specification is unavailable.');
        }

        return response($specification, 200, [
            'Content-Type' => 'application/yaml; charset=utf-8',
            'Cache-Control' => 'no-store, max-age=0',
        ]);
    }
}
