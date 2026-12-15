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
        $user = $request->user();

        if ($user?->deactivated_at !== null) {
            auth()->guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        abort_unless($user?->role === TrainingRole::Member, 403);

        return $next($request);
    }
}
