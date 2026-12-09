<?php

namespace App\Http\Middleware;

use App\Services\StackManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStackInstalled
{
    public function __construct(private readonly StackManager $stacks) {}

    /**
     * Send every panel request to the installer until a web stack is chosen,
     * so no page can offer settings the server does not have.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->stacks->installed() !== null) {
            return $next($request);
        }

        if ($request->is('installer', 'installer/*')) {
            return $next($request);
        }

        return redirect()->route('installer.index');
    }
}
