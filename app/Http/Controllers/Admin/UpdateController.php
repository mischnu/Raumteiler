<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Installation\UpdateProblem;
use App\Installation\Updates;
use App\Installation\Webspace;
use App\Models\ActivityLog;
use App\Support\About;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response as BaseResponse;

/** Verwaltung → Updates, only for installations made by the installer. */
class UpdateController extends Controller
{
    public const COOKIE = 'raumteiler_update';

    public function __construct(private Updates $updates)
    {
        abort_unless($updates->supported(), 404);
    }

    public function index(): Response
    {
        $status = $this->updates->status();
        $available = $this->updates->available();

        return Inertia::render('admin/Updates', [
            'version' => About::version(),
            'checkedAt' => $status['checked_at'],
            'error' => $status['error'],
            'available' => $available ? [
                'version' => $available['version'],
                'news' => $this->updates->news($available),
                'problems' => $this->updates->problems($available),
            ] : null,
            'running' => $this->updates->running() ? '/'.Webspace::UPDATER : null,
        ]);
    }

    public function check(): RedirectResponse
    {
        $this->updates->check();

        return back();
    }

    /** Starts the update found last, or the uploaded one. */
    public function store(Request $request): BaseResponse
    {
        if ($request->user()->is_demo) {
            throw ValidationException::withMessages(['update' => 'Als Demo-Benutzer kannst du keine Updates installieren. Melde dich mit deinem eigenen Konto an.']);
        }
        $request->validate([
            'package' => ['nullable', 'file', 'required_with:manifest'],
            'manifest' => ['nullable', 'file', 'max:1024', 'required_with:package'],
        ], attributes: ['package' => 'ZIP', 'manifest' => 'update.json']);

        try {
            if ($this->updates->running()) {
                throw new UpdateProblem('Es läuft schon ein Update.');
            }
            $manifest = $request->hasFile('manifest')
                ? $this->updates->verify((string) $request->file('manifest')->get())
                : ($this->updates->available() ?? throw new UpdateProblem('Es gibt keine neue Version.'));
            $token = $this->updates->start($manifest, $request->file('package')?->getRealPath());
        } catch (UpdateProblem $e) {
            throw ValidationException::withMessages(['update' => $e->getMessage()]);
        }
        ActivityLog::record('update.started', null, ['von' => About::version(), 'auf' => $manifest['version']]);

        $path = '/'.Webspace::UPDATER;
        $response = Inertia::location($path);
        $response->headers->setCookie(Cookie::create(self::COOKIE, $token, now()->addDay(), $path, null, $request->isSecure(), true, false, Cookie::SAMESITE_STRICT));

        return $response;
    }
}
