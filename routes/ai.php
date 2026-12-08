<?php

use App\Mcp\Servers\SpendingServer;
use Laravel\Mcp\Facades\Mcp;

// OAuth discovery metadata and dynamic client registration, backed by Passport.
Mcp::oauthRoutes();

Mcp::web('/mcp/spending', SpendingServer::class)
    ->middleware('auth:api')
    ->name('mcp.spending');
