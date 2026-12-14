<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class LibraryLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale($request->cookie('library_locale') === 'ar' ? 'ar' : 'en');

        return $next($request);
    }
}
