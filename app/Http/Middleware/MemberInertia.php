<?php

namespace App\Http\Middleware;

use Inertia\Middleware;

class MemberInertia extends Middleware
{
    protected $rootView = 'member.app';
}
