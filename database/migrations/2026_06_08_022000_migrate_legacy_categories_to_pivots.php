<?php

use App\Models\ExpenseCategory;
use App\Models\MonthlyExpense;
use App\Models\Organization;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Services\TenantManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $serviceCatCount = 0;
            $servicePivotCount = 0;
            $expenseCatCount = 0;
            $expensePivotCount = 0;
            $orgCount = 0;

            // ---- Pass 1: per-org service category collapse + create default ExpenseCategories ----
            Organization::chunk(50, function ($organizations) use (&$serviceCatCount, &$servicePivotCount, &$expenseCatCount, &$orgCount) {
                foreach ($organizations as $organization) {
                    $orgCount++;

                    TenantManager::setCurrentTenant($organization);

                    // ---- 1. Service categories: collapse free-text ----
                    $services = $organization->services()
                        ->whereNotNull('category')
                        ->get();

                    $groups = [];
                    foreach ($services as $service) {
                        $key = mb_strtolower(trim($service->category));
                        $groups[$key][] = $service;
                    }

                    foreach ($groups as $key => $svcGroup) {
                        $canonical = ucfirst(mb_strtolower(trim($svcGroup[0]->category)));

                        $category = ServiceCategory::firstOrCreate(['name' => $canonical]);

                        if ($category->wasRecentlyCreated) {
                            $serviceCatCount++;
                        }

                        foreach ($svcGroup as $service) {
                            $linkExists = DB::table('service_category_service')
                                ->where('service_category_id', $category->id)
                                ->where('service_id', $service->id)
                                ->exists();

                            if (! $linkExists) {
                                DB::table('service_category_service')->insert([
                                    'service_category_id' => $category->id,
                                    'service_id' => $service->id,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                                $servicePivotCount++;
                            }

                            if ($service->category !== null) {
                                $service->category = null;
                                $service->save();
                            }
                        }
                    }

                    // ---- 2. Create 12 default ExpenseCategory records ----
                    foreach (ExpenseCategory::DEFAULTS as $name) {
                        $expCat = ExpenseCategory::firstOrCreate(['name' => $name]);

                        if ($expCat->wasRecentlyCreated) {
                            $expenseCatCount++;
                        }
                    }
                }
            });

            // ---- Pass 2: batch-load all expense categories (every org now seeded) and link expenses ----
            // We bypass the global scope and group by organization_id so each per-org lookup remains
            // tenant-isolated while only paying for a single SELECT across the whole table.
            $expenseCategoryIndex = ExpenseCategory::withoutGlobalScopes()
                ->get(['id', 'organization_id', 'name'])
                ->groupBy('organization_id');

            Organization::chunk(50, function ($organizations) use (&$expensePivotCount, $expenseCategoryIndex) {
                foreach ($organizations as $organization) {
                    TenantManager::setCurrentTenant($organization);

                    $monthlyExpenses = $organization->monthlyExpenses()
                        ->whereNotNull('category')
                        ->get();

                    if ($monthlyExpenses->isEmpty()) {
                        continue;
                    }

                    $orgCategories = ($expenseCategoryIndex->get($organization->id) ?? collect())
                        ->keyBy(fn ($ec) => mb_strtolower(trim($ec->name)));

                    foreach ($monthlyExpenses as $monthlyExpense) {
                        $key = mb_strtolower(trim($monthlyExpense->category));
                        $match = $orgCategories->get($key);

                        if ($match) {
                            $linkExists = DB::table('expense_category_monthly_expense')
                                ->where('expense_category_id', $match->id)
                                ->where('monthly_expense_id', $monthlyExpense->id)
                                ->exists();

                            if (! $linkExists) {
                                DB::table('expense_category_monthly_expense')->insert([
                                    'expense_category_id' => $match->id,
                                    'monthly_expense_id' => $monthlyExpense->id,
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ]);
                                $expensePivotCount++;
                            }

                            if ($monthlyExpense->category !== null) {
                                $monthlyExpense->category = null;
                                $monthlyExpense->save();
                            }
                        }
                    }
                }
            });

            TenantManager::clearCurrentTenant();

            Log::info("Migration [migrate_legacy_categories_to_pivots]: created {$serviceCatCount} service categories, {$servicePivotCount} service pivot rows, {$expenseCatCount} expense categories, {$expensePivotCount} expense pivot rows across {$orgCount} organizations.");
        });
    }

    public function down(): void
    {
        // WARNING: This down() is inherently lossy. The up() migration collapsed
        // multiple free-text variants (e.g., "Cabelo", "cabelo", " Cabelo ") into
        // single canonical categories. The original per-row text cannot be restored.
        // We restore the canonical category name as a best-effort replacement.

        DB::transaction(function () {
            Service::withTrashed()
                ->whereHas('categories')
                ->chunk(100, function ($services) {
                    foreach ($services as $service) {
                        $cat = $service->categories()->first();
                        if ($cat && $service->category === null) {
                            $service->category = $cat->name;
                            $service->save();
                        }
                    }
                });

            MonthlyExpense::withTrashed()
                ->whereHas('categories')
                ->chunk(100, function ($expenses) {
                    foreach ($expenses as $expense) {
                        $cat = $expense->categories()->first();
                        if ($cat && $expense->category === null) {
                            $expense->category = $cat->name;
                            $expense->save();
                        }
                    }
                });
        });
    }
};
