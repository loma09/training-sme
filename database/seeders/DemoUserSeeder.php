<?php

namespace Database\Seeders;

use App\Enums\TrainingRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        $password = config('demo.password');

        if (! app()->environment('local', 'testing') || ! is_string($password) || strlen($password) < 12) {
            throw new RuntimeException('Akun demo memerlukan lingkungan lokal atau pengujian dan kata sandi minimal 12 karakter.');
        }

        $accounts = [
            'super-admin' => ['Super Admin', TrainingRole::SuperAdmin],
            'hr' => ['HR Admin', TrainingRole::HrAdmin],
            'sme' => ['SME', TrainingRole::Sme],
            'member' => ['Member', TrainingRole::Member],
            'manager' => ['Atasan', TrainingRole::Manager],
        ];

        foreach ($accounts as $account => [$name, $role]) {
            $user = User::firstOrNew(['email' => "$account@training-sme.test"]);

            if (! $user->exists) {
                $user->name = "$name Demo";
                $user->role = $role;
                $user->password = $password;
                $user->save();
            }
        }
    }
}
