<?php

namespace App\Traits\Product;

use App\Models\Product\Product;
use App\Models\Product\ProductExpiredDate;
use App\Models\Product\ProductStock;
use Carbon\Carbon;

trait ManagesProductExpiredDatesTrait
{
    /** @var array<int, array{id: ?string, expired_date: string, batch_number: string, quantity: int|float}> */
    public array $expiredDates = [];

    /** @var array<int, string> */
    public array $deletedExpiredDateIds = [];

    /**
     * Load existing expired date entries for the given product.
     */
    protected function loadExpiredDatesForProduct(Product $product): void
    {
        $this->deletedExpiredDateIds = [];

        $this->expiredDates = $product->productExpiredDates()
            ->orderBy('expired_date', 'asc')
            ->get()
            ->map(function (ProductExpiredDate $item): array {
                return [
                    'id' => $item->id,
                    'expired_date' => $item->expired_date ? Carbon::parse($item->expired_date)->format('Y-m-d') : '',
                    'batch_number' => (string) ($item->batch_number ?? ''),
                    'quantity' => (int) ($item->quantity ?? 0),
                ];
            })
            ->values()
            ->toArray();
    }

    /**
     * Reset expired date state when closing modals.
     */
    protected function resetExpiredDatesState(): void
    {
        $this->expiredDates = [];
        $this->deletedExpiredDateIds = [];
    }

    /**
     * Append a blank expired date row in the modal.
     */
    public function addExpiredDateRow(): void
    {
        $this->expiredDates[] = [
            'id' => null,
            'expired_date' => '',
            'batch_number' => '',
            'quantity' => 0,
        ];
    }

    /**
     * Remove an expired date row and queue persisted IDs for deletion.
     */
    public function removeExpiredDateRow(int $index): void
    {
        if (! isset($this->expiredDates[$index])) {
            return;
        }

        $id = $this->expiredDates[$index]['id'] ?? null;
        if (! empty($id)) {
            $this->deletedExpiredDateIds[] = $id;
        }

        unset($this->expiredDates[$index]);
        $this->expiredDates = array_values($this->expiredDates);
    }

    /**
     * Validation rules for optional expired date rows.
     *
     * @return array<string, string>
     */
    protected function expiredDateValidationRules(): array
    {
        return [
            'expiredDates' => 'array',
            'expiredDates.*.expired_date' => 'nullable|date',
            'expiredDates.*.batch_number' => 'nullable|string|max:255',
            'expiredDates.*.quantity' => 'nullable|integer|min:0',
        ];
    }

    /**
     * Persist additions, updates, and deletions of product expired dates.
     */
    protected function syncExpiredDates(
        Product $product,
        ProductStock $stock,
        string $branchId,
        string $companyId,
        ?string $userId
    ): void {
        if (! empty($this->deletedExpiredDateIds)) {
            ProductExpiredDate::where('product_id', $product->id)
                ->where('company_id', $companyId)
                ->whereIn('id', $this->deletedExpiredDateIds)
                ->delete();
        }

        foreach ($this->expiredDates as $row) {
            $dateValue = trim((string) ($row['expired_date'] ?? ''));

            // Skip completely empty new rows so users can leave expired date blank.
            if ($dateValue === '') {
                if (! empty($row['id'])) {
                    ProductExpiredDate::where('product_id', $product->id)
                        ->where('company_id', $companyId)
                        ->where('id', $row['id'])
                        ->delete();
                }

                continue;
            }

            $batchNumber = trim((string) ($row['batch_number'] ?? ''));
            $quantity = max(0, (int) ($row['quantity'] ?? 0));

            if (! empty($row['id'])) {
                ProductExpiredDate::where('id', $row['id'])
                    ->where('product_id', $product->id)
                    ->where('company_id', $companyId)
                    ->update([
                        'product_stock_id' => $stock->id,
                        'branch_id' => $branchId,
                        'expired_date' => $dateValue,
                        'batch_number' => $batchNumber !== '' ? $batchNumber : null,
                        'quantity' => $quantity,
                        'user_id' => $userId,
                    ]);
            } else {
                ProductExpiredDate::create([
                    'product_stock_id' => $stock->id,
                    'product_id' => $product->id,
                    'branch_id' => $branchId,
                    'expired_date' => $dateValue,
                    'batch_number' => $batchNumber !== '' ? $batchNumber : null,
                    'quantity' => $quantity,
                    'user_id' => $userId,
                    'company_id' => $companyId,
                ]);
            }
        }
    }
}
