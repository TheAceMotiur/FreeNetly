<?php

namespace App\Http\Controllers;

use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Support\DomainPricing;
use App\Support\Notifier;
use App\Support\Tax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RenewalController extends Controller
{
    /**
     * One-click link from a reminder email. The signature is checked by the
     * signed middleware and again here. Logged-in owners create the invoice.
     */
    public function quick(Request $request, string $type, int $id): RedirectResponse
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'This renewal link is not valid or has expired. Open your dashboard and click Renew.');
        }

        if ($type === 'domain') {
            return $this->domain($request, Domain::findOrFail($id));
        }

        return $this->order($request, Order::findOrFail($id));
    }

    public function domain(Request $request, Domain $domain): RedirectResponse
    {
        abort_unless($domain->user_id === $request->user()->id, 403);

        if ($domain->status !== 'active') {
            return back()->with('error', 'Only active domains can be renewed.');
        }

        $tld = DomainPricing::all()[strtolower((string) $domain->tld)] ?? null;

        if (! is_array($tld) || ! isset($tld['price'])) {
            return back()->with('error', 'Renewal is not available for .'.$domain->tld.' domains right now.');
        }

        $existing = $this->pendingRenewalInvoice($request->user()->id, 'domain', $domain->id);

        if ($existing) {
            return redirect()->route('invoices.show', $existing)
                ->with('status', 'A renewal invoice for '.$domain->name.' is already waiting for payment.');
        }

        $price = (float) ($tld['renewal_price'] ?? $tld['price']);

        [$invoice, $order] = $this->createRenewalInvoice($request, $price, [
            'type' => 'domain',
            'hosting_plan_id' => null,
            'item_name' => $domain->name.' renewal',
            'domain' => $domain->name,
            'meta' => [
                'renewal' => true,
                'target_type' => 'domain',
                'target_id' => $domain->id,
                'years' => 1,
            ],
        ]);

        $order->load('user');
        Notifier::orderPlaced($order, $invoice);

        return redirect()->route('invoices.show', $invoice)
            ->with('status', 'Renewal invoice '.$invoice->number.' is ready and waits for payment. The domain gets 1 more year when you pay.');
    }

    public function order(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        if ($order->type !== 'hosting' || $order->status !== 'active') {
            return back()->with('error', 'Only active hosting orders can be renewed.');
        }

        if (! empty($order->meta['renewal'])) {
            return back()->with('error', 'A renewal order cannot be renewed again.');
        }

        $existing = $this->pendingRenewalInvoice($request->user()->id, 'hosting', $order->id);

        if ($existing) {
            return redirect()->route('invoices.show', $existing)
                ->with('status', 'A renewal invoice for '.$order->item_name.' is already waiting for payment.');
        }

        $plan = $order->hosting_plan_id ? HostingPlan::find($order->hosting_plan_id) : null;
        $price = $plan ? (float) $plan->price : (float) $order->amount;

        if ($price <= 0) {
            return back()->with('error', 'This is a free hosting plan. It does not need a renewal. Use Upgrade plan to move to a paid plan.');
        }

        [$invoice, $renewal] = $this->createRenewalInvoice($request, $price, [
            'type' => 'hosting',
            'hosting_plan_id' => $order->hosting_plan_id,
            'item_name' => $order->item_name.' renewal',
            'domain' => $order->domain,
            'meta' => [
                'renewal' => true,
                'target_type' => 'hosting',
                'target_id' => $order->id,
                'billing' => 'monthly',
            ],
        ]);

        $renewal->load('user');
        Notifier::orderPlaced($renewal, $invoice);

        return redirect()->route('invoices.show', $invoice)
            ->with('status', 'Renewal invoice '.$invoice->number.' is ready and waits for payment. Hosting gets 1 more month when you pay.');
    }

    /**
     * Find an unpaid invoice that already holds a pending renewal for this target.
     */
    private function pendingRenewalInvoice(int $userId, string $targetType, int $targetId): ?Invoice
    {
        return Invoice::where('user_id', $userId)
            ->where('status', 'unpaid')
            ->whereHas('orders', function ($query) use ($targetType, $targetId) {
                $query->where('status', 'pending')
                    ->where('meta->renewal', true)
                    ->where('meta->target_type', $targetType)
                    ->where('meta->target_id', $targetId);
            })
            ->latest('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array{0: Invoice, 1: Order}
     */
    private function createRenewalInvoice(Request $request, float $price, array $line): array
    {
        return DB::transaction(function () use ($request, $price, $line) {
            $amount = round($price, 2);
            $tax = Tax::on($amount);

            $invoice = Invoice::create([
                'user_id' => $request->user()->id,
                'number' => 'TMP-'.Str::uuid(),
                'amount' => round($amount + $tax, 2),
                'discount' => 0,
                'tax_rate' => Tax::rate(),
                'tax_amount' => $tax,
                'tax_label' => Tax::label(),
                'status' => 'unpaid',
                'due_date' => now()->addDays(7)->toDateString(),
            ]);

            $invoice->update([
                'number' => 'INV-'.now()->format('Ym').'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT),
            ]);

            $order = Order::create([
                'invoice_id' => $invoice->id,
                'user_id' => $request->user()->id,
                'hosting_plan_id' => $line['hosting_plan_id'],
                'type' => $line['type'],
                'item_name' => $line['item_name'],
                'domain' => $line['domain'],
                'amount' => $amount,
                'status' => 'pending',
                'meta' => $line['meta'],
            ]);

            return [$invoice, $order];
        });
    }
}
