<?php

namespace App\Http\Middleware;

use App\Enums\TrainingRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMember
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->role === TrainingRole::Member, 403);

        return $next($request);
    }
}
