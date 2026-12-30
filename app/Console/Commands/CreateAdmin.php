<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Legt den ersten Admin an (z. B. nach dem Deployment per SSH).
 */
class CreateAdmin extends Command
{
    protected $signature = 'raumteiler:admin {email?} {--name=}';

    protected $description = 'Legt einen Administrator an oder macht einen bestehenden Benutzer zum Admin';

    public function handle(): int
    {
        $email = $this->argument('email') ?: text('E-Mail-Adresse', required: true);

        if ($user = User::query()->where('email', $email)->first()) {
            $user->forceFill(['role' => User::ROLE_ADMIN, 'is_active' => true])->save();
            $this->info("{$email} ist jetzt Admin.");

            return self::SUCCESS;
        }

        $name = $this->option('name') ?: text('Name', required: true);
        $pass = password('Passwort', required: true);

        $validator = Validator::make(['email' => $email, 'password' => $pass], [
            'email' => ['email'],
            'password' => [Password::defaults()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $pass]);
        $user->forceFill(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()])->save();
        $this->info("Admin {$email} angelegt.");

        return self::SUCCESS;
    }
}
