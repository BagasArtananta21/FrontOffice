<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Str;

class UseDisplaySessionCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        if($request->is('display', 'display/*')) {
            config(['session.cookie' => Str::finish(config('session.cookie'), '-display')]);
        }

        return $next($request);
    }
}