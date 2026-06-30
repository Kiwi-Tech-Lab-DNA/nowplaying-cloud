<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

#[Signature('admin:create {email : Login email} {--name=Admin : Display name} {--password= : Password (prompted if omitted)}')]
#[Description('Create or update a dashboard login user (web session guard).')]
class AdminCreate extends Command
{
    /** Bootstrap a dashboard operator. Reruns just reset the password (updateOrCreate). */
    public function handle(): int
    {
        $password = $this->option('password') ?: $this->secret('Password');
        if (! $password) {
            $this->error('A password is required.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $this->argument('email')],
            ['name' => $this->option('name'), 'password' => Hash::make($password)],
        );

        $this->info("Dashboard user #{$user->id} <{$user->email}> ready.");

        return self::SUCCESS;
    }
}
