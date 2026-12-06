<?php

namespace App\Console\Commands;

use App\Models\Owner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

#[Signature('sparkle:create-owner')]
#[Description('Create an owner account')]
class CreateOwner extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = $this->ask('Owner email');
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL) || Owner::query()->where('email', $email)->exists()) {
            $this->error('Enter a valid, unused email address.');

            return self::FAILURE;
        }
        $password = $this->secret('Owner password');
        if (! is_string($password) || strlen($password) < 10) {
            $this->error('Use a password with at least 10 characters.');

            return self::FAILURE;
        }
        Owner::query()->create(['email' => $email, 'password' => Hash::make($password)]);
        $this->info('Owner created.');

        return self::SUCCESS;
    }
}
