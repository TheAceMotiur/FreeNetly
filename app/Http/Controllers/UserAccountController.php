<?php

namespace App\Http\Controllers;

use App\Services\AccountUsage;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserAccountController extends Controller
{
    public function show(Request $request, AccountUsage $usage): View
    {
        $user = $request->user();

        return view('account.show', [
            'user' => $user,
            'package' => $user->package,
            'usage' => $usage->summary($user),
        ]);
    }
}
