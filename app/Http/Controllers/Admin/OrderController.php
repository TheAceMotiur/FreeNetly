<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\HostingAccount;
use App\Models\Order;
use App\Services\FreeNetlyClient;
use App\Services\HostingProvisioner;
use App\Services\NameSiloClient;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        [$query, $status, $q] = $this->buildQuery($request);

        $orders = $query->with('user')
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.orders.index', [
            'orders' => $orders,
            'status' => $status,
            'q' => $q,
            'counts' => Order::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$query] = $this->buildQuery($request);

        $orders = $this->applySelection($query, $request)->with(['user', 'invoice'])->latest()->get();

        return response()->streamDownload(function () use ($orders) {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['ID', 'Customer', 'Email', 'Type', 'Item', 'Domain', 'Amount', 'Status', 'Invoice', 'Renewal', 'Renews', 'Created']);

            foreach ($orders as $order) {
                fputcsv($out, [
                    $order->id,
                    $order->user->name ?? 'Deleted user',
                    $order->user->email ?? '',
                    $order->type,
                    $order->item_name,
                    $order->domain ?? '',
                    number_format((float) $order->amount, 2, '.', ''),
                    $order->status,
                    $order->invoice->number ?? '',
                    ! empty($order->meta['renewal']) ? 'yes' : 'no',
                    $order->renews_at?->format('Y-m-d') ?? '',
                    $order->created_at->format('Y-m-d H:i'),
                ]);
            }

            fclose($out);
        }, 'orders-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: Builder<Order>, 1: ?string, 2: string}
     */
    private function buildQuery(Request $request): array
    {
        $raw = (string) $request->query('status', '');
        $status = in_array($raw, Order::STATUSES, true) ? $raw : null;
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $query = Order::query()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($q !== '', function ($query) use ($q, $like) {
                $query->where(function ($inner) use ($q, $like) {
                    $inner->where('item_name', 'like', $like)
                        ->orWhere('domain', 'like', $like)
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like));

                    if (ctype_digit($q)) {
                        $inner->orWhere('id', (int) $q);
                    }
                });
            });

        return [$query, $status, $q];
    }

    /**
     * Change the status of several orders from the list page.
     */
    public function bulk(
        Request $request,
        FreeNetlyClient $freenetly,
        HostingProvisioner $provisioner,
        NameSiloClient $namesilo,
    ): RedirectResponse {
        $data = $request->validate([
            'status' => ['required', Rule::in(Order::STATUSES)],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => 'Tick at least one order.',
            'ids.min' => 'Tick at least one order.',
        ]);

        $orders = Order::whereIn('id', $data['ids'])->get();
        $done = 0;
        $errors = [];

        foreach ($orders as $order) {
            [$ok, $message] = $this->applyStatus($order, $data['status'], $freenetly, $provisioner, $namesilo);

            if ($ok) {
                $done++;
            } else {
                $errors[] = $message;
            }
        }

        Activity::log('order.bulk', 'Bulk status '.$data['status'].' on '.$done.' order(s).', [
            'to' => $data['status'],
            'done' => $done,
            'ids' => $orders->pluck('id')->all(),
        ]);

        $response = back()->with('status', $done.' order(s) are now '.$data['status'].'.');

        if ($errors !== []) {
            $response = $response->with('error', implode(' | ', $errors));
        }

        return $response;
    }

    /**
     * Restrict a query to the ticked IDs from the list page.
     *
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    private function applySelection(Builder $query, Request $request): Builder
    {
        $ids = array_values(array_filter(
            (array) $request->query('ids', []),
            fn ($id) => is_scalar($id) && ctype_digit((string) $id),
        ));

        if ($ids !== []) {
            $query->whereIn('id', array_map('intval', $ids));
        }

        return $query;
    }

    public function updateStatus(
        Request $request,
        Order $order,
        FreeNetlyClient $freenetly,
        HostingProvisioner $provisioner,
        NameSiloClient $namesilo,
    ): RedirectResponse {
        $data = $request->validate([
            'status' => ['required', Rule::in(Order::STATUSES)],
        ]);

        return $this->setStatus($order, $data['status'], $freenetly, $provisioner, $namesilo);
    }

    /**
     * One-click activation: run the full activation flow for a pending order.
     * Hosting orders create or resume the panel account. Domain orders register
     * the domain at NameSilo when it is configured.
     */
    public function activate(
        Order $order,
        FreeNetlyClient $freenetly,
        HostingProvisioner $provisioner,
        NameSiloClient $namesilo,
    ): RedirectResponse {
        if ($order->status === 'active') {
            return back()->with('status', 'Order #'.$order->id.' is already active.');
        }

        return $this->setStatus($order, 'active', $freenetly, $provisioner, $namesilo);
    }

    private function setStatus(
        Order $order,
        string $new,
        FreeNetlyClient $freenetly,
        HostingProvisioner $provisioner,
        NameSiloClient $namesilo,
    ): RedirectResponse {
        [$ok, $message] = $this->applyStatus($order, $new, $freenetly, $provisioner, $namesilo);

        return back()->with($ok ? 'status' : 'error', $message);
    }

    /**
     * @return array{0: bool, 1: string}
     */
    private function applyStatus(
        Order $order,
        string $new,
        FreeNetlyClient $freenetly,
        HostingProvisioner $provisioner,
        NameSiloClient $namesilo,
    ): array {
        $original = $order->status;

        if ($new === $original) {
            return [true, 'Order #'.$order->id.' is already '.$new.'.'];
        }

        $meta = $order->meta ?? [];
        unset($meta['last_error']);

        try {
            if ($order->type === 'hosting') {
                // Activate or suspend the matching account on the FreeNetly panel.
                $info = $this->syncHostingWithPanel($order, $new, $freenetly, $provisioner);
                $meta['freenetly'] = $info;

                if ($new === 'active' && ! in_array($info['status'] ?? '', ['created', 'resumed', 'already_active'], true)) {
                    throw new IntegrationException((string) ($info['message'] ?? 'The panel account is not active. Check the panel integration and try again.'));
                }
            }

            if ($order->type === 'domain' && $new === 'active') {
                $this->registerDomain($order, $namesilo, $meta);
            }
        } catch (IntegrationException $exception) {
            $meta['last_error'] = ['message' => $exception->getMessage(), 'at' => now()->toIso8601String()];
            $order->update(['meta' => $meta]);

            return [false, 'Order #'.$order->id.' was not changed. '.$exception->getMessage()];
        }

        DB::transaction(function () use ($order, $new, $original, $meta) {
            if ($order->type === 'domain' && $original !== $new) {
                $domain = Domain::where('order_id', $order->id)->first();

                if ($new === 'active') {
                    if ($domain) {
                        $years = (int) ($meta['years'] ?? config('domains.registration_years', 1));
                        $update = [
                            'status' => 'active',
                            'registered_at' => $domain->registered_at ?? now(),
                            'expires_at' => now()->addYears($years),
                        ];

                        if (($meta['registrar'] ?? null) === 'namesilo' && isset($meta['registrar_result']['order_id'])) {
                            $update['registrar'] = 'namesilo';
                            $update['registrar_order_id'] = $meta['registrar_result']['order_id'];
                        }

                        $domain->update($update);
                    }
                } elseif ($new === 'pending') {
                    $domain?->update([
                        'status' => 'pending',
                        'registered_at' => null,
                        'expires_at' => null,
                    ]);
                } elseif ($new === 'cancelled') {
                    // Release the local reservation so other customers can buy the name.
                    $domain?->delete();
                }
            }

            $update = ['status' => $new, 'meta' => $meta];

            if ($order->type === 'hosting' && $new === 'active' && ! array_key_exists('renews_at', $update) && ! $order->renews_at) {
                $plan = $order->hosting_plan_id ? \App\Models\HostingPlan::find($order->hosting_plan_id) : null;
                $isFree = $plan !== null && (float) $plan->price <= 0;

                $update['renews_at'] = $isFree ? null : now()->addMonth();
            }

            $order->update($update);
        });

        Activity::log('order.status', 'Order #'.$order->id.' ('.$order->item_name.') changed from '.$original.' to '.$new, [
            'order_id' => $order->id,
            'to' => $new,
        ], [
            'status' => ['old' => $original, 'new' => $new],
        ]);

        $message = 'Order #'.$order->id.' is now '.$new.'.';

        if (! empty($meta['freenetly']['message'])) {
            $message .= ' '.$meta['freenetly']['message'];
        }

        if (($meta['registrar'] ?? null) === 'namesilo' && $new === 'active' && $order->type === 'domain') {
            $message .= ' The domain is registered at NameSilo.';
        }

        return [true, $message];
    }

    /**
     * Keep the FreeNetly panel in step with a hosting order.
     *
     * An account must exist in FreeNetly for the order domain. The API can
     * list accounts and suspend or resume them, but it cannot create one.
     *
     * @return array<string, mixed>
     */
    private function syncHostingWithPanel(Order $order, string $new, FreeNetlyClient $freenetly, HostingProvisioner $provisioner): array
    {
        $info = ['synced_at' => now()->toIso8601String()];

        if ($new === 'active') {
            // Reuse an existing account (resume it when suspended), or create
            // one with the package picked on the hosting plan.
            return array_merge($info, $provisioner->ensureActive($order));
        }

        $domain = strtolower(trim((string) $order->domain));

        if ($domain === '') {
            return $info + ['status' => 'no_domain', 'message' => 'The order has no domain to match in FreeNetly.'];
        }

        // Use the server that holds this domain's account, or the default panel.
        $record = HostingAccount::whereRaw('lower(domain) = ?', [$domain])->first();
        $client = $record ? FreeNetlyClient::forAccount($record) : $freenetly;

        if (! $client->configured()) {
            return $info + ['status' => 'not_configured'];
        }

        $account = $client->findAccountByDomain($domain);

        if ($new === 'cancelled') {
            if (! $account) {
                return $info + ['status' => 'account_missing', 'domain' => $domain, 'message' => 'No FreeNetly account matches '.$domain.'. Nothing to suspend.'];
            }

            $info['domain'] = $domain;
            $info['account_id'] = $account['id'] ?? null;

            if (($account['suspended_at'] ?? null) === null) {
                $client->suspendAccount($account['id']);

                return $info + ['status' => 'suspended', 'message' => 'FreeNetly account '.$domain.' is suspended.'];
            }

            return $info + ['status' => 'already_suspended', 'message' => 'FreeNetly account '.$domain.' is already suspended.'];
        }

        return $info + ['status' => 'no_action'];
    }

    /**
     * Register a domain order at NameSilo when the registrar is configured.
     *
     * @param  array<string, mixed>  $meta
     */
    private function registerDomain(Order $order, NameSiloClient $namesilo, array &$meta): void
    {
        if (! $namesilo->configured()) {
            $meta['registrar'] = 'manual';

            return;
        }

        if (($meta['registrar'] ?? null) === 'namesilo' && isset($meta['registrar_result']['order_id'])) {
            return; // Already registered.
        }

        $domain = Domain::where('order_id', $order->id)->first();

        if (! $domain) {
            throw new IntegrationException('The reserved domain record is missing. Release the order and buy the domain again.');
        }

        $contact = $meta['contact'] ?? null;

        if (! is_array($contact)) {
            throw new IntegrationException('The order has no registrant contact details. Cancel it and buy the domain again so the customer can enter them.');
        }

        $years = max(1, (int) ($meta['years'] ?? config('domains.registration_years', 1)));

        $result = $namesilo->register($contact, $domain->name, $years, $order);

        $meta['registrar'] = 'namesilo';
        $meta['registrar_result'] = $result;
    }
}
