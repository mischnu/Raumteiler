<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Room;
use App\Models\Setting;
use App\Services\DemoDataService;
use App\Services\HolidayService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function edit(DemoDataService $demo): Response
    {
        return Inertia::render('admin/Settings', [
            'settings' => Setting::allSettings(),
            'holidaySources' => HolidayService::SOURCES,
            'holidayRegions' => collect(HolidayService::REGIONS)->map(fn ($r) => $r[0]),
            'demo' => $demo->loaded(),
            'hasRooms' => Room::query()->active()->exists(),
            'hasClubs' => Club::query()->exists(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'house_name' => ['required', 'string', 'max:150'],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'notification_email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:300'],
            'imprint' => ['nullable', 'string', 'max:20000'],
            'privacy' => ['nullable', 'string', 'max:50000'],
            'whole_house_price_per_hour' => ['nullable', 'numeric', 'min:0'],
            'whole_house_price_per_day' => ['nullable', 'numeric', 'min:0'],
            'whole_house_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'holiday_source' => ['required', Rule::in(array_keys(HolidayService::SOURCES))],
            'holiday_region' => ['required', Rule::in(array_keys(HolidayService::REGIONS))],
            'holiday_school' => ['boolean'],
            'request_retention_days' => ['required', 'integer', 'min:7', 'max:3650'],
            'max_booking_days_ahead' => ['required', 'integer', 'min:7', 'max:1825'],
        ]);

        $data['holiday_school'] = $request->boolean('holiday_school') ? '1' : '0';
        Setting::put(array_map(fn ($v) => $v === null ? '' : (string) $v, $data));
        ActivityLog::record('settings.updated', null, ['keys' => array_keys($data)]);

        return back()->with('success', 'Einstellungen gespeichert.');
    }
}
