<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class Controller
{
    protected function api(Request $request): bool
    {
        return $request->is('api/*');
    }

    protected function written(Request $request, mixed $data, string $message, int $status = 200): Response
    {
        return $this->api($request) ? response()->json($data, $status) : back()->with('status', $message);
    }

    protected function authorizeRole(Request $request, string ...$roles): void
    {
        abort_unless(in_array($request->user()->role, $roles, true), 403);
    }
}
