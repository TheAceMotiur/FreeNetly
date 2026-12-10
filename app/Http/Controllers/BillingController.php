<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\User;
use App\Services\Billing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Invoices for the account, for the clients of a reseller and for the whole
 * panel when an administrator opens the page.
 */
class BillingController extends Controller
{
    public function __construct(private readonly Billing $billing) {}

    public function index(Request $request): Response
    {
        $user = $this->currentUser($request);
        $canCreate = $user->isAdmin() || $user->isReseller();
        $invoices = Invoice::query()
            ->when(! $user->isAdmin(), fn ($query) => $query->whereIn('user_id', $this->visibleUserIds($user)))
            ->latest('id')
            ->limit(100)
            ->get();

        return Inertia::render('billing/Index', [
            'invoices' => $invoices->map(fn (Invoice $invoice): array => [
                'id' => $invoice->id,
                'number' => $invoice->number,
                'customer' => $invoice->user?->email,
                'amount' => $invoice->amount(),
                'status' => $invoice->status,
                'dueAt' => $invoice->due_at?->format('M j, Y'),
                'paidAt' => $invoice->paid_at?->format('M j, Y'),
            ])->values(),
            'clients' => $canCreate
                ? User::query()
                    ->when(! $user->isAdmin(), fn ($query) => $query->where('parent_id', $user->id))
                    ->orderBy('email')
                    ->get(['id', 'email'])
                    ->map(fn (User $client): array => ['id' => $client->id, 'email' => $client->email])
                    ->values()
                : [],
            'canCreate' => $canCreate,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->currentUser($request);
        abort_unless($user->isAdmin() || $user->isReseller(), 403);

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'label' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'due_days' => ['nullable', 'integer', 'between:1,90'],
        ]);

        $customer = User::query()->findOrFail((int) $data['user_id']);
        abort_unless($user->isAdmin() || $customer->parent_id === $user->id, 403);

        try {
            $invoice = $this->billing->invoice($customer, [[
                'label' => (string) $data['label'],
                'amount_cents' => (int) round((float) $data['amount'] * 100),
            ]], now()->addDays((int) ($data['due_days'] ?? 7)));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Invoice '.$invoice->number.' made for '.$customer->email.'.');
    }

    public function pay(Request $request, Invoice $invoice): RedirectResponse
    {
        $user = $this->currentUser($request);

        if (! $user->isAdmin()) {
            abort_unless($invoice->user_id === $user->id || ($user->isReseller() && $invoice->user?->parent_id === $user->id), 403);
        }

        $this->billing->markPaid($invoice);

        return back()->with('success', 'Invoice '.$invoice->number.' is marked paid.');
    }

    /**
     * @return array<int, int>
     */
    private function visibleUserIds(User $user): array
    {
        return User::query()
            ->where('id', $user->id)
            ->when($user->isReseller(), fn ($query) => $query->orWhere('parent_id', $user->id))
            ->pluck('id')
            ->all();
    }
}
