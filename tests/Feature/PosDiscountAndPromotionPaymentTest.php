<?php

namespace Tests\Feature;

use App\Livewire\Admin\Consultation\Consultation\Detail\AdminConsultationConsultationDetailIndex;
use App\Livewire\Admin\Sale\Pos\Detail\AdminSalePosDetailIndex;
use App\Livewire\Admin\Sale\Pos\Recipe\AdminSalePosRecipeIndexNew;
use App\Models\Branch\Branch;
use App\Models\Company\Company;
use App\Models\PaymentMethod\PaymentMethod;
use App\Models\Promotion\PromotionSimplified;
use App\Models\Spatie\Role;
use App\Models\Transaction\Transaction;
use App\Models\Transaction\TransactionDetail;
use App\Models\User;
use App\Models\User\UserType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Session;
use Livewire\Livewire;
use Tests\TestCase;

class PosDiscountAndPromotionPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function createPosEnvironment(): array
    {
        $company = Company::create([
            'name' => 'Starkids Medical Center',
            'code' => 'STRK',
            'email' => 'starkids@example.com',
            'phone' => '081234567890',
            'is_main' => true,
        ]);

        $branch = Branch::create([
            'company_id' => $company->id,
            'name' => 'Pusat',
            'code' => 'PST',
        ]);

        $userType = UserType::create([
            'name' => 'Umum',
            'company_id' => $company->id,
        ]);

        $cashier = User::factory()->create([
            'company_id' => $company->id,
            'user_type_id' => $userType->id,
        ]);

        $patient = User::factory()->create([
            'company_id' => $company->id,
            'user_type_id' => $userType->id,
        ]);

        $paymentMethod = PaymentMethod::create([
            'name' => 'Tunai',
            'company_id' => $company->id,
            'is_single_payment' => false,
        ]);

        $promotion = PromotionSimplified::create([
            'name' => 'Promo Diskon 300rb',
            'code' => 'PROMO300',
            'type' => 'discount',
            'discount_type' => 'fixed',
            'discount_value' => 300000,
            'minimum_purchase' => 500000,
            'is_active' => true,
            'is_unlimited' => true,
            'company_id' => $company->id,
        ]);

        return compact('company', 'branch', 'userType', 'cashier', 'patient', 'paymentMethod', 'promotion');
    }

    public function test_pos_recipe_new_loads_promotion_and_keeps_zero_remaining_bill_after_payment(): void
    {
        $env = $this->createPosEnvironment();
        $this->actingAs($env['cashier']);

        $transaction = Transaction::create([
            'code' => 'TRX-POS-001',
            'company_id' => $env['company']->id,
            'branch_id' => $env['branch']->id,
            'patient_id' => $env['patient']->id,
            'patient_name' => $env['patient']->name,
            'type' => 'resep',
            'status' => 'process',
            'sub_total_price' => 0,
            'grand_total_price' => 0,
        ]);

        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'name' => 'Tindakan Gigi',
            'type_transaction' => 'action',
            'quantity' => 1,
            'price' => 1330000,
            'sub_total_price' => 1330000,
        ]);

        Session::put('transaction_id', $transaction->id);

        Livewire::test(AdminSalePosRecipeIndexNew::class)
            ->set('promotion_simplified_id', $env['promotion']->id)
            ->set('payment_method_id', $env['paymentMethod']->id)
            ->set('payment_amount', '1.030.000')
            ->call('submitPayment');

        $transaction->refresh();
        $this->assertEquals($env['promotion']->id, $transaction->promotion_simplified_id);
        $this->assertEquals(300000, (float) $transaction->promotion_real);
        $this->assertEquals(1030000, (float) $transaction->grand_total_price);
        $this->assertEquals(1030000, (float) $transaction->payment_amount);
        $this->assertEquals(0, (float) $transaction->remaining_bill);

        // Simulasikan promo sudah nonaktif/kuota habis setelah pembayaran masuk, lalu halaman dibuka ulang
        $env['promotion']->update(['is_active' => false]);

        Livewire::test(AdminSalePosRecipeIndexNew::class)
            ->assertSet('promotion_simplified_id', $env['promotion']->id)
            ->call('updateTotal');

        $transaction->refresh();
        $this->assertEquals(300000, (float) $transaction->promotion_real);
        $this->assertEquals(1030000, (float) $transaction->grand_total_price);
        $this->assertEquals(0, (float) $transaction->remaining_bill);
    }

    public function test_pos_detail_recalculates_subtotal_freshly_and_preserves_discount_with_payment(): void
    {
        $env = $this->createPosEnvironment();
        $this->actingAs($env['cashier']);

        $transaction = Transaction::create([
            'code' => 'TRX-POS-002',
            'company_id' => $env['company']->id,
            'branch_id' => $env['branch']->id,
            'patient_id' => $env['patient']->id,
            'patient_name' => $env['patient']->name,
            'type' => 'non-resep',
            'status' => 'process',
            'sub_total_price_before_rounding' => 500000,
            'sub_total_price' => 500000,
            'grand_total_price' => 500000,
        ]);

        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'name' => 'Produk Kesehatan',
            'type_transaction' => 'medicine',
            'quantity' => 1,
            'price' => 1330000,
            'sub_total_price' => 1330000,
        ]);

        Session::put('transaction_id', $transaction->id);

        Livewire::test(AdminSalePosDetailIndex::class)
            ->set('discount_type', 'rupiah')
            ->set('discount', '300.000')
            ->set('payment_method_id', $env['paymentMethod']->id)
            ->set('payment_amount', '1.030.000')
            ->call('submitPayment');

        $transaction->refresh();
        $this->assertEquals(1330000, (float) $transaction->sub_total_price_before_rounding);
        $this->assertEquals(300000, (float) $transaction->discount_value);
        $this->assertEquals(1030000, (float) $transaction->grand_total_price);
        $this->assertEquals(1030000, (float) $transaction->payment_amount);
        $this->assertEquals(0, (float) $transaction->remaining_bill);
    }

    public function test_consultation_detail_mount_loads_existing_discount_and_promotion(): void
    {
        Role::firstOrCreate(['name' => 'Terapis', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Perawat', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);

        $env = $this->createPosEnvironment();
        $this->actingAs($env['cashier']);

        $transaction = Transaction::create([
            'code' => 'TRX-CONS-001',
            'company_id' => $env['company']->id,
            'branch_id' => $env['branch']->id,
            'patient_id' => $env['patient']->id,
            'patient_name' => $env['patient']->name,
            'type' => 'resep',
            'status' => 'process',
            'discount_type' => 'rupiah',
            'discount' => 300000,
            'discount_value' => 300000,
            'promotion_simplified_id' => $env['promotion']->id,
            'promotion_real' => 300000,
            'sub_total_price' => 1330000,
            'grand_total_price' => 1030000,
        ]);

        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'name' => 'Perawatan Gigi',
            'type_transaction' => 'action',
            'quantity' => 1,
            'price' => 1630000,
            'sub_total_price' => 1630000,
        ]);

        $transaction->transactionPayments()->create([
            'user_id' => $env['patient']->id,
            'payment_method_id' => $env['paymentMethod']->id,
            'payment_amount' => 1030000,
            'admin_fee' => 0,
            'payment_real' => 1030000,
            'company_id' => $env['company']->id,
        ]);

        Session::put('transaction_id', $transaction->id);

        Livewire::test(AdminConsultationConsultationDetailIndex::class)
            ->assertSet('promotion_simplified_id', $env['promotion']->id)
            ->assertSet('discount', '300.000')
            ->call('updateTotal');

        $transaction->refresh();
        $this->assertEquals(300000, (float) $transaction->promotion_real);
        $this->assertEquals(300000, (float) $transaction->discount_value);
        $this->assertEquals(1030000, (float) $transaction->grand_total_price);
        $this->assertEquals(0, (float) $transaction->remaining_bill);
    }

    public function test_consultation_detail_recalculates_grand_total_when_actions_added_or_deleted(): void
    {
        Role::firstOrCreate(['name' => 'Terapis', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Perawat', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);

        $env = $this->createPosEnvironment();
        $this->actingAs($env['cashier']);

        $transaction = Transaction::create([
            'code' => 'TRX-CONS-002',
            'company_id' => $env['company']->id,
            'branch_id' => $env['branch']->id,
            'patient_id' => $env['patient']->id,
            'patient_name' => $env['patient']->name,
            'type' => 'resep',
            'status' => 'process',
            'sub_total_price_before_rounding' => 150000,
            'sub_total_price' => 150000,
            'grand_total_price' => 150000,
        ]);

        Session::put('transaction_id', $transaction->id);

        // Tidak ada tindakan sama sekali -> harus jadi 0, bukan nyangkut 150.000
        Livewire::test(AdminConsultationConsultationDetailIndex::class)
            ->call('updateTotal');

        $transaction->refresh();
        $this->assertEquals(0, (float) $transaction->sub_total_price_before_rounding);
        $this->assertEquals(0, (float) $transaction->grand_total_price);

        // Tambah Biaya Konsultasi 200.000 & Administrasi 25.000 -> harus jadi 225.000
        TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'name' => 'Biaya Konsultasi',
            'type_transaction' => 'action',
            'quantity' => 1,
            'price' => 200000,
            'sub_total_price' => 200000,
        ]);

        $adminAction = TransactionDetail::create([
            'transaction_id' => $transaction->id,
            'name' => 'ADMINISTRASI',
            'type_transaction' => 'action',
            'quantity' => 1,
            'price' => 25000,
            'sub_total_price' => 25000,
        ]);

        $component = Livewire::test(AdminConsultationConsultationDetailIndex::class)
            ->call('updateTotal');

        $transaction->refresh();
        $this->assertEquals(225000, (float) $transaction->grand_total_price);

        // Hapus Administrasi -> harus turun kembali ke 200.000
        $component->call('deleteAction', [$adminAction->id]);

        $transaction->refresh();
        $this->assertEquals(200000, (float) $transaction->grand_total_price);
    }
}
