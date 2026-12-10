<?php

use App\Http\Middleware\EnsureAuthorizedProfile;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxies = trim((string) env('TRUSTED_PROXIES', ''));
        if ($trustedProxies !== '') {
            $proxies = $trustedProxies === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $trustedProxies))));

            if ($proxies !== []) {
                $middleware->trustProxies(at: $proxies);
            }
        }

        $middleware->append(SecurityHeaders::class);
        $middleware->authenticateSessions();

        $middleware->web(append: [
            EnsureAuthorizedProfile::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'perfil.autorizado' => EnsureAuthorizedProfile::class,
        ]);

        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo(static function (Request $request): string {
            /** @var User|null $user */
            $user = $request->user();

            if ($user === null) {
                return '/login';
            }

            return EnsureAuthorizedProfile::rutaInicioPara($user);
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            if ($response->getStatusCode() === 403 && ! ($request->is('api/*') || $request->expectsJson())) {
                /** @var User|null $user */
                $user = $request->user();
                $rutaInicio = ($user !== null && $user->canonicalRole() !== null)
                    ? EnsureAuthorizedProfile::rutaInicioPara($user)
                    : '/login';

                return Inertia::render('Errors/Forbidden', [
                    'rutaSolicitada' => '/'.ltrim($request->path(), '/'),
                    'rolActual' => $user?->canonicalRole() ?? 'Sin perfil autorizado',
                    'rutaInicio' => $rutaInicio,
                ])->toResponse($request)->setStatusCode(403);
            }

            return $response;
        });
    })->create();
