<?php

namespace App\Services;

use App\Models\DavShare;
use App\Models\Mailbox;
use RuntimeException;

/**
 * Write the Radicale rights file: every mailbox with a calendar password
 * owns its collections, and each share opens one collection to one mailbox.
 */
class DavRights
{
    public function __construct(private readonly PanelHelper $helper) {}

    public function sync(): void
    {
        $owners = Mailbox::whereNotNull('dav_password')->orderBy('email')->pluck('email');
        $lines = [];

        foreach ($owners as $email) {
            $lines[] = 'own|'.$email;
        }

        foreach (DavShare::whereIn('owner_email', $owners->isEmpty() ? [''] : $owners->all())->orderBy('id')->get() as $share) {
            $lines[] = 'share|'.$share->owner_email.'|'.$share->collection.'|'.$share->grantee.'|'.$share->access;
        }

        try {
            $this->helper->runInput(implode("\n", $lines)."\n", 'dav:access');
        } catch (RuntimeException $exception) {
            report($exception);
        }
    }
}
