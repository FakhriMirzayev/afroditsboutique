<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->redirectGuestsTo(function () {
            return route('admin.login');
        });

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Rate-limit hits (throttle middleware): answer in Azerbaijani in the
        // shape each caller already understands instead of a bare English 429.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {

            $message = 'Çox sayda sorğu göndərildi. Bir az sonra yenidən cəhd edin.';

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 429, $e->getHeaders());
            }

            if ($request->routeIs('admin.login.post')) {
                return back()->withErrors(['email' => $message])->onlyInput('email');
            }

            return null;
        });
    })->create();