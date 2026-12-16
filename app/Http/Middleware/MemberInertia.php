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
            'trainingWorkspace' => fn (): ?string => $request->user('web')?->role?->canManageTraining()
                ? route('filament.workspace.resources.batch-training.index')
                : null,
        ];
    }
}
