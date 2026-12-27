<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DomainTransfer;
use App\Services\ResellerClubClient;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class TransferController extends Controller
{
    public function index(Request $request): View
    {
        $rawType = (string) $request->query('type', '');
        $type = in_array($rawType, ['in', 'out'], true) ? $rawType : null;
        $rawStatus = (string) $request->query('status', '');
        $status = in_array($rawStatus, DomainTransfer::STATUSES, true) ? $rawStatus : null;

        $transfers = DomainTransfer::with(['user', 'domain'])
            ->when($type, fn ($query) => $query->where('type', $type))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.transfers.index', [
            'transfers' => $transfers,
            'type' => $type,
            'status' => $status,
            'counts' => DomainTransfer::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    /**
     * Save the transfer (EPP) code for a transfer out request. The customer
     * sees it on the dashboard.
     */
    public function authCode(Request $request, DomainTransfer $transfer, ResellerClubClient $registrar): RedirectResponse
    {
        $data = $request->validate([
            'auth_code' => ['required', 'string', 'max:100'],
        ], [
            'auth_code.required' => 'Enter the transfer code from the registrar.',
        ]);

        $code = trim($data['auth_code']);

        if ($transfer->type === 'out') {
            $transfer->update([
                'auth_code' => $code,
                'status' => $transfer->status === 'completed' ? 'completed' : 'code_ready',
            ]);

            Activity::log('domain.transfer_code', 'Transfer code added for '.$transfer->domain_name.'.', ['transfer_id' => $transfer->id]);

            return back()->with('status', 'Transfer code saved for '.$transfer->domain_name.'. The customer sees it on the dashboard.');
        }

        // Transfer in: give the missing auth code to ResellerClub.
        $transfer->update(['auth_code' => $code]);

        if ($transfer->registrar === 'resellerclub' && $transfer->registrar_order_id && $registrar->configured()) {
            try {
                $registrar->submitTransferAuthCode($transfer->registrar_order_id, $code);
            } catch (Throwable $exception) {
                return back()->with('error', 'The code is saved, but ResellerClub did not accept it: '.$exception->getMessage());
            }
        }

        Activity::log('domain.transfer_code', 'Transfer code saved for inbound transfer '.$transfer->domain_name.'.', ['transfer_id' => $transfer->id]);

        return back()->with('status', 'Transfer code saved for '.$transfer->domain_name.'.');
    }

    public function updateStatus(Request $request, DomainTransfer $transfer): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['submitted', 'in_progress', 'code_ready', 'completed', 'failed', 'cancelled'])],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        $status = $data['status'];
        $old = $transfer->status;
        $update = ['status' => $status];

        if (trim((string) ($data['message'] ?? '')) !== '') {
            $update['message'] = trim((string) $data['message']);
        }

        if (in_array($status, ['completed', 'failed', 'cancelled'], true)) {
            $update['completed_at'] = now();
        }

        $transfer->update($update);

        $domain = $transfer->domain;

        if ($domain) {
            if ($status === 'completed') {
                $domain->update([
                    'transfer_status' => 'completed',
                    'status' => $transfer->type === 'out' ? 'transferred' : 'active',
                ]);
            } elseif ($status === 'failed') {
                $domain->update([
                    'transfer_status' => 'failed',
                    'status' => $transfer->type === 'in' ? 'pending' : $domain->status,
                ]);
            } elseif ($status === 'cancelled') {
                $domain->update(['transfer_status' => 'cancelled', 'transfer_requested_at' => null]);
            } elseif (in_array($status, ['submitted', 'in_progress'], true)) {
                $domain->update(['transfer_status' => $status]);
            }
        }

        Activity::log('domain.transfer_status', 'Transfer '.$transfer->domain_name.' changed from '.$old.' to '.$status.'.', [
            'transfer_id' => $transfer->id,
        ], [
            'status' => ['old' => $old, 'new' => $status],
        ]);

        return back()->with('status', 'Transfer '.$transfer->domain_name.' is now '.$transfer->fresh()->statusLabel().'.');
    }
}
