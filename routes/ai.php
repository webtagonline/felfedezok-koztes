<?php

use App\Http\Middleware\EnsureChatGptAccess;
use App\Mcp\Servers\KikotoServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| ChatGPT (MCP) kapcsolat
|--------------------------------------------------------------------------
|
| /.well-known/oauth-* : a ChatGPT innen tudja meg, hol kell belépni.
| /oauth/register       : a ChatGPT itt regisztrálja magát (csak chatgpt.com visszairányítással).
| /oauth/authorize      : a felhasználó itt lép be (2FA) és engedélyezi a kapcsolatot.
| /mcp                  : az eszközök; tokennel, csak irodai felhasználónak.
|
*/

Route::middleware('throttle:20,1')->group(function () {
    Mcp::oauthRoutes();
});

Mcp::web('/mcp', KikotoServer::class)
    ->middleware(['auth:api', EnsureChatGptAccess::class, 'throttle:120,1']);
