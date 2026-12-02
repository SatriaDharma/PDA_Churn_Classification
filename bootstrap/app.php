<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\NoStore;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => EnsureRole::class]);
        $middleware->web(append: [NoStore::class]);
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Unggahan melebihi post_max_size PHP: tampilkan pesan yang sama dengan batas 25 MB (TC-10).
        $exceptions->render(function (PostTooLargeException $e, Request $request) {
            return redirect()->back()->with('error', 'Ukuran file melebihi 25 MB. Unggah file CSV berukuran paling besar 25 MB.');
        });
    })->create();
