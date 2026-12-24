<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Az MCP-végpont kapuja a token ellenőrzése után: csak aktív irodai
 * felhasználó, beállított kétlépcsős azonosítással. Minden kérésnél újra
 * ellenőrzi, így a felhasználó letiltása azonnal elvágja a ChatGPT-t is.
 */
class EnsureChatGptAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->canUseChatGpt()) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => $request->json('id'),
                'error' => [
                    'code' => -32003,
                    'message' => $user instanceof User && ! \App\Support\TwoFactor::enabled()
                        ? $user->chatGptBlockReason()
                        : 'A ChatGPT-kapcsolatot csak aktív irodai felhasználó használhatja, beállított kétlépcsős azonosítással.',
                ],
            ], 403);
        }

        return $next($request);
    }
}
