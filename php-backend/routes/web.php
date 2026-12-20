<?php

use App\Http\Controllers\Api\UploadController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'status' => 'ok',
    'message' => 'Uchaguzi360 API is running',
    'version' => '1.0.0',
]));

Route::get('/health', function () {
    $database = 'connected';
    $redis = 'connected';
    $healthy = true;

    try {
        DB::select('SELECT 1');
    } catch (Throwable $exception) {
        $database = 'error: '.$exception->getMessage();
        $healthy = false;
    }

    try {
        app('redis')->connection()->ping();
    } catch (Throwable) {
        $redis = 'unavailable';
    }

    return response()->json([
        'status' => $healthy ? 'healthy' : 'degraded',
        'database' => $database,
        'redis' => $redis,
        'version' => '1.0.0',
    ], $healthy ? 200 : 503);
});

Route::get('/health/live', fn () => response()->json(['status' => 'ok']));

Route::get('/health/ready', function () {
    $redis = 'connected';
    try {
        DB::select('SELECT 1');
    } catch (Throwable) {
        return response()->json(['status' => 'degraded', 'database' => 'unavailable', 'redis' => 'unknown'], 503);
    }

    try {
        app('redis')->connection()->ping();
    } catch (Throwable) {
        $redis = 'unavailable';
    }

    return response()->json(['status' => $redis === 'connected' ? 'ready' : 'degraded', 'database' => 'connected', 'redis' => $redis]);
});

Route::get('/uploads/{path}', [UploadController::class, 'show'])
    ->where('path', '.*')
    ->middleware(['auth.session', 'auth.throttle:default']);
