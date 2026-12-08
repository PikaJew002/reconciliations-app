<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\GetCategorySpendingStats;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Reconciliations Spending')]
#[Version('1.0.0')]
#[Instructions('Read-only spending reports for the signed-in user. Dates are YYYY-MM-DD and ranges are inclusive. Work out relative periods such as "last month" before calling.')]
class SpendingServer extends Server
{
    protected array $tools = [
        GetCategorySpendingStats::class,
    ];
}
