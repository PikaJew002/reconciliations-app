<?php

namespace App\Services\Reporting;

use App\Models\Category;
use App\Services\Plans\PlannedOccurrenceGenerator;
use Carbon\CarbonImmutable;

/**
 * Per-category spend (and optionally income) stats for an arbitrary date range,
 * using the same CategorySpendQuery contract the dashboard uses.
 */
class CategoryStatsService
{
    public function __construct(
        protected CategorySpendQuery $query,
        protected PlannedOccurrenceGenerator $generator,
    ) {}

    /**
     * @param  list<string>  $kinds  subset of Category::kinds()
     * @return array<string, mixed>
     */
    public function forPeriod(
        int $userId,
        CarbonImmutable $startDate,
        CarbonImmutable $endDate,
        array $kinds,
    ): array {
        $from = $startDate->startOfDay();
        $to = $endDate->addDay()->startOfDay();

        if (in_array(Category::KIND_INCOME, $kinds, true)) {
            $this->generator->ensureForUser($userId);
        }

        $categories = Category::query()
            ->where('user_id', $userId)
            ->whereIn('kind', $kinds)
            ->with('parent:id,name')
            ->orderBy('name')
            ->get();

        $spendTotals = [];
        $uncategorized = [];

        if (array_intersect([Category::KIND_BILL, Category::KIND_EXPENSE], $kinds) !== []) {
            $spendTotals = $this->query->categoryTotalsForUser($userId, $from, $to);

            foreach ($this->query->orderComponentCategoryTotalsForUser($userId, $from, $to) as $categoryId => $amount) {
                $spendTotals[$categoryId] = round(($spendTotals[$categoryId] ?? 0) + $amount, 2);
            }
        }

        if (in_array(Category::KIND_BILL, $kinds, true)) {
            $uncategorized[Category::KIND_BILL] = $this->query->uncategorizedBillSpendForUser($userId, $from, $to);
        }

        if (in_array(Category::KIND_EXPENSE, $kinds, true)) {
            $uncategorized[Category::KIND_EXPENSE] = round(
                $this->query->uncategorizedExpenseSpendForUser($userId, $from, $to)
                + $this->query->orderComponentUncategorizedSpendForUser($userId, $from, $to),
                2,
            );
        }

        $incomeTotals = [];

        if (in_array(Category::KIND_INCOME, $kinds, true)) {
            $incomeTotals = $this->query->incomeCategoryTotalsForUser($userId, $from, $to);
            $uncategorized[Category::KIND_INCOME] = $this->query->uncategorizedIncomeForUser($userId, $from, $to);
        }

        $days = (int) $startDate->diffInDays($endDate) + 1;
        $sections = [];

        foreach ($kinds as $kind) {
            $totals = $kind === Category::KIND_INCOME ? $incomeTotals : $spendTotals;

            $rows = $categories
                ->where('kind', $kind)
                ->map(fn (Category $category): array => [
                    'id' => $category->id,
                    'name' => $category->name,
                    'parent' => $category->parent?->name,
                    'amount' => round((float) ($totals[$category->id] ?? 0), 2),
                ])
                ->filter(fn (array $row): bool => abs($row['amount']) >= 0.01)
                ->sortBy([['amount', 'desc'], ['name', 'asc']])
                ->values();

            $uncategorizedAmount = $uncategorized[$kind] ?? 0.0;
            $total = round((float) $rows->sum('amount') + $uncategorizedAmount, 2);

            $sections[$kind] = [
                'total' => $total,
                'daily_average' => round($total / $days, 2),
                'categories' => $rows
                    ->map(fn (array $row): array => $row + [
                        'percent_of_total' => $this->percentOf($row['amount'], $total),
                    ])
                    ->all(),
                'uncategorized' => [
                    'amount' => $uncategorizedAmount,
                    'percent_of_total' => $this->percentOf($uncategorizedAmount, $total),
                ],
            ];
        }

        $totalSpend = round(
            ($sections[Category::KIND_BILL]['total'] ?? 0) + ($sections[Category::KIND_EXPENSE]['total'] ?? 0),
            2,
        );

        return [
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'days' => $days,
            ],
            'total_spend' => $totalSpend,
            'total_income' => $sections[Category::KIND_INCOME]['total'] ?? null,
            'sections' => $sections,
        ];
    }

    protected function percentOf(float $part, float $whole): ?float
    {
        if ($whole <= 0) {
            return null;
        }

        return round(($part / $whole) * 100, 1);
    }
}
