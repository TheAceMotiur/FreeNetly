<?php

namespace App\Http\Controllers;

use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\Website;
use App\Services\Audit;
use App\Services\MailAccounts;
use App\Services\StorageUsage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class MailController extends Controller
{
    public function index(Request $request, StorageUsage $usage): View
    {
        $user = $request->user();
        $admin = $request->routeIs('admin.mail.*');
        $scope = fn ($query) => $admin ? $query : $query->where('user_id', $user->id);
        $mailboxes = $scope(Mailbox::with('website'))->orderBy('email')->get();

        // A mailbox can grow without limit on disk, so show the real size.
        $sizes = [];
        $total = 0;

        foreach ($mailboxes as $mailbox) {
            $bytes = $usage->mailboxBytes((string) $mailbox->email);
            $sizes[$mailbox->id] = $bytes;
            $total += $bytes;
        }

        return view($admin ? 'admin.mail.index' : 'mail.index', [
            'mailboxes' => $mailboxes,
            'sizes' => $sizes,
            'totalBytes' => $total,
            'aliases' => $scope(MailAlias::with('website'))->orderBy('alias')->get(),
            'websites' => $scope(Website::query())->orderBy('domain')->get(),
            'prefix' => $admin ? 'admin.mail' : 'mail',
        ]);
    }

    public function store(Request $request, MailAccounts $mail): RedirectResponse
    {
        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'local' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9]([a-z0-9._-]{0,30}[a-z0-9])?$/'],
            'password' => ['required', 'string', 'min:8', 'max:64'],
            'quota_mb' => ['required', 'integer', 'min:128', 'max:10240'],
        ]);

        $website = Website::findOrFail($data['website_id']);
        $this->authorizeSite($request, $website);

        $email = $data['local'].'@'.$website->domain;

        if (Mailbox::where('email', $email)->exists() || MailAlias::where('alias', $email)->exists()) {
            return back()->withInput()->with('error', 'The address '.$email.' is already used.');
        }

        try {
            $mailbox = $mail->create($request->user(), $website, $data['local'], $data['password'], $data['quota_mb']);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The mailbox could not be created: '.$exception->getMessage());
        }

        Audit::log('mail.create', 'Created mailbox '.$mailbox->email);

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'The mailbox '.$email.' is ready. Use mail.'.$website->domain.' for IMAP and SMTP.');
    }

    public function password(Request $request, Mailbox $mailbox, MailAccounts $mail): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $mailbox->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:64'],
        ]);

        $mail->changePassword($mailbox, $data['password']);

        Audit::log('mail.password', 'Changed the password of '.$mailbox->email);

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'The password of '.$mailbox->email.' is changed. Use it in your mail program now. The old mail stays.');
    }

    public function quota(Request $request, Mailbox $mailbox, MailAccounts $mail): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $mailbox->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'quota_mb' => ['required', 'integer', 'min:128', 'max:10240'],
        ]);

        $mail->changeQuota($mailbox, (int) $data['quota_mb']);

        Audit::log('mail.quota', 'Set the quota of '.$mailbox->email.' to '.$data['quota_mb'].' MB');

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'The quota of '.$mailbox->email.' is now '.$data['quota_mb'].' MB. The mail stays.');
    }

    public function destroy(Request $request, Mailbox $mailbox, MailAccounts $mail): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $mailbox->user_id === $request->user()->id, 403);

        try {
            $mail->delete($mailbox);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The mailbox could not be removed: '.$exception->getMessage());
        }

        Audit::log('mail.delete', 'Removed mailbox '.$mailbox->email);

        return redirect()->route($this->indexRoute($request))->with('status', 'The mailbox '.$mailbox->email.' is removed.');
    }

    public function aliasStore(Request $request, MailAccounts $mail): RedirectResponse
    {
        $data = $request->validate([
            'website_id' => ['required', 'integer', 'exists:websites,id'],
            'local' => ['required', 'string', 'max:32', 'regex:/^[a-z0-9]([a-z0-9._-]{0,30}[a-z0-9])?$/'],
            'destination' => ['required', 'email', 'max:253'],
        ]);

        $website = Website::findOrFail($data['website_id']);
        $this->authorizeSite($request, $website);

        $alias = $data['local'].'@'.$website->domain;

        if (Mailbox::where('email', $alias)->exists() || MailAlias::where('alias', $alias)->exists()) {
            return back()->withInput()->with('error', 'The address '.$alias.' is already used.');
        }

        $mail->addAlias($request->user(), $website, $data['local'], strtolower($data['destination']));

        Audit::log('mail.alias', 'Added alias '.$alias.' to '.$data['destination']);

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'The alias '.$alias.' now goes to '.$data['destination'].'.');
    }

    public function aliasDestroy(Request $request, MailAlias $alias): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $alias->user_id === $request->user()->id, 403);

        $address = $alias->alias;
        $alias->delete();

        Audit::log('mail.alias.delete', 'Removed alias '.$address);

        return redirect()->route($this->indexRoute($request))->with('status', 'The alias '.$address.' is removed.');
    }

    private function indexRoute(Request $request): string
    {
        return $request->routeIs('admin.mail.*') ? 'admin.mail.index' : 'mail.index';
    }

    private function authorizeSite(Request $request, Website $website): void
    {
        $user = $request->user();

        abort_unless($user->isAdmin() || $website->user_id === $user->id, 403);
    }
}
