<?php

use App\Http\Middleware\AdminAuth;
use App\Http\Middleware\ConnectedDevice;
use App\Http\Middleware\LocalOnlyAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // biar akses lewat HTTPS tunnel gak kena error Mixed Content di HP
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'admin.auth' => AdminAuth::class,
            'device.connected' => ConnectedDevice::class,
            'local.only' => LocalOnlyAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $first = collect($e->errors())->flatten()->first() ?: 'Data yang dikirim tidak valid.';

            return response()->json([
                'ok' => false,
                'message' => $first,
                'code' => 'VALIDATION_ERROR',
                'errors' => $e->errors(),
            ], 422);
        });

        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
            $message = $status >= 500
                ? 'Terjadi kesalahan pada server lokal. Silakan coba lagi.'
                : ($e->getMessage() ?: 'Permintaan tidak dapat diproses.');

            return response()->json([
                'ok' => false,
                'message' => $message,
                'code' => $status >= 500 ? 'SERVER_ERROR' : 'HTTP_ERROR',
            ], $status);
        });
    })->create();
