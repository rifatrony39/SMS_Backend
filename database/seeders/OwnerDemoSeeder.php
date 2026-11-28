<?php

namespace Database\Seeders;

use App\Models\School;
use App\Models\User;
use Illuminate\Database\Seeder;

class OwnerDemoSeeder extends Seeder
{
    public function run(): void
    {
        $school = School::firstOrCreate(
            ['code' => 'AL-HERA-01'],
            [
                'name' => 'My School',
                'domain' => 'alhera.sms.local',
                'subdomain' => 'alhera',
                'email' => 'owner@gmail.com',
                'phone' => '',
                'status' => 'active',
            ]
        );

        $users = [
            [
                'name' => 'School Owner',
                'email' => 'owner@gmail.com',
                'role' => 'school_owner',
                'permissions' => ['*'],
            ],
            [
                'name' => 'Platform Super Administrator',
                'email' => 'superadmin@gmail.com',
                'role' => 'super_admin',
                'permissions' => ['*'],
            ],
        ];

        foreach ($users as $u) {
            User::firstOrCreate(
                ['email' => $u['email']],
                [
                    'name' => $u['name'],
                    'password' => '12345678',
                    'role' => $u['role'],
                    'school_id' => $u['role'] === 'super_admin' ? null : $school->id,
                    'branch_id' => null,
                    'permissions' => $u['permissions'],
                    'is_active' => true,
                ]
            );
        }
    }
}
