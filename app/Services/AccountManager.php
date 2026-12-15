<?php

namespace App\Services;

use App\Models\HostingPackage;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Creates a hosting account: Apache site, website row and panel login.
 */
class AccountManager
{
    public function __construct(
        private readonly ApacheSites $sites,
        private readonly DnsZones $dns,
    ) {}

    public function create(
        HostingPackage $package,
        string $domain,
        string $name,
        string $email,
        string $password,
        ?User $reseller = null,
    ): User {
        $php = $this->phpVersion();

        $this->sites->create($domain, $php);

        try {
            $user = DB::transaction(function () use ($package, $domain, $name, $email, $password, $php, $reseller) {
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => $password,
                    'must_change_password' => true,
                    'role' => 'operator',
                    'package_id' => $package->id,
                    'domain' => $domain,
                    'reseller_id' => $reseller?->id,
                ]);

                Website::create([
                    'domain' => $domain,
                    'document_root' => $this->sites->documentRoot($domain),
                    'system_user' => SiteUser::forDomain($domain),
                    'php_version' => $php,
                    'https' => false,
                    'user_id' => $user->id,
                ]);

                return $user;
            });
        } catch (Throwable $exception) {
            try {
                $this->sites->delete($domain);
            } catch (Throwable) {
                // Keep the original error: the site may be partly created.
            }

            throw $exception;
        }

        try {
            $this->dns->createIfMissing($domain);
        } catch (RuntimeException $exception) {
            report($exception);
        }

        Audit::log(
            'account.create',
            'Created account '.$domain.' with package '.$package->name
                .($reseller ? ' for reseller '.$reseller->domain : '')
        );

        return $user;
    }

    private function phpVersion(): string
    {
        $versions = PhpVersions::available();
        $default = (string) config('panel.default_php');

        // The default may name a version this server does not have. Use a
        // version that has FPM, or the helper stops with an error.
        if (in_array($default, $versions, true)) {
            return $default;
        }

        return $versions[0] ?? $default;
    }
}
