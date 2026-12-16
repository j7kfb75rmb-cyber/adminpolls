<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AuditFilterRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function index(AuditFilterRequest $request): View
    {
        $f = $request->filters();

        $logs = AuditLog::query()
            ->when($f['user_id'], fn ($q, $id) => $q->where('user_id', $id))
            ->when($f['entity_type'], fn ($q, $type) => $q->where('entity_type', $type))
            ->when($f['from'], fn ($q, $date) => $q->where('created_at', '>=', $date))
            ->when($f['to'], fn ($q, $date) => $q->where('created_at', '<=', $date))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.audit.index', [
            'logs' => $logs,
            'filters' => $f,
            'users' => User::orderBy('login')->get(['id', 'login']),
            'types' => AuditLog::query()->distinct()->orderBy('entity_type')->pluck('entity_type'),
        ]);
    }
}