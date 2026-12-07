<?php

declare(strict_types=1);

use App\Domains\Accounting\Exceptions\LedgerException;
use App\Domains\Documents\Exceptions\DocumentValidationException;
use App\Domains\Integrations\Exceptions\IntegrationException;
use App\Http\Middleware\AttachCorrelationId;
use App\Http\Middleware\HandleInertiaRequests;
use App\Support\Http\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AttachCorrelationId::class);
        $middleware->statefulApi();
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/');
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApiRequest = static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson();

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error('Validation failed.', $e->errors(), $e->status);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error('Unauthenticated.', [], 401);
        });

        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error('This action is unauthorized.', [], 403);
        });

        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error('Resource not found.', [], 404);
        });

        $exceptions->render(function (TooManyRequestsHttpException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error('Too many requests.', [], 429);
        });

        $exceptions->render(function (LedgerException $e, Request $request) use ($isApiRequest) {
            if ($isApiRequest($request)) {
                return ApiResponse::error($e->getMessage(), ['ledger' => [$e->getMessage()]], 422);
            }

            return back()->withErrors(['ledger' => $e->getMessage()]);
        });

        $exceptions->render(function (IntegrationException $e, Request $request) use ($isApiRequest) {
            if ($isApiRequest($request)) {
                return ApiResponse::error($e->getMessage(), ['integration' => [$e->getMessage()]], 422);
            }

            return redirect('/integrations')->withErrors(['integration' => $e->getMessage()]);
        });

        $exceptions->render(function (DocumentValidationException $e, Request $request) use ($isApiRequest) {
            if ($isApiRequest($request)) {
                return ApiResponse::error($e->getMessage(), ['file' => [$e->getMessage()]], 422);
            }

            return back()->withErrors(['file' => $e->getMessage()]);
        });
    })->create();
