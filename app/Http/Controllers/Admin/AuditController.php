<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Auditor;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The audit trail: reseller and administrator actions, newest first.
 */
class AuditController extends Controller
{
    public function __invoke(Request $request, Auditor $auditor): Response
    {
        return Inertia::render('admin/Audit', [
            'rows' => $auditor->payload($this->currentUser($request))['rows'],
        ]);
    }
}
