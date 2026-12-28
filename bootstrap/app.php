<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $proxies = env('TRUSTED_PROXIES');

        $middleware->trustProxies(
            at: $proxies === '*' ? '*' : ($proxies ? array_map('trim', explode(',', $proxies)) : []),
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ThrottleRequestsException $error, Request $request) {
            if (! $request->header('X-Inertia')) {
                return null;
            }

            $form = match ($request->route()?->getName()) {
                'member.login' => to_route('login'),
                'member.two-factor.save', 'member.two-factor.recovery' => to_route('member.two-factor'),
                'member.password.store' => to_route('member.password.setup'),
                'member.recovery.send' => to_route('member.recovery.request'),
                'member.recovery.update' => str_starts_with(url()->previous(), url('/member/reset-kata-sandi').'/')
                    ? back() : to_route('member.recovery.request'),
                'member.push.save' => to_route('member.push'),
                default => null,
            };
            $seconds = max(1, (int) ($error->getHeaders()['Retry-After'] ?? 60));

            return $form?->withErrors(['throttle' => "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik."]);
        });
    })->create();
