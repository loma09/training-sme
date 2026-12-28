<?php

namespace App\Http\Middleware;

use App\Enums\TrainingRole;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Inertia\Middleware;

class MemberInertia extends Middleware
{
    protected $rootView = 'member.app';

    public function handle(Request $request, Closure $next)
    {
        // Direct visits from existing reminders use the signed-in user's panel.
        if ($request->isMethod('GET') && $request->routeIs('member.account', 'member.compliance', 'member.push', 'member.two-factor') && ! $request->inertia()) {
            $user = $request->user('web');
            $panelId = match ($user?->role) {
                TrainingRole::SuperAdmin => 'admin',
                TrainingRole::HrAdmin, TrainingRole::Sme => 'workspace',
                default => null,
            };
            if ($panelId && $user->canAccessPanel($panel = Filament::getPanel($panelId))) {
                $name = str_replace('member.', 'portal.', $request->route()->getName());

                return redirect()->to($panel->route($name, $request->query()));
            }
        }

        return parent::handle($request, $next);
    }

    public function rootView(Request $request): string
    {
        return $request->routeIs('filament.*.portal.*') ? 'filament.portal' : 'member.app';
    }

    public function share(Request $request): array
    {
        return parent::share($request) + [
            'insidePanel' => $request->routeIs('filament.*.portal.*'),
            'trainingNotice' => fn (): ?string => $request->session()->get('training_notice'),
            'portalRole' => fn (): ?string => $request->user()?->role?->value,
            'trainingWorkspace' => fn (): ?string => $request->user('web')?->role?->canManageTraining()
                ? route('filament.workspace.resources.batch-training.index')
                : null,
        ];
    }
}
