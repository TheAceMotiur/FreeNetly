<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\WhmcsModule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WhmcsController extends Controller
{
    public function __invoke(WhmcsModule $module): BinaryFileResponse
    {
        $path = $module->build();

        return response()->download($path, 'freenetly-whmcs.zip')->deleteFileAfterSend(true);
    }
}
