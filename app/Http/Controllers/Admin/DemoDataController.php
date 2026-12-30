<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Services\DemoDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class DemoDataController extends Controller
{
    public function __construct(private DemoDataService $demo) {}

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'rooms' => ['boolean'],
            'clubs' => ['boolean'],
            'users' => ['boolean'],
            'admins' => ['boolean'],
        ]);
        $withUsers = $request->boolean('users');
        if ($withUsers) {
            $request->validate(['password' => ['required', 'string', Password::defaults()]]);
        }
        if ($this->demo->loaded()) {
            throw ValidationException::withMessages(['demo' => 'Es sind schon Demo-Daten geladen. Lösche sie zuerst.']);
        }

        if ($withUsers && ! $request->boolean('clubs') && ! Club::query()->exists()) {
            throw ValidationException::withMessages(['users' => 'Demo-Benutzer brauchen einen Verein. Leg die Demo-Vereine mit an.']);
        }

        $result = $this->demo->load(
            $request->user(),
            $request->boolean('rooms'),
            $request->boolean('clubs'),
            $withUsers ? $request->string('password')->toString() : null,
            $request->boolean('admins'),
        );
        ActivityLog::record('demo.loaded', null, [
            'bookings' => $result['bookings'], 'skipped' => $result['skipped'], 'users' => $result['users'],
        ]);

        return back()->with('success', "Demo-Daten geladen: {$result['bookings']} Termine"
            .($withUsers ? ", {$result['users']} Benutzer" : '').'.'
            .($result['skipped'] ? " {$result['skipped']} Termine wurden ausgelassen, weil der Zeitraum schon belegt ist." : '')
            .($result['existing'] ? ' Unverändert, weil schon vorhanden: '.implode(', ', $result['existing']).'.' : ''));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // Otherwise the account would delete itself, and possibly be the last admin
        if ($request->user()->is_demo) {
            throw ValidationException::withMessages(['demo' => 'Als Demo-Benutzer kannst du die Demo-Daten nicht löschen. Melde dich dafür mit deinem eigenen Konto an.']);
        }

        $kept = $this->demo->delete();
        $names = [...$kept['rooms'], ...$kept['clubs']];
        ActivityLog::record('demo.deleted', null, ['kept' => $names]);

        return back()->with('success', 'Demo-Daten gelöscht.'
            .($names ? ' Behalten, weil inzwischen in Benutzung: „'.implode('“, „', $names).'“.' : ''));
    }
}
