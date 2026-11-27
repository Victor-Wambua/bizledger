<?php

use App\Http\Controllers\Api\V1Controller;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['throttle:120,1', 'api.token'])->group(function () {
    Route::get('/business', [V1Controller::class, 'business']);
    Route::get('/accounts', [V1Controller::class, 'accounts']);
    Route::get('/transactions', [V1Controller::class, 'transactions']);
    Route::post('/transactions/cash', [V1Controller::class, 'storeCash']);
    Route::get('/invoices', [V1Controller::class, 'invoices']);
    Route::post('/invoices', [V1Controller::class, 'storeInvoice']);
    Route::get('/reports/cash-flow', [V1Controller::class, 'cashFlow']);
    Route::get('/reports/income-expense', [V1Controller::class, 'incomeExpense']);
    Route::post('/assistant', [V1Controller::class, 'assistant']);
});
Route::get('/v1/openapi.yaml', fn () => response(file_get_contents(base_path('docs/openapi.yaml')), 200, ['Content-Type' => 'application/yaml']));
