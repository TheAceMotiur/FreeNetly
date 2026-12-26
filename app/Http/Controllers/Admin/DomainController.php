<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DomainController extends Controller
{
    public function index(): View
    {
        return view('admin.domains.index', [
            'domains' => Domain::with('user')->latest()->paginate(15),
        ]);
    }

    public function destroy(Domain $domain): RedirectResponse
    {
        $name = $domain->name;
        $domain->delete();

        return back()->with('status', $name.' is released and can be sold again.');
    }
}
