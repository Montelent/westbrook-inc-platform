<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $logs = AuditLog::query()
            ->with(['actor:id,name,email', 'subject:id,name,email'])
            ->when($request->filled('event'), fn ($query) => $query->where('event', 'like', '%'.(string) $request->string('event').'%'))
            ->when($request->filled('subject'), fn ($query) => $query->whereHas('subject', fn ($q) => $q->where('email', 'like', '%'.(string) $request->string('subject').'%')->orWhere('name', 'like', '%'.(string) $request->string('subject').'%')))
            ->orderByDesc('occurred_at')
            ->paginate(30)
            ->withQueryString();

        return Inertia::render('Management/Audit/Index', [
            'logs' => $logs,
            'filters' => $request->only('event', 'subject'),
        ]);
    }
}
