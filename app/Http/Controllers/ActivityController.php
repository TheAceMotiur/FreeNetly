<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\View\View;

class ActivityController extends Controller
{
    public function index(): View
    {
        return view('activity.index', [
            'entries' => ActivityLog::with('user')->latest()->paginate(100),
        ]);
    }
}
