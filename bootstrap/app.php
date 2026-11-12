<?php

use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Core\Presentation\Http\Middleware\AssignCorrelationId;
use App\Modules\Core\Presentation\Http\Middleware\HandleInertiaRequests;
use App\Modules\Core\Presentation\Http\Middleware\SecurityHeaders;
use App\Modules\Core\Presentation\Http\Middleware\SetLocale;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignCorrelationId::class);
        $middleware->web(append: [
            SetLocale::class,
            HandleInertiaRequests::class,
            SecurityHeaders::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Business-rule violations: JSON 422 for the API, flash error for Inertia pages.
        $exceptions->render(function (BusinessRuleException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error($e->getMessage(), 422, $e->errorCode);
            }

            return back()->with('error', $e->getMessage());
        });

        // Provider failures reaching an HTTP request (e.g. usage limit, not configured).
        $exceptions->render(function (IntegrationException $e, Request $request) {
            $status = $e->retryable ? 503 : 422;
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::error($e->getMessage(), $status, $e->errorType);
            }

            return back()->with('error', $e->getMessage());
        });

        $exceptions->dontFlash(['password', 'password_confirmation', 'current_password']);
    })->create();
