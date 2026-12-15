<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        $filters = [
            'reseller' => (string) $request->query('reseller', ''),
            'user' => (string) $request->query('user', ''),
            'action' => trim((string) $request->query('action', '')),
            'from' => $this->date($request->query('from')),
            'to' => $this->date($request->query('to')),
        ];

        $entries = ActivityLog::with(['user', 'reseller'])->latest();

        if ($filters['reseller'] === 'none') {
            $entries->whereNull('reseller_id');
        } elseif (ctype_digit($filters['reseller'])) {
            $entries->where('reseller_id', (int) $filters['reseller']);
        }

        if (ctype_digit($filters['user'])) {
            $entries->where('user_id', (int) $filters['user']);
        }

        if ($filters['action'] !== '') {
            $needle = '%'.$filters['action'].'%';

            $entries->where(fn ($query) => $query
                ->where('action', 'like', $needle)
                ->orWhere('description', 'like', $needle));
        }

        if ($filters['from'] !== null) {
            $entries->whereDate('created_at', '>=', $filters['from']);
        }

        if ($filters['to'] !== null) {
            $entries->whereDate('created_at', '<=', $filters['to']);
        }

        return view('activity.index', [
            'entries' => $entries->paginate(100)->withQueryString(),
            'resellers' => User::where('is_reseller', true)->orderBy('domain')->get(),
            'users' => User::orderBy('name')->get(),
            'filters' => $filters,
        ]);
    }

    /**
     * A date field is used only when it looks like YYYY-MM-DD.
     */
    private function date(mixed $value): ?string
    {
        $value = (string) $value;

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : null;
    }
}
