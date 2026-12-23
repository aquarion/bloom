<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Services\Bluesky\BlueskyOAuth;
use Illuminate\Http\JsonResponse;

class BlueskyClientController extends Controller
{
    public function __construct(private BlueskyOAuth $oauth) {}

    public function metadata(): JsonResponse
    {
        return response()->json($this->oauth->config()->metadata());
    }

    public function jwks(): JsonResponse
    {
        return response()->json($this->oauth->config()->jwks());
    }
}
