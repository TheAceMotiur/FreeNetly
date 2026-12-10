<?php

namespace App\Http\Controllers;

use App\Models\MailAccount;
use App\Services\Webmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Webmail single sign-on and the discovery files mail clients ask for.
 */
class WebmailController extends Controller
{
    public function __construct(private readonly Webmail $webmail) {}

    public function redirect(Request $request, MailAccount $mailAccount): RedirectResponse|Response
    {
        $target = $this->webmail->target($mailAccount, (string) $request->query('token', ''));

        if ($target === null) {
            return response('The webmail link has expired or webmail is not configured.', 410);
        }

        return redirect()->away($target);
    }

    public function autodiscover(Request $request): Response
    {
        return response($this->webmail->autodiscover($this->domain($request)), 200, ['Content-Type' => 'application/xml']);
    }

    public function autoconfig(Request $request): Response
    {
        return response($this->webmail->autoconfig($this->domain($request)), 200, ['Content-Type' => 'application/xml']);
    }

    private function domain(Request $request): string
    {
        $domain = strtolower((string) $request->query('domain', ''));
        abort_unless(preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain) === 1, 404);

        return $domain;
    }
}
