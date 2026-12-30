<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/Users', [
            'users' => User::query()
                ->with('club:id,name,short_name')
                ->withCount(['passkeys', 'socialAccounts'])
                ->orderBy('name')
                ->get()
                ->map(fn (User $u) => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'phone' => $u->phone,
                    'role' => $u->role,
                    'club_id' => $u->club_id,
                    'club' => $u->club?->label(),
                    'is_active' => $u->is_active,
                    'last_login_at' => $u->last_login_at?->toIso8601String(),
                    'passkeys_count' => $u->passkeys_count,
                    'social_accounts_count' => $u->social_accounts_count,
                ]),
            'invitations' => Invitation::query()
                ->whereNull('accepted_at')
                ->with(['inviter:id,name', 'club:id,name,short_name'])
                ->latest()
                ->get()
                ->map(fn (Invitation $i) => [
                    'id' => $i->id,
                    'name' => $i->name,
                    'email' => $i->email,
                    'role' => $i->role,
                    'club' => $i->club?->label(),
                    'expires_at' => $i->expires_at->toIso8601String(),
                    'expired' => $i->expires_at->isPast(),
                    'inviter' => $i->inviter?->name,
                ]),
            'clubs' => Club::query()->ordered()->get(['id', 'name', 'short_name']),
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')],
            ...$this->roleRules(),
        ], ['email.unique' => 'Für diese E-Mail-Adresse existiert bereits ein Konto.', ...$this->roleMessages()]);
        $data['club_id'] ??= null;

        Invitation::query()->where('email', $data['email'])->whereNull('accepted_at')->delete();

        $invitation = new Invitation([...$data, 'invited_by' => $request->user()->id]);
        $token = $invitation->regenerateToken();
        $invitation->save();

        Notification::route('mail', $invitation->email)->notify(new InvitationNotification($invitation, $token));
        ActivityLog::record('invitation.sent', $invitation, ['email' => $invitation->email, 'role' => $invitation->role]);

        return back()->with('success', "Einladung an {$invitation->email} verschickt.");
    }

    public function resendInvitation(Invitation $invitation): RedirectResponse
    {
        abort_if($invitation->accepted_at !== null, 404);
        $token = $invitation->regenerateToken();
        $invitation->save();
        Notification::route('mail', $invitation->email)->notify(new InvitationNotification($invitation, $token));

        return back()->with('success', 'Einladung erneut verschickt.');
    }

    public function revokeInvitation(Invitation $invitation): RedirectResponse
    {
        $invitation->delete();

        return back()->with('success', 'Einladung zurückgezogen.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            ...$this->roleRules(),
            'is_active' => ['required', 'boolean'],
        ], $this->roleMessages());
        $data['club_id'] ??= null;

        $this->guardLastAdmin($user, $data['role'] !== User::ROLE_ADMIN || ! $data['is_active']);

        $user->forceFill($data)->save();
        ActivityLog::record('user.updated', $user, $data);

        if (! $user->is_active) {
            // Alle Sitzungen des Kontos beenden.
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        return back()->with('success', 'Benutzer gespeichert.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => 'Du kannst dein eigenes Konto hier nicht löschen.']);
        }
        $this->guardLastAdmin($user, true);

        ActivityLog::record('user.deleted', null, ['email' => $user->email]);
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->delete();

        return back()->with('success', 'Benutzer gelöscht. Seine Buchungen bleiben erhalten.');
    }

    /**
     * Mitglieder und Genehmiger gehören genau einem Verein an; Admins optional.
     *
     * @return array<string, mixed>
     */
    private function roleRules(): array
    {
        return [
            'role' => ['required', Rule::in(User::ROLES)],
            'club_id' => ['nullable', 'required_unless:role,admin', 'integer', Rule::exists('clubs', 'id')],
        ];
    }

    /** @return array<string, string> */
    private function roleMessages(): array
    {
        return ['club_id.required_unless' => 'Mitglieder und Genehmiger müssen einem Verein zugeordnet sein.'];
    }

    private function guardLastAdmin(User $user, bool $losesAdmin): void
    {
        if ($user->isAdmin() && $losesAdmin && User::query()->where('role', User::ROLE_ADMIN)->where('is_active', true)->count() <= 1) {
            throw ValidationException::withMessages(['user' => 'Es muss mindestens ein aktiver Admin bestehen bleiben.']);
        }
    }
}
