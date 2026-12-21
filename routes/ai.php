<?php

use App\Mcp\Servers\SkiSchoolServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Http\Middleware\CheckToken;

// Discovery and client registration are public, so they are rate limited.
Route::middleware('throttle:30,1')->group(fn () => Mcp::oauthRoutes());

Mcp::web('/mcp', SkiSchoolServer::class)
    ->middleware(['auth:mcp', CheckToken::using(Registrar::OAUTH_SCOPE), 'throttle:120,1']);
