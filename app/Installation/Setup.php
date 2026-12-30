<?php

namespace App\Installation;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\DemoDataService;
use App\Services\HolidayService;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/** The steps of the installer (installer/installer.php) that need the app itself. */
class Setup
{
    public function __construct(private DemoDataService $demo) {}

    /** @return array<string, string> key => name of the federal state */
    public function regions(): array
    {
        return array_map(fn (array $region) => $region[0], HolidayService::REGIONS);
    }

    /** @return list<string> messages, empty if everything is fine */
    public function checkAdmin(string $name, string $email, string $password): array
    {
        return Validator::make(['name' => $name, 'email' => $email, 'password' => $password], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', Password::defaults()],
        ], [], ['name' => 'Name', 'email' => 'E-Mail-Adresse', 'password' => 'Passwort'])->errors()->all();
    }

    /** @return list<string> */
    public function checkPassword(string $password): array
    {
        return Validator::make(['password' => $password], ['password' => ['required', Password::defaults()]], [], ['password' => 'Passwort'])
            ->errors()->all();
    }

    public function hash(string $password): string
    {
        return Hash::make($password);
    }

    /** The database is still empty here, so neither templates nor the demo mode can be asked. */
    public function sendTestMail(string $to): void
    {
        Event::forget(MessageSending::class);
        Mail::raw(
            "Hallo,\n\ndiese Testmail kommt vom Raumteiler-Installer. Wenn du sie liest, funktioniert der E-Mail-Versand.\n",
            fn ($message) => $message->to($to)->subject('Testmail von Raumteiler'),
        );
    }

    /**
     * Fills the database. Can be repeated if it was interrupted. "password" is a hash, "demo_password"
     * is plain text (null = no demo users).
     *
     * @param  array{house: string, region: string, name: string, email: string, password: string, demo: bool, demo_password: string|null}  $data
     */
    public function install(array $data): void
    {
        if (Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
            throw new RuntimeException(trim(Artisan::output()));
        }

        Setting::put(['house_name' => $data['house'], 'holiday_region' => $data['region']]);

        $admin = User::query()->firstOrNew(['email' => $data['email']]);
        $admin->forceFill([
            'name' => $data['name'], 'password' => $data['password'], 'role' => User::ROLE_ADMIN,
            'is_active' => true, 'email_verified_at' => now(),
        ])->save();

        if ($data['demo'] && ! $this->demo->loaded()) {
            // A new installation has no rooms and clubs yet. No demo admins: they'd have full access to real data.
            $result = $this->demo->load($admin, true, true, $data['demo_password']);
            ActivityLog::record('demo.loaded', null, [
                'bookings' => $result['bookings'], 'skipped' => $result['skipped'], 'users' => $result['users'],
            ]);
        }
    }
}
