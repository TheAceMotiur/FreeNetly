<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailLogController extends Controller
{
    public function index(Request $request): View
    {
        $raw = (string) $request->query('status', '');
        $status = in_array($raw, ['sent', 'failed'], true) ? $raw : null;
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $logs = EmailLog::with('user')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($q !== '', function ($query) use ($like) {
                $query->where(function ($inner) use ($like) {
                    $inner->where('to_email', 'like', $like)
                        ->orWhere('subject', 'like', $like)
                        ->orWhere('mailable', 'like', $like);
                });
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.emails.index', [
            'logs' => $logs,
            'status' => $status,
            'q' => $q,
            'counts' => EmailLog::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }
}
