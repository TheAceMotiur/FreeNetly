<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Show the end of the panel log for an admin. The file is not downloadable.
 */
class AdminLogsController extends Controller
{
    public function index(Request $request): View
    {
        $file = storage_path('logs/laravel.log');
        $lines = [];

        if (is_readable($file)) {
            $content = (string) @file_get_contents($file);
            $lines = array_slice(preg_split('/\R/', $content) ?: [], -400);
        }

        return view('admin.logs', [
            'lines' => $lines,
            'path' => $file,
            'exists' => is_file($file),
        ]);
    }
}
