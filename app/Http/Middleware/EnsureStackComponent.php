<?php

namespace App\Http\Middleware;

use App\Services\StackManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStackComponent
{
    public function __construct(private readonly StackManager $stacks) {}

    /**
     * Keep features the installed stack does not include out of reach.
     */
    public function handle(Request $request, Closure $next, string $component): Response
    {
        if ($this->stacks->hasComponent($component)) {
            return $next($request);
        }

        return redirect()
            ->route('dashboard')
            ->with('error', 'The installed stack does not include the '.$component.' component. Add it in the software installer first.');
    }
}
