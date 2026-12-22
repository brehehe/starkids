<?php

namespace App\Livewire\Admin\Logistic\ReplaceProduct;

use App\Helpers\AlertHelper;
use App\Imports\ProductImport;
use App\Models\Product\Product;
use App\Models\Product\ProductStock;
use App\Traits\Branch\BranchTrait;
use App\Traits\Product\ManagesProductExpiredDatesTrait;
use App\Traits\Product\ProductStockTrait;
use App\Traits\Report\HasReportExportTrait;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Log;
use Maatwebsite\Excel\Facades\Excel;

class AdminLogisticReplaceProductIndex extends Component
{
    use BranchTrait, HasReportExportTrait, ManagesProductExpiredDatesTrait, ProductStockTrait, WithFileUploads, WithPagination;

    protected $queryString = [
        // 'page' => ['except' => 1], // Ini akan menghapus ?page=1 dari URL
        'search' => ['except' => ''],
    ];

    public $search = '';

    public $perPage = 5;

    public $import;

    // Stock update modal
    public $selectedProductId;

    public $newQuantity;

    public $updateReason;

    public function openModal()
    {
        return $this->dispatch('open-modal', ['id' => 'modal']);
    }

    public function closeModal()
    {
        $this->reset(['import']);

        return $this->dispatch('close-modal', ['id' => 'modal']);
    }

    public function openUpdateStockModal($productId)
    {
        $this->reset(['newQuantity', 'updateReason']);
        $this->resetExpiredDatesState();
        $this->selectedProductId = $productId;

        // Load current product data
        $product = Product::with(['productStock', 'productExpiredDates'])->find($productId);
        if ($product) {
            if ($product->productStock) {
                $this->newQuantity = $product->productStock->quantity;
            }
            $this->loadExpiredDatesForProduct($product);
        }

        return $this->dispatch('open-modal', ['id' => 'update-stock-modal']);
    }

    public function closeUpdateStockModal()
    {
        $this->reset(['selectedProductId', 'newQuantity', 'updateReason']);
        $this->resetExpiredDatesState();

        return $this->dispatch('close-modal', ['id' => 'update-stock-modal']);
    }

    public function updateStock()
    {
        $this->validate(array_merge([
            'newQuantity' => 'required|numeric|min:0',
            'updateReason' => 'nullable|string|min:5',
        ], $this->expiredDateValidationRules()), [
            'newQuantity.required' => 'Kuantitas harus diisi',
            'newQuantity.numeric' => 'Kuantitas harus berupa angka',
            'newQuantity.min' => 'Kuantitas tidak boleh negatif',
            'updateReason.required' => 'Alasan perubahan harus diisi',
            'updateReason.min' => 'Alasan minimal 5 karakter',
            'expiredDates.*.expired_date.date' => 'Format tanggal expired tidak valid',
            'expiredDates.*.quantity.integer' => 'Qty batch harus berupa angka bulat',
            'expiredDates.*.quantity.min' => 'Qty batch tidak boleh negatif',
        ]);

        try {
            DB::beginTransaction();

            $product = Product::with(['productStock'])->find($this->selectedProductId);

            if (! $product) {
                throw new \Exception('Produk tidak ditemukan');
            }

            $branch = $this->getBranchOne();
            $companyId = auth()->user()->company_id;
            $oldQuantity = $product->productStock ? $product->productStock->quantity : 0;

            // Update or create stock
            if ($product->productStock) {
                $product->productStock->update(['quantity' => $this->newQuantity]);
                $stock = $product->productStock;
            } else {
                $stock = ProductStock::create([
                    'product_id' => $product->id,
                    'branch_id' => $branch->id,
                    'quantity' => $this->newQuantity,
                    'company_id' => $companyId,
                ]);
            }

            $this->syncExpiredDates($product, $stock, $branch->id, $companyId, auth()->id());

            // Log the stock update
            Log::info('Stock updated manually', [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'old_quantity' => $oldQuantity,
                'new_quantity' => $this->newQuantity,
                'reason' => $this->updateReason,
                'user_id' => auth()->id(),
            ]);

            DB::commit();
            $this->closeUpdateStockModal();
            AlertHelper::success('Berhasil', 'Stok produk berhasil diperbarui!');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Stock update failed', [
                'error' => $e->getMessage(),
                'product_id' => $this->selectedProductId,
                'user_id' => auth()->id(),
            ]);
            AlertHelper::error('Gagal', 'Terjadi kesalahan saat memperbarui stok.');
        }
    }

    public function saveImport()
    {
        $this->validate([
            'import' => 'required|file|mimes:xlsx,xls|max:10240', // Max 10MB
        ]);

        try {
            DB::beginTransaction();
            $file = $this->import;
            $import = new ProductImport;
            Excel::import($import, $file);
            $results = $import->getResults();
            DB::commit();
            $this->closeModal();
            AlertHelper::success('Berhasil', 'Sesuaikan Produk Berhasil!');

            return;
        } catch (\Exception $e) {
            DB::rollBack();
            AlertHelper::error('Gagal', 'Terjadi kesalahan saat mengimpor data. Silakan coba lagi.');
            Log::error('Replace Product Import failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'user_id' => auth()->id(),
            ]);

            return;
        }
    }

    public function exportExcel()
    {
        $products = $this->getProductStocksQuery()->get();
        $headings = ['No', 'SKU Number', 'Nama Produk', 'HNA', 'Quantity', 'Satuan', 'Expired Date', 'Total Persediaan'];
        $rows = [];

        foreach ($products as $idx => $product) {
            $qty = (float) ($product->productStock->quantity ?? 0);
            $hna = (float) ($product->productPrice->hpp_average ?? 0);
            $total = $qty * $hna;
            $nearestExpired = $product->productExpiredDates->first();

            $rows[] = [
                $idx + 1,
                $product->sku_number ?? '-',
                $product->name ?? '-',
                $hna,
                $qty,
                $product->unit->name ?? '-',
                $nearestExpired?->expired_date ? Carbon::parse($nearestExpired->expired_date)->format('d/m/Y') : '-',
                $total,
            ];
        }

        return $this->exportExcelResponse('logistic_sesuaikan_produk', $headings, $rows, 'Sesuaikan Produk');
    }

    public function exportPDF()
    {
        $products = $this->getProductStocksQuery()->get();
        $columns = [
            ['label' => 'No', 'align' => 'center', 'width' => '30px'],
            ['label' => 'SKU Number', 'align' => 'left', 'width' => '90px'],
            ['label' => 'Nama Produk', 'align' => 'left'],
            ['label' => 'HNA', 'align' => 'right', 'width' => '85px'],
            ['label' => 'Quantity', 'align' => 'right', 'width' => '60px'],
            ['label' => 'Satuan', 'align' => 'center', 'width' => '45px'],
            ['label' => 'Expired Date', 'align' => 'center', 'width' => '75px'],
            ['label' => 'Total Persediaan', 'align' => 'right', 'width' => '95px'],
        ];

        $rows = [];
        $totalQty = 0;
        $totalVal = 0;

        foreach ($products as $idx => $product) {
            $qty = (float) ($product->productStock->quantity ?? 0);
            $hna = (float) ($product->productPrice->hpp_average ?? 0);
            $total = $qty * $hna;
            $totalQty += $qty;
            $totalVal += $total;
            $nearestExpired = $product->productExpiredDates->first();

            $rows[] = [
                $idx + 1,
                e($product->sku_number ?? '-'),
                e($product->name ?? '-'),
                'Rp '.number_format($hna),
                number_format($qty),
                e($product->unit->name ?? '-'),
                $nearestExpired?->expired_date ? Carbon::parse($nearestExpired->expired_date)->format('d/m/Y') : '-',
                'Rp '.number_format($total),
            ];
        }

        $totals = ['Total', '', '', '', number_format($totalQty), '', '', 'Rp '.number_format($totalVal)];

        return $this->exportPDFResponse('logistic_sesuaikan_produk', 'Laporan Penyesuaian Produk Logistik', $columns, $rows, 'portrait', $totals);
    }

    public function render()
    {
        return view(
            'livewire.admin.logistic.replace-product.admin-logistic-replace-product-index',
            [
                'products' => $this->getProductStocks(),
            ]
        )
            ->extends('layout.app')
            ->section('content');
    }
}
