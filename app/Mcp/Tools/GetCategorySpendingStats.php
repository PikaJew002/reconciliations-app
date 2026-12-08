<?php

namespace App\Mcp\Tools;

use App\Models\Category;
use App\Services\Reporting\CategoryStatsService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get_category_spending_stats')]
#[Description(<<<'TXT'
    Spending totals per category for a date range (inclusive), split into bills and expenses, with each category's
    share of its section total, uncategorized spend, and a daily average. Optionally includes income by category.
    Amounts are in dollars and positive for spend. Matches the app dashboard: categorized order items count toward
    their own categories, reimbursed spend is netted out, and unmatched pending spend counts on the date it was spent.
    TXT)]
#[IsReadOnly]
class GetCategorySpendingStats extends Tool
{
    public function handle(Request $request, CategoryStatsService $stats): Response|ResponseFactory
    {
        $validated = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'kinds' => ['sometimes', 'array', 'min:1'],
            'kinds.*' => ['string', 'in:'.implode(',', Category::kinds())],
        ], [
            'end_date.after_or_equal' => 'end_date must be on or after start_date.',
        ]);

        $kinds = array_values(array_unique(
            $validated['kinds'] ?? [Category::KIND_BILL, Category::KIND_EXPENSE],
        ));

        $result = $stats->forPeriod(
            $request->user()->id,
            CarbonImmutable::parse($validated['start_date']),
            CarbonImmutable::parse($validated['end_date']),
            $kinds,
        );

        return Response::structured($result);
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'start_date' => $schema->string()
                ->description('First day of the period, YYYY-MM-DD (inclusive).')
                ->required(),
            'end_date' => $schema->string()
                ->description('Last day of the period, YYYY-MM-DD (inclusive).')
                ->required(),
            'kinds' => $schema->array()
                ->items($schema->string()->enum(Category::kinds()))
                ->description('Category kinds to include: bill, expense, income. Defaults to ["bill", "expense"].'),
        ];
    }
}
