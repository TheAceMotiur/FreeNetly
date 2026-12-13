<?php

namespace App\Http\Controllers;

use App\Models\DnsZone;
use App\Models\Mailbox;
use App\Services\Audit;
use App\Services\DnsZones;
use App\Services\MailDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

/**
 * WHM page: the public DNS that other mail servers read, the local mail queue
 * and the webmail link.
 */
class MailDeliveryController extends Controller
{
    public function index(MailDelivery $mail): View
    {
        $domains = $mail->domains();

        return view('admin.mail-delivery.index', [
            'domains' => $domains,
            'zones' => DnsZone::whereIn('domain', array_column($domains, 'domain'))->pluck('domain')->all(),
            'queue' => $mail->queue(),
            'webmail' => (string) config('panel.webmail_url'),
        ]);
    }

    /**
     * Make a DKIM key and publish the record in the zone of this server.
     */
    public function dkim(Request $request, MailDelivery $mail, DnsZones $dns): RedirectResponse
    {
        $domain = $this->checkedDomain($request);

        try {
            $record = $mail->makeDkim($domain);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The DKIM key failed: '.$exception->getMessage());
        }

        $note = ' The key is on the server. Add this TXT record to your DNS: '.$record['name'].' = '.$record['txt'];

        // The helper sends freenetly._domainkey.example.com; the zone file
        // needs only the part before the domain.
        $name = str_ends_with($record['name'], '.'.$domain)
            ? substr($record['name'], 0, -strlen('.'.$domain))
            : $record['name'];

        $zone = DnsZone::where('domain', $domain)->first();

        if ($zone !== null) {
            try {
                if (! $zone->records()->where('name', $name)->where('type', 'TXT')->exists()) {
                    $zone->records()->create([
                        'name' => $name,
                        'type' => 'TXT',
                        'content' => $record['txt'],
                        'ttl' => 3600,
                    ]);
                    $dns->sync($zone);
                    $note = ' The DKIM key is made and the TXT record '.$name.' is added to the zone.';
                } else {
                    $note = ' The DKIM key is made. The zone already has a record at '.$name.'.';
                }
            } catch (Throwable $exception) {
                report($exception);
                $note .= ' The zone could not be updated: '.$exception->getMessage();
            }
        }

        Audit::log('mail.dkim', 'Made a DKIM key for '.$domain);

        return back()->with('status', $note);
    }

    /**
     * Add the SPF and DMARC records to the zone of this server.
     */
    public function dnsRecords(Request $request, DnsZones $dns): RedirectResponse
    {
        $domain = $this->checkedDomain($request);
        $zone = DnsZone::where('domain', $domain)->first();

        if ($zone === null) {
            return back()->with('error', 'This panel does not host the DNS zone of '.$domain.'. Add the records at your DNS provider.');
        }

        $added = 0;

        $records = [
            ['name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 a mx -all'],
            ['name' => '_dmarc', 'type' => 'TXT', 'content' => 'v=DMARC1; p=none'],
            ['name' => '@', 'type' => 'MX', 'content' => 'mail.'.$domain, 'priority' => 10],
        ];

        foreach ($records as $record) {
            $exists = $zone->records()
                ->where('name', $record['name'])
                ->where('type', $record['type'])
                ->exists();

            if ($exists) {
                continue;
            }

            $zone->records()->create($record + ['ttl' => 3600]);
            $added++;
        }

        try {
            if ($added > 0) {
                $dns->sync($zone);
            }
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', 'The records are saved, but BIND refused the zone: '.$exception->getMessage());
        }

        Audit::log('mail.dns', 'Added '.$added.' mail record(s) to '.$domain);

        return back()->with('status', $added > 0
            ? 'The mail records are added to the zone of '.$domain.'.'
            : 'The zone of '.$domain.' already has these records.');
    }

    public function flush(MailDelivery $mail): RedirectResponse
    {
        try {
            $mail->flush();
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The queue was not flushed: '.$exception->getMessage());
        }

        Audit::log('mail.queue.flush', 'Sent the mail queue again');

        return back()->with('status', 'The mail queue is sent again.');
    }

    public function clear(MailDelivery $mail): RedirectResponse
    {
        try {
            $mail->clear();
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The queue was not cleared: '.$exception->getMessage());
        }

        Audit::log('mail.queue.clear', 'Removed every message from the mail queue');

        return back()->with('status', 'Every message in the mail queue is removed.');
    }

    /**
     * The domain must have a mailbox in the panel.
     */
    private function checkedDomain(Request $request): string
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:190'],
        ]);

        $domain = strtolower(trim($data['domain']));

        $known = Mailbox::query()->pluck('email')
            ->contains(fn ($email) => str_ends_with(strtolower((string) $email), '@'.$domain));

        abort_unless($known, 404);

        return $domain;
    }
}
