<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\MailTemplates;
use App\Models\ActivityLog;
use App\Models\MailTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class MailTemplateController extends Controller
{
    public function index(): Response
    {
        $custom = MailTemplate::query()->with('editor:id,name')->get()->keyBy('key');

        return Inertia::render('admin/MailTemplates', [
            'templates' => collect(MailTemplates::definitions())->map(fn ($def, $key) => [
                'key' => $key,
                'label' => $def['label'],
                'group' => $def['group'],
                'description' => $def['description'],
                'subject' => MailTemplates::current($key)['subject'],
                'customized' => $custom->has($key),
                'updated_at' => $custom->get($key)?->updated_at?->toIso8601String(),
                'editor' => $custom->get($key)?->editor?->name,
            ])->values(),
        ]);
    }

    public function edit(string $key): Response
    {
        $def = $this->definition($key);

        return Inertia::render('admin/MailTemplateEdit', [
            'template' => [
                'key' => $key,
                'label' => $def['label'],
                'group' => $def['group'],
                'description' => $def['description'],
                'has_button' => $def['button'] !== null,
                ...MailTemplates::current($key),
                'default' => ['subject' => $def['subject'], 'body' => $def['body'], 'button' => $def['button']],
            ],
            'placeholders' => collect($def['placeholders'] + MailTemplates::COMMON)
                ->map(fn ($desc, $name) => ['name' => $name, 'description' => $desc])
                ->values(),
        ]);
    }

    public function update(Request $request, string $key): RedirectResponse
    {
        $this->definition($key);
        $data = $this->validated($request, $key);

        MailTemplate::query()->updateOrCreate(['key' => $key], [
            'subject' => $data['subject'],
            'body' => $data['body'],
            'button_text' => filled($data['button']) ? $data['button'] : null,
            'updated_by' => $request->user()->id,
        ]);
        MailTemplates::forget($key);
        ActivityLog::record('mail_template.updated', null, ['vorlage' => MailTemplates::definition($key)['label']]);

        return back()->with('success', 'Vorlage gespeichert.');
    }

    public function destroy(string $key): RedirectResponse
    {
        $this->definition($key);
        MailTemplate::query()->whereKey($key)->delete();
        MailTemplates::forget($key);
        ActivityLog::record('mail_template.reset', null, ['vorlage' => MailTemplates::definition($key)['label']]);

        return back()->with('success', 'Vorlage auf den Standardtext zurückgesetzt.');
    }

    /**
     * Rendert den (ungespeicherten) Entwurf mit Beispielwerten.
     */
    public function preview(Request $request, string $key): JsonResponse
    {
        $def = $this->definition($key);
        $data = $this->validated($request, $key, strict: false);
        $mail = MailTemplates::message($key, $def['sample'], url('/'), $data);

        return response()->json([
            'subject' => $mail->subject,
            'html' => (string) $mail->render(),
        ]);
    }

    /**
     * Schickt den Entwurf mit Beispielwerten an das eigene Postfach.
     */
    public function test(Request $request, string $key): RedirectResponse
    {
        $def = $this->definition($key);
        $data = $this->validated($request, $key);
        if ($request->user()->is_demo) {
            throw ValidationException::withMessages(['body' => 'Demo-Benutzer bekommen keine E-Mails. Melde dich mit deinem eigenen Konto an.']);
        }
        $mail = MailTemplates::message($key, $def['sample'], url('/'), $data);
        $mail->subject('[Test] '.$mail->subject);

        try {
            (new AnonymousNotifiable)->route('mail', $request->user()->email)->notify(new class($mail) extends Notification
            {
                public function __construct(private $mail) {}

                public function via(object $notifiable): array
                {
                    return ['mail'];
                }

                public function toMail(object $notifiable)
                {
                    return $this->mail;
                }
            });
        } catch (Throwable $e) {
            Log::warning('Test-Mail fehlgeschlagen: '.$e->getMessage());
            throw ValidationException::withMessages(['body' => 'Die Test-Mail konnte nicht verschickt werden. Bitte die Mail-Einstellungen (SMTP) prüfen.']);
        }

        return back()->with('success', "Test-Mail an {$request->user()->email} verschickt.");
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(string $key): array
    {
        abort_unless(array_key_exists($key, MailTemplates::definitions()), 404);

        return MailTemplates::definition($key);
    }

    /**
     * @return array{subject: string, body: string, button: string|null}
     */
    private function validated(Request $request, string $key, bool $strict = true): array
    {
        $data = $request->validate([
            'subject' => [$strict ? 'required' : 'nullable', 'string', 'max:200'],
            'body' => [$strict ? 'required' : 'nullable', 'string', 'max:10000'],
            'button' => ['nullable', 'string', 'max:100'],
        ], [], ['subject' => 'Betreff', 'body' => 'Text', 'button' => 'Button-Text']);

        $data = ['subject' => (string) ($data['subject'] ?? ''), 'body' => (string) ($data['body'] ?? ''), 'button' => $data['button'] ?? null];

        if ($strict) {
            $errors = [];
            foreach (['subject', 'body', 'button'] as $field) {
                $unknown = MailTemplates::unknownPlaceholders($key, (string) $data[$field]);
                if ($unknown) {
                    $errors[$field] = 'Unbekannte Platzhalter: '.collect($unknown)->map(fn ($p) => '{'.$p.'}')->join(', ');
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
        }

        return $data;
    }
}
