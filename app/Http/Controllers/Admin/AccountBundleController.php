<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountBundleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class AccountBundleController extends Controller
{
    public function export(User $user, AccountBundleService $bundles): BinaryFileResponse
    {
        $path = $bundles->export($user);

        return response()->download($path, $user->username.'-account.zip')->deleteFileAfterSend(true);
    }

    public function import(Request $request, AccountBundleService $bundles): RedirectResponse
    {
        $request->validate([
            'bundle' => ['required', 'file', 'max:51200'],
        ]);

        $file = $request->file('bundle');
        $zip = new ZipArchive;

        if ($file === null || $zip->open($file->getRealPath()) !== true) {
            return back()->with('error', 'This file is not a zip bundle.');
        }

        $json = $zip->getFromName('account.json');
        $zip->close();

        if ($json === false || $json === '') {
            return back()->with('error', 'This zip has no account.json. It is not a FreeNetly bundle.');
        }

        $payload = json_decode($json, true);

        if (! is_array($payload)) {
            return back()->with('error', 'account.json is not valid JSON.');
        }

        try {
            $result = $bundles->import($this->currentUser($request), $payload);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $message = $result['user']->email.' was imported with '.$result['websites'].' website(s).';

        if ($result['skipped'] !== []) {
            $message .= ' Skipped domains that are already on this server: '.implode(', ', $result['skipped']).'.';
        }

        return back()->with('success', $message.' The new account needs a password reset link.');
    }
}
