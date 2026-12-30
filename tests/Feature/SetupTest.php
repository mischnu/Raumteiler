<?php

namespace Tests\Feature;

use App\Http\Middleware\RunDailyTasks;
use App\Installation\EnvFile;
use App\Installation\Setup;
use App\Models\Booking;
use App\Models\Setting;
use App\Models\User;
use App\Services\DemoDataService;
use Dotenv\Dotenv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;
use Tests\TestCase;

class SetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_env_file_keeps_special_characters(): void
    {
        $values = ['A' => 'p"a$s\\s ${B} #1\'', 'B' => '', 'C' => 'Schützenheim Süd', 'D' => '\\', 'E' => '\\n$'];

        $this->assertSame($values, Dotenv::parse(EnvFile::render($values)));
    }

    public function test_env_file_refuses_line_breaks(): void
    {
        $this->expectException(InvalidArgumentException::class);
        EnvFile::render(['A' => "x\nAPP_DEBUG=true"]);
    }

    public function test_admin_is_checked(): void
    {
        $setup = app(Setup::class);

        $this->assertSame([], $setup->checkAdmin('Mia', 'mia@example.org', 'long-enough'));
        $this->assertCount(3, $setup->checkAdmin('', 'mia', 'short'));
    }

    public function test_installs_without_demo_data_and_can_be_repeated(): void
    {
        $this->install();
        $this->install();

        $admin = User::query()->sole();
        $this->assertTrue($admin->isAdmin());
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('long-enough', $admin->password));
        $this->assertSame('Haus am See', Setting::get('house_name'));
        $this->assertSame('DE-NW', Setting::get('holiday_region'));
        $this->assertNull(app(DemoDataService::class)->loaded());
        $this->post('/login', ['email' => 'mia@example.org', 'password' => 'long-enough']);
        $this->assertAuthenticatedAs($admin);
    }

    public function test_installs_with_demo_data_but_never_demo_admins(): void
    {
        $this->install(['demo' => true, 'demo_password' => 'demo-password']);
        $bookings = Booking::query()->count();
        $this->install(['demo' => true, 'demo_password' => 'demo-password']);

        $this->assertGreaterThan(0, $bookings);
        $this->assertSame($bookings, Booking::query()->count());
        $this->assertGreaterThan(0, User::query()->where('is_demo', true)->count());
        $this->assertSame(1, User::query()->where('role', User::ROLE_ADMIN)->count());
    }

    public function test_test_mail(): void
    {
        app(Setup::class)->sendTestMail('mia@example.org');

        $this->assertCount(1, Mail::getSymfonyTransport()->messages());
    }

    public function test_daily_tasks_run_once_a_day_if_wanted(): void
    {
        $runs = 0;
        foreach (RunDailyTasks::TASKS as $task) {
            Artisan::command($task, function () use (&$runs) {
                $runs++;
            });
        }

        $this->get('/login');
        $this->assertSame(0, $runs);

        config(['app.daily_tasks_on_visit' => true]);
        $this->get('/login');
        $this->get('/login');
        $this->assertSame(count(RunDailyTasks::TASKS), $runs);

        $this->travel(1)->days();
        $this->get('/login');
        $this->assertSame(2 * count(RunDailyTasks::TASKS), $runs);
    }

    /** @param  array<string, mixed>  $data */
    private function install(array $data = []): void
    {
        app(Setup::class)->install([
            'house' => 'Haus am See', 'region' => 'DE-NW', 'name' => 'Mia', 'email' => 'mia@example.org',
            'password' => Hash::make('long-enough'), 'demo' => false, 'demo_password' => null, ...$data,
        ]);
    }
}
