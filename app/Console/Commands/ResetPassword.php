<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Setzt das Passwort eines Benutzers direkt auf dem Server zurück
 * (z. B. wenn der E-Mail-Versand nicht funktioniert).
 */
class ResetPassword extends Command
{
    protected $signature = 'raumteiler:password {email?}';

    protected $description = 'Setzt das Passwort eines Benutzers zurück und beendet seine Sitzungen';

    public function handle(): int
    {
        $email = $this->argument('email') ?: text('E-Mail-Adresse', required: true);
        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $this->error("Kein Benutzer mit der E-Mail-Adresse {$email} gefunden.");

            return self::FAILURE;
        }

        $pass = password('Neues Passwort', required: true);
        $confirm = password('Passwort wiederholen', required: true);

        if ($pass !== $confirm) {
            $this->error('Die Passwörter stimmen nicht überein.');

            return self::FAILURE;
        }

        $validator = Validator::make(['password' => $pass], ['password' => [Password::defaults()]]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user->forceFill(['password' => $pass, 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();

        $this->info("Passwort für {$email} wurde geändert.");

        return self::SUCCESS;
    }
}
