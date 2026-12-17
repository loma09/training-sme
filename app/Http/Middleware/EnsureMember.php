<?php

namespace App\Http\Middleware;

use App\Enums\TrainingRole;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $role = $request->user()?->role;

        if ($role === TrainingRole::SuperAdmin && $request->isMethod('GET')) {
            return Inertia::location(route('filament.admin.pages.dashboard'));
        }

        if ($role === TrainingRole::Manager && $request->routeIs('member.index')) {
            return to_route('member.team');
        }

        abort_unless(in_array($role, TrainingRole::learnerRoles(), true), 403);

        return $next($request);
    }
}
