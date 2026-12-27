<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class ActivityController extends Controller
{
    /**
     * Action groups for the filter. Each one matches the text before the dot.
     *
     * @var list<string>
     */
    public const GROUPS = [
        'invoice',
        'order',
        'plan',
        'addon',
        'discount',
        'coupon',
        'customer',
        'settings',
        'ticket',
        'ticket.status',
        'hosting',
        'domain',
        'announcement',
        'article',
        'backup',
        'integration',
        'renewal',
    ];

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';
        $action = trim((string) $request->query('action', ''));
        $action = in_array($action, self::GROUPS, true) ? $action : '';
        $from = $this->date($request->query('from'));
        $to = $this->date($request->query('to'));

        $logs = ActivityLog::with('user')
            ->when($q !== '', function ($query) use ($like) {
                $query->where(function ($inner) use ($like) {
                    $inner->where('action', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhere('changes', 'like', $like)
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like));
                });
            })
            ->when($action !== '', fn ($query) => $query->where('action', 'like', $action.'.%'))
            ->when($from !== null, fn ($query) => $query->whereDate('created_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->whereDate('created_at', '<=', $to))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.activity.index', [
            'logs' => $logs,
            'q' => $q,
            'action' => $action,
            'from' => $from,
            'to' => $to,
            'groups' => self::GROUPS,
        ]);
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
