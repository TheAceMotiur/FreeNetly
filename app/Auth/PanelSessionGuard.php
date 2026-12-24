<?php

namespace App\Auth;

use Illuminate\Auth\SessionGuard;

/**
 * The panel login guard.
 *
 * The session key keeps the name of the default Laravel guard, so an update
 * does not end the sessions that are active now. The "remember me" cookie
 * gets a second name on the admin port, so one panel cannot sign the other
 * panel in.
 */
class PanelSessionGuard extends SessionGuard
{
    public function getName()
    {
        return 'login_'.$this->name.'_'.sha1(SessionGuard::class);
    }

    public function getRecallerName()
    {
        $part = config('panel.admin_session') ? '_admin' : '';

        return 'remember_'.$this->name.$part.'_'.sha1(SessionGuard::class);
    }
}
