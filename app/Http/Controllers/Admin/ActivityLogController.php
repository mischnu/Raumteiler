<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('admin/Activity', [
            'logs' => ActivityLog::query()
                ->with('user:id,name')
                ->latest('id')
                ->paginate(50)
                ->through(fn (ActivityLog $l) => [
                    'id' => $l->id,
                    'action' => $l->action,
                    'user' => $l->user?->name,
                    'subject_id' => $l->subject_id,
                    'details' => $l->details,
                    'created_at' => $l->created_at->toIso8601String(),
                ]),
        ]);
    }
}
