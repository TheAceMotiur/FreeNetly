<?php

namespace App\Http\Controllers;

use App\Models\DnsRecord;
use App\Models\DnsZone;
use App\Services\Audit;
use App\Services\DnsZones;
use App\Services\MailDelivery;
use App\Services\WebmailInstaller;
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
    public function index(MailDelivery $mail, WebmailInstaller $webmail): View
    {
        $domains = $mail->domains();

        return view('admin.mail-delivery.index', [
            'domains' => $domains,
            'zones' => DnsZone::whereIn('domain', array_column($domains, 'domain'))->pluck('domain')->all(),
            'queue' => $mail->queue(),
            'webmail' => $webmail->url(),
        ]);
    }

    /**
     * Install Roundcube on this server and show its web address.
     */
    public function webmailInstall(Request $request, WebmailInstaller $webmail): RedirectResponse
    {
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253'],
        ]);

        $host = strtolower(trim($data['host']));

        if (preg_match(DnsZone::DOMAIN_REGEX, $host) !== 1 && filter_var($host, FILTER_VALIDATE_IP) === false) {
            return back()->withInput()->with('error', 'Use a domain name or an IP address for the webmail server name.');
        }

        try {
            $result = $webmail->install($host);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Webmail was not installed: '.$exception->getMessage());
        }

        Audit::log('mail.webmail.install', 'Installed webmail at '.$result['url']);

        return back()->with('status', 'Webmail is ready at '.$result['url'].'.');
    }

    /**
     * Write the Roundcube configuration, Apache handler and sign-on plugin
     * again. Use it when /webmail shows PHP code or the sign-on fails.
     */
    public function webmailRepair(WebmailInstaller $webmail): RedirectResponse
    {
        try {
            $output = $webmail->refresh();
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'Webmail was not repaired: '.$exception->getMessage());
        }

        Audit::log('mail.webmail.repair', 'Refreshed the Roundcube webmail setup');

        $first = trim((string) strtok($output, "\n"));

        return back()->with('status', 'Webmail setup is refreshed. '.($first !== '' ? $first : 'Open webmail again with Ctrl+F5.'));
    }

    public function webmailUrl(Request $request, WebmailInstaller $webmail): RedirectResponse
    {
        $data = $request->validate([
            'url' => ['nullable', 'string', 'max:190'],
        ]);

        try {
            $webmail->saveUrl($data['url'] ?? null);
        } catch (RuntimeException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        Audit::log('mail.webmail.url', 'Changed the webmail address');

        return back()->with('status', 'The webmail address is saved.');
    }

    /**
     * Check the DNS and the local mail ports for one domain.
     */
    public function test(Request $request, MailDelivery $mail): RedirectResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253', 'regex:'.DnsZone::DOMAIN_REGEX],
        ]);

        $domain = strtolower(trim($data['domain']));
        Audit::log('mail.test', 'Tested mail delivery for '.$domain);

        return back()->with('mail_test', [
            'domain' => $domain,
            'results' => $mail->test($domain),
        ]);
    }

    /**
     * Make a DKIM key and publish the record in the zone of this server.
     */
    public function dkim(Request $request, MailDelivery $mail, DnsZones $dns): RedirectResponse
    {
        $domain = $this->checkedDomain($request, $mail);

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
            $row = $zone->records()->where('name', $name)->where('type', 'TXT')->first();
            $before = $row?->only(['content', 'ttl']);
            $wasNew = $row === null;

            try {
                if ($wasNew) {
                    $row = $zone->records()->create([
                        'name' => $name,
                        'type' => 'TXT',
                        'content' => $record['txt'],
                        'ttl' => 3600,
                    ]);
                    $note = ' The DKIM key is made and the TXT record '.$name.' is added to the zone.';
                } else {
                    // A new key replaces the old one. The old record would fail DKIM.
                    $row->update(['content' => $record['txt'], 'ttl' => 3600]);
                    $note = ' The DKIM key is made and the TXT record '.$name.' is updated in the zone.';
                }

                $dns->sync($zone);
            } catch (Throwable $exception) {
                report($exception);

                try {
                    if ($wasNew) {
                        $row?->delete();
                    } elseif ($row !== null && $before !== null) {
                        $row->update($before);
                    }
                } catch (Throwable) {
                    // Keep the original error. The panel log has both.
                }

                $note .= ' The zone could not be updated, so the DNS record is unchanged: '.$exception->getMessage();
            }
        }

        Audit::log('mail.dkim', 'Made a DKIM key for '.$domain);

        return back()->with('status', $note);
    }

    /**
     * Add the SPF and DMARC records to the zone of this server.
     */
    public function dnsRecords(Request $request, MailDelivery $mail, DnsZones $dns): RedirectResponse
    {
        $domain = $this->checkedDomain($request, $mail);
        $zone = DnsZone::where('domain', $domain)->first();

        if ($zone === null) {
            return back()->with('error', 'This panel does not host the DNS zone of '.$domain.'. Add the records at your DNS provider.');
        }

        $added = 0;
        $created = [];

        $records = [
            ['name' => 'mail', 'type' => 'A', 'content' => $zone->ip ?: (string) config('panel.dns_ip')],
            ['name' => '@', 'type' => 'MX', 'content' => 'mail.'.$domain, 'priority' => 10],
            ['name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 a mx ~all'],
            ['name' => '_dmarc', 'type' => 'TXT', 'content' => 'v=DMARC1; p=none'],
        ];

        foreach ($records as $record) {
            if ($record['content'] === '') {
                continue;
            }

            $query = $zone->records()
                ->where('name', $record['name'])
                ->where('type', $record['type']);

            // Do not treat a site verification TXT record as an SPF record.
            if ($record['type'] === 'TXT') {
                $prefix = str_starts_with($record['content'], 'v=spf1')
                    ? 'v=spf1'
                    : (str_starts_with($record['content'], 'v=DMARC1') ? 'v=DMARC1' : '');

                if ($prefix !== '') {
                    $query->where('content', 'like', $prefix.'%');
                }
            }

            if ($query->exists()) {
                continue;
            }

            $row = $zone->records()->create($record + ['ttl' => 3600]);
            $created[] = $row->id;
            $added++;
        }

        try {
            if ($added > 0) {
                $dns->sync($zone);
            }
        } catch (Throwable $exception) {
            report($exception);

            // Keep the zone in step with the database: no half-added records.
            DnsRecord::whereIn('id', $created)->delete();

            return back()->with('error', 'The mail records are not saved. BIND refused the zone: '.$exception->getMessage());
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
     * The domain must have a mailbox, an alias or a catch-all in the panel.
     */
    private function checkedDomain(Request $request, MailDelivery $mail): string
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:190'],
        ]);

        $domain = strtolower(trim($data['domain']));

        abort_unless($mail->hasDomain($domain), 404);

        return $domain;
    }
}
