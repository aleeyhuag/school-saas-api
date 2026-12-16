<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuthPayloadService;
use Illuminate\Http\Request;

class CurrentUserController extends Controller
{
    /**
     * Returns the currently authenticated user, their school, and their
     * roles. Every client (web + mobile) calls this when the app starts with
     * a stored token to know who's signed in and what they're allowed to see.
     * (Login now returns the same payload, so there is no second call after it.)
     */
    public function __invoke(Request $request, AuthPayloadService $payload)
    {
        return response()->json($payload->forUser($request->user()));
    }
}
