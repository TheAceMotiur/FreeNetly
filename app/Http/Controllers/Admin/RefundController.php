<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RefundRequest;
use App\Services\RefundService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class RefundController extends Controller
{
    public function index(Request $request): View
    {
        $raw = (string) $request->query('status', '');
        $status = in_array($raw, RefundRequest::STATUSES, true) ? $raw : null;

        $requests = RefundRequest::with(['user', 'invoice', 'order'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.refunds.index', [
            'requests' => $requests,
            'status' => $status,
            'counts' => RefundRequest::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function approve(Request $request, RefundRequest $refundRequest, RefundService $refunds): RedirectResponse
    {
        $data = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $result = $refunds->approve($refundRequest, $request->user(), $data['admin_note'] ?? null);
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', $exception->getMessage());
        }

        return back()->with($result['status'], $result['message']);
    }

    public function decline(Request $request, RefundRequest $refundRequest, RefundService $refunds): RedirectResponse
    {
        $data = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = $refunds->decline($refundRequest, $request->user(), $data['admin_note'] ?? null);

        return back()->with($result['status'], $result['message']);
    }
}
