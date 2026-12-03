<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'service' => 'fluxo-caixa-api',
        'status' => 'ok',
        'api' => '/api/v1',
    ]);
});
