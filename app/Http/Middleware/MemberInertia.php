<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class MemberInertia extends Middleware
{
    protected $rootView = 'member.app';

    public function share(Request $request): array
    {
        return parent::share($request) + [
            'trainingNotice' => fn (): ?string => $request->session()->get('training_notice'),
            'portalRole' => fn (): ?string => $request->user()?->role?->value,
            'trainingWorkspace' => fn (): ?string => $request->user('web')?->role?->canManageTraining()
                ? route('filament.workspace.resources.batch-training.index')
                : null,
        ];
    }
}
