<?php

use App\Exceptions\DomainError;
use App\Exceptions\ForbiddenAction;
use App\Exceptions\PeriodLockedException;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\RequireMfa;
use App\Http\Middleware\ResolveBusiness;
use App\Services\Import\DuplicateFileException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['business' => ResolveBusiness::class, 'api.token' => AuthenticateApiToken::class, 'mfa' => RequireMfa::class]);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveBusiness::class);
        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $domain = [
            PeriodLockedException::class => 423,
            ForbiddenAction::class => 403,
            DuplicateFileException::class => 409,
            InvalidArgumentException::class => 422,
            DomainError::class => 422,
        ];
        $exceptions->render(function (Throwable $e, Request $request) use ($domain) {
            foreach ($domain as $class => $status) {
                if ($e instanceof $class) {
                    if ($request->is('api/*') || $request->expectsJson()) {
                        return response()->json(['error' => class_basename($e), 'message' => $e->getMessage()], $status);
                    }

                    return back()->withInput()->with('error', $e->getMessage());
                }
            }

            return null;
        });
    })->create();
