<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\Domain;
use App\Models\Order;
use App\Services\NameSiloClient;
use App\Support\DomainPricing;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DomainController extends Controller
{
    public const NAME_PATTERN = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$/';

    public function index(Request $request, NameSiloClient $registrar): View
    {
        $tlds = DomainPricing::all();
        $raw = strtolower(trim((string) $request->query('q', '')));

        // Strip scheme, path and "www." so people can paste a full URL.
        $raw = preg_replace('#^https?://#', '', $raw) ?? '';
        $raw = explode('/', $raw)[0];
        $raw = preg_replace('/^www\./', '', $raw) ?? '';

        $name = '';
        $error = null;
        $notice = null;
        $results = [];
        $suggestions = [];

        if ($raw !== '') {
            $name = explode('.', $raw)[0];

            if (! preg_match(self::NAME_PATTERN, $name)) {
                $error = 'Use only letters, numbers and hyphens. The name must start and end with a letter or number.';
            } else {
                $availability = $this->checkAvailability($name, $tlds, $registrar, $notice);

                foreach ($tlds as $tld => $info) {
                    $full = $name.'.'.$tld;
                    $results[] = [
                        'name' => $name,
                        'tld' => $tld,
                        'full' => $full,
                        'price' => $info['price'],
                        'renewal_price' => $info['renewal_price'] ?? $info['price'],
                        'label' => $info['label'],
                        'available' => $availability[$full]['available'],
                    ];
                }

                $hasTaken = false;

                foreach ($results as $result) {
                    if (! $result['available']) {
                        $hasTaken = true;
                        break;
                    }
                }

                if ($hasTaken && $registrar->configured()) {
                    $suggestions = $this->suggestNames($name, $tlds, $registrar);
                }
            }
        }

        return view('domains.index', [
            'tlds' => $tlds,
            'query' => $name,
            'rawQuery' => $raw,
            'error' => $error,
            'notice' => $notice,
            'results' => $results,
            'suggestions' => $suggestions,
            'registrarConfigured' => $registrar->configured(),
        ]);
    }

    public function checkout(Request $request, NameSiloClient $registrar): View|RedirectResponse
    {
        $tlds = DomainPricing::all();
        $name = strtolower(trim((string) $request->query('name', '')));
        $tld = strtolower(trim((string) $request->query('tld', '')));

        if (! preg_match(self::NAME_PATTERN, $name) || ! array_key_exists($tld, $tlds)) {
            return redirect()->route('domains.index')->with('error', 'Pick a domain name and an extension first.');
        }

        $full = $name.'.'.$tld;
        $notice = null;
        $availability = $this->checkAvailability($name, [$tld => $tlds[$tld]], $registrar, $notice);

        if (! $availability[$full]['available']) {
            return redirect()->route('domains.index', ['q' => $name])->with('error', $full.' is not available. Try another name.');
        }

        return view('domains.checkout', [
            'name' => $name,
            'tld' => $tld,
            'full' => $full,
            'price' => $tlds[$tld]['price'],
            'years' => (int) config('domains.registration_years', 1),
            'notice' => $notice,
            'registrarConfigured' => $registrar->configured(),
        ]);
    }

    public function buy(Request $request, NameSiloClient $registrar): RedirectResponse
    {
        $tlds = array_keys(DomainPricing::all());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:63', 'regex:'.self::NAME_PATTERN],
            'tld' => ['required', 'string', Rule::in($tlds)],
            'contact_name' => ['required', 'string', 'max:100'],
            'contact_email' => ['required', 'email', 'max:190'],
            'contact_company' => ['nullable', 'string', 'max:100'],
            'contact_address' => ['required', 'string', 'max:64'],
            'contact_city' => ['required', 'string', 'max:64'],
            'contact_state' => ['required', 'string', 'max:64'],
            'contact_postal_code' => ['required', 'string', 'max:16'],
            'contact_country' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'contact_phone_cc' => ['required', 'string', 'regex:/^[0-9]{1,3}$/'],
            'contact_phone' => ['required', 'string', 'regex:/^[0-9]{5,15}$/'],
        ], [
            'name.regex' => 'Use only letters, numbers and hyphens for the domain name.',
            'contact_country.regex' => 'Use the two-letter country code, for example US or GB.',
            'contact_phone_cc.regex' => 'Use digits only for the country code, for example 1 or 44.',
            'contact_phone.regex' => 'Use digits only for the phone number.',
        ]);

        $full = $data['name'].'.'.$data['tld'];
        $price = DomainPricing::registrationPrice($data['tld']);

        if ($price === null) {
            return back()->withInput()->withErrors(['tld' => 'This extension is not for sale right now.']);
        }

        $years = (int) config('domains.registration_years', 1);

        $notice = null;
        $availability = $this->checkAvailability($data['name'], [$data['tld'] => ['price' => $price]], $registrar, $notice);

        if (! $availability[$full]['available']) {
            return back()->withInput()->withErrors([
                'name' => $full.' is already taken. Try another name.',
            ]);
        }

        $contact = [
            'name' => $data['contact_name'],
            'email' => $data['contact_email'],
            'company' => $data['contact_company'] ?? '',
            'address_line_1' => $data['contact_address'],
            'city' => $data['contact_city'],
            'state' => $data['contact_state'],
            'postal_code' => $data['contact_postal_code'],
            'country' => strtoupper($data['contact_country']),
            'phone_cc' => $data['contact_phone_cc'],
            'phone' => $data['contact_phone'],
        ];

        try {
            DB::transaction(function () use ($request, $data, $full, $price, $years, $contact) {
                if (Domain::where('name', $full)->lockForUpdate()->exists()) {
                    throw new UniqueConstraintViolationException('domains', 'name', $full);
                }

                $order = Order::create([
                    'user_id' => $request->user()->id,
                    'type' => 'domain',
                    'item_name' => $full,
                    'domain' => $full,
                    'amount' => $price * $years,
                    'status' => 'pending',
                    'meta' => [
                        'name' => $data['name'],
                        'tld' => $data['tld'],
                        'years' => $years,
                        'contact' => $contact,
                    ],
                ]);

                // Reserve the name until an administrator confirms payment.
                Domain::create([
                    'user_id' => $request->user()->id,
                    'order_id' => $order->id,
                    'name' => $full,
                    'tld' => $data['tld'],
                    'status' => 'pending',
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors([
                'name' => $full.' is already taken. Try another name.',
            ]);
        }

        return redirect()->route('dashboard')->with('status', $full.' is reserved for you. Your order is waiting for confirmation.');
    }

    /**
     * Availability of name.tld combinations. Uses the NameSilo API when it
     * is configured and falls back to local records when it is not.
     *
     * @param  array<string, array{price: float|int|string, label?: string}>  $tlds
     * @return array<string, array{available: bool, registrar_status: string|null}>
     */
    private function checkAvailability(string $name, array $tlds, NameSiloClient $registrar, ?string &$notice = null): array
    {
        $map = [];
        $useRegistrar = $registrar->configured();

        if ($useRegistrar) {
            try {
                $statuses = $registrar->availability([$name], array_map('strval', array_keys($tlds)));

                foreach ($tlds as $tld => $info) {
                    $full = $name.'.'.$tld;
                    $status = $statuses[$full] ?? 'unknown';
                    $map[$full] = [
                        'registrar_status' => $status,
                        'available' => $status === 'available',
                    ];
                }
            } catch (IntegrationException $exception) {
                $useRegistrar = false;
                $notice = 'Registrar lookup is not available right now ('.$exception->getMessage().'). Showing names that are free in our own records.';
            }
        }

        if (! $useRegistrar) {
            foreach ($tlds as $tld => $info) {
                $map[$name.'.'.$tld] = ['registrar_status' => null, 'available' => true];
            }
        }

        // A name that is reserved or owned in FreeNetly is never available.
        foreach ($tlds as $tld => $info) {
            $full = $name.'.'.$tld;

            if (Domain::where('name', $full)->exists()) {
                $map[$full]['available'] = false;
            }
        }

        return $map;
    }

    /**
     * Close name ideas for a taken name. Checks a short list of prefixes and
     * suffixes at the most common extensions and returns only free names.
     *
     * @param  array<string, array{price: float|int|string, label?: string}>  $tlds
     * @return list<array{name: string, tld: string, full: string, price: float|int|string, label: string}>
     */
    private function suggestNames(string $name, array $tlds, NameSiloClient $registrar): array
    {
        $candidates = [];

        foreach (['get', 'my', 'the', 'go'] as $prefix) {
            $candidates[] = $prefix.$name;
        }

        foreach (['hq', 'app', 'online', 'site', 'tech', 'cloud', 'store', 'pro', 'hub'] as $suffix) {
            $candidates[] = $name.$suffix;
        }

        $candidates = array_values(array_unique(array_filter(
            $candidates,
            fn (string $candidate) => strlen($candidate) <= 63 && preg_match(self::NAME_PATTERN, $candidate) === 1,
        )));

        if ($candidates === []) {
            return [];
        }

        $preferred = array_values(array_intersect(['com', 'net', 'org', 'co', 'io', 'dev', 'app'], array_keys($tlds)));

        if ($preferred === []) {
            $preferred = array_slice(array_map('strval', array_keys($tlds)), 0, 3);
        }

        try {
            $statuses = $registrar->availability($candidates, array_map('strval', $preferred));
        } catch (IntegrationException) {
            return [];
        }

        $ideas = [];

        foreach ($candidates as $candidate) {
            foreach ($preferred as $tld) {
                $full = $candidate.'.'.$tld;

                if (($statuses[$full] ?? null) !== 'available') {
                    continue;
                }

                if (Domain::where('name', $full)->exists()) {
                    continue;
                }

                $ideas[] = [
                    'name' => $candidate,
                    'tld' => $tld,
                    'full' => $full,
                    'price' => $tlds[$tld]['price'],
                    'label' => $tlds[$tld]['label'] ?? strtoupper($tld),
                ];

                break;
            }

            if (count($ideas) >= 6) {
                break;
            }
        }

        return $ideas;
    }
}
