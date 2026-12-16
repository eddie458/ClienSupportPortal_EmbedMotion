<?php

use App\Http\Middleware\PortalSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [PortalSession::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/login');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $error) =>
            $request->is('api/*') || $request->expectsJson());
        $exceptions->render(function (Illuminate\Auth\AuthenticationException $error, Request $request) {
            return $request->is('api/*')
                ? response()->json(['message' => __('portal.http.401')], 401)
                : null;
        });
        $exceptions->render(function (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $error->getStatusCode();
            $key = 'portal.http.'.$status;
            $message = in_array($status, [401, 403, 404, 413, 419, 429], true)
                ? __($key) : ($error->getMessage() ?: __($key));

            return response()->json(['message' => $message], $status, $error->getHeaders());
        });
    })
    ->create();
