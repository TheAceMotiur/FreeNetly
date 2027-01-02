<?php

namespace App\Services;

use App\Models\Server;
use App\Support\Subdomains;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Checks that free subdomains can work before customers order them:
 * the wildcard DNS record points to the hosting server and HTTPS/SSL answers.
 * DNS is asked through DNS-over-HTTPS (Cloudflare), so the check works on
 * shared hosting where local DNS calls can be blocked.
 */
class SubdomainHealth
{
    /**
     * Run all checks for the enabled base domains and the hosting panels.
     *
     * @return list<array{name: string, ok: bool, detail: string}>
     */
    public function checks(FreeNetlyClient $defaultPanel): array
    {
        $checks = [];
        $ip = Subdomains::hostingIp();

        $checks[] = $ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)
            ? ['name' => 'Hosting server IP', 'ok' => true, 'detail' => 'New subdomains must point to '.$ip.'.']
            : ['name' => 'Hosting server IP', 'ok' => false, 'detail' => 'No hosting server IP is saved. Add it in Admin -> Settings -> Free subdomains.'];

        foreach (Subdomains::bases() as $base) {
            $result = $this->checkBase($base);
            $checks[] = [
                'name' => 'DNS and SSL: '.$base,
                'ok' => $result['ok'],
                'detail' => $result['message'],
            ];
        }

        $configured = 0;
        $errors = [];

        $panels = [['name' => 'Default panel', 'client' => $defaultPanel]];

        foreach (Server::where('is_active', true)->orderBy('priority')->orderBy('id')->get() as $server) {
            $panels[] = ['name' => 'Server: '.$server->name, 'client' => FreeNetlyClient::forServer($server)];
        }

        foreach ($panels as $panel) {
            if (! $panel['client']->configured()) {
                continue;
            }

            $configured++;

            try {
                $accounts = $panel['client']->accounts();
                $checks[] = [
                    'name' => 'Panel: '.$panel['name'],
                    'ok' => true,
                    'detail' => 'Connected. '.count($accounts).' account(s) loaded. Place one real order to confirm the panel accepts a subdomain domain.',
                ];
            } catch (Throwable $exception) {
                $errors[] = $panel['name'].': '.$exception->getMessage();
                $checks[] = ['name' => 'Panel: '.$panel['name'], 'ok' => false, 'detail' => $exception->getMessage()];
            }
        }

        if ($configured === 0) {
            $checks[] = ['name' => 'Hosting panel', 'ok' => false, 'detail' => 'No panel is connected. Connect the panel in Integrations or add a server in Admin -> Servers.'];
        }

        return $checks;
    }

    /**
     * Check one base domain: a random name under it must have an A record
     * that points to the hosting server IP, and HTTPS must answer with a
     * trusted certificate.
     *
     * @return array{ok: bool, base: string, host: string, records: list<string>, message: string}
     */
    public function checkBase(string $base): array
    {
        $base = strtolower(trim($base));
        $host = 'fncheck-'.strtolower(Str::random(6)).'.'.$base;
        $ip = Subdomains::hostingIp();
        $records = [];

        try {
            $response = Http::acceptJson()
                ->timeout(8)
                ->get('https://cloudflare-dns.com/dns-query', ['name' => $host, 'type' => 'A']);

            if (! $response->successful()) {
                return [
                    'ok' => false,
                    'base' => $base,
                    'host' => $host,
                    'records' => [],
                    'message' => 'The DNS lookup failed (HTTP '.$response->status().'). Try again in a moment.',
                ];
            }

            foreach ((array) ($response->json('Answer') ?? []) as $answer) {
                if (! is_array($answer)) {
                    continue;
                }

                if ((int) ($answer['type'] ?? 0) === 1 && ! empty($answer['data'])) {
                    $records[] = (string) $answer['data'];
                }
            }
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'base' => $base,
                'host' => $host,
                'records' => [],
                'message' => 'The DNS lookup failed: '.$exception->getMessage(),
            ];
        }

        if ($records === []) {
            return [
                'ok' => false,
                'base' => $base,
                'host' => $host,
                'records' => [],
                'message' => 'No A record for '.$host.'. Add the wildcard record in Spaceship DNS: type A, host *, value '.(filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'your hosting server IP').'.',
            ];
        }

        if (filter_var($ip, FILTER_VALIDATE_IP) && ! in_array($ip, $records, true)) {
            return [
                'ok' => false,
                'base' => $base,
                'host' => $host,
                'records' => $records,
                'message' => 'DNS points '.$host.' to '.implode(', ', $records).', but your hosting server IP is '.$ip.'. Change the wildcard A record.',
            ];
        }

        try {
            $response = Http::timeout(12)->withOptions(['verify' => true])->get('https://'.$host.'/');

            return [
                'ok' => true,
                'base' => $base,
                'host' => $host,
                'records' => $records,
                'message' => 'DNS points to '.implode(', ', $records).'. HTTPS answered with a trusted certificate (HTTP '.$response->status().').',
            ];
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'base' => $base,
                'host' => $host,
                'records' => $records,
                'message' => 'DNS is correct, but HTTPS failed for '.$host.': '.$exception->getMessage().' Check that the panel issues a free SSL certificate for subdomains.',
            ];
        }
    }
}
