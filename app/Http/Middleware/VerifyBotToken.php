<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyBotToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expectedToken = config('services.bot_api.token');

        if (!is_string($expectedToken) || $expectedToken === '') {
            return response()->json([
                'success' => false,
                'message' => 'Bot API token belum dikonfigurasi.',
            ], 503);
        }

        $providedToken = $request->bearerToken();

        if (!is_string($providedToken) || !hash_equals($expectedToken, $providedToken)) {
            return response()->json([
                'success' => false,
                'message' => 'Token tidak valid.',
            ], 401);
        }

        return $next($request);
    }
}
