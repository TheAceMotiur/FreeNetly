<?php

namespace App\Http\Controllers;

use App\Services\ServiceProbe;
use App\Services\StackManager;
use Inertia\Inertia;
use Inertia\Response;

class ServiceController extends Controller
{
    public function __invoke(ServiceProbe $probe, StackManager $stacks): Response
    {
        return Inertia::render('services/Index', [
            'summary' => $probe->summary(),
            'engines' => $stacks->engines(),
            'stack' => $stacks->payload(),
            'runtime' => [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'host' => gethostname() ?: 'localhost',
                'os' => PHP_OS_FAMILY,
                'panelVersion' => config('panel.version'),
            ],
        ]);
    }
}
