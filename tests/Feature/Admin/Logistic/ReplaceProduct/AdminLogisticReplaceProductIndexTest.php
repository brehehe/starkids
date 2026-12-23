<?php

namespace Tests\Feature\Admin\Logistic\ReplaceProduct;

use App\Livewire\Admin\Logistic\ReplaceProduct\AdminLogisticReplaceProductIndex;
use App\Models\Branch\Branch;
use App\Models\Company\Company;
use App\Models\Product\Product;
use App\Models\Product\ProductExpiredDate;
use App\Models\Product\ProductStock;
use App\Models\Spatie\Role;
use App\Models\User;
use App\Models\User\UserCompanyRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLogisticReplaceProductIndexTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(Company $company): User
    {
        $role = Role::firstOrCreate([
            'name' => 'Super Admin',
            'guard_name' => 'web',
        ]);

        $user = User::factory()->create([
            'type_user' => 'employee',
            'company_id' => $company->id,
        ]);

        UserCompanyRole::create([
            'user_id' => $user->id,
            'company_id' => $company->id,
            'role_id' => $role->uuid,
            'is_active' => true,
        ]);

        return $user;
    }

    public function test_can_update_stock_without_expired_date_and_with_expired_date_crud(): void
    {
        $company = Company::create([
            'name' => 'Test Company',
            'code' => 'CO003',
            'phone' => '08123456789',
            'email' => 'test3@company.com',
            'is_main' => true,
        ]);
        $branch = Branch::create([
            'company_id' => $company->id,
            'name' => 'Test Branch',
            'is_main' => true,
        ]);

        $user = $this->createUserWithRole($company);

        $product = Product::create([
            'company_id' => $company->id,
            'name' => 'Vitamin C 500mg',
            'sku_number' => 'VITC500',
        ]);

        $stock = ProductStock::create([
            'product_id' => $product->id,
            'branch_id' => $branch->id,
            'company_id' => $company->id,
            'quantity' => 5,
        ]);

        $this->actingAs($user);

        // 1. Update stock while skipping expired date (optional)
        Livewire::test(AdminLogisticReplaceProductIndex::class)
            ->call('openUpdateStockModal', $product->id)
            ->set('newQuantity', 12)
            ->set('updateReason', 'Penyesuaian stok tanpa expired')
            ->call('updateStock')
            ->assertHasNoErrors();

        $this->assertEquals(12, $stock->fresh()->quantity);
        $this->assertDatabaseCount('product_expired_dates', 0);

        // 2. Add expired date and update it
        $expDate = now()->addDays(20)->format('Y-m-d');

        Livewire::test(AdminLogisticReplaceProductIndex::class)
            ->call('openUpdateStockModal', $product->id)
            ->call('addExpiredDateRow')
            ->set('expiredDates.0.expired_date', $expDate)
            ->set('expiredDates.0.batch_number', 'VIT-001')
            ->set('expiredDates.0.quantity', 12)
            ->call('updateStock')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('product_expired_dates', [
            'product_id' => $product->id,
            'expired_date' => $expDate,
            'batch_number' => 'VIT-001',
            'quantity' => 12,
            'deleted_at' => null,
        ]);

        $savedExpired = ProductExpiredDate::where('product_id', $product->id)->first();

        // 3. Remove expired date conditionally
        Livewire::test(AdminLogisticReplaceProductIndex::class)
            ->call('openUpdateStockModal', $product->id)
            ->assertCount('expiredDates', 1)
            ->call('removeExpiredDateRow', 0)
            ->call('updateStock')
            ->assertHasNoErrors();

        $this->assertSoftDeleted('product_expired_dates', [
            'id' => $savedExpired->id,
        ]);
    }

    public function test_expired_date_badge_colors_follow_nine_and_one_month_thresholds(): void
    {
        $redAlreadyExpired = new ProductExpiredDate(['expired_date' => now()->subDays(5)->format('Y-m-d')]);
        $redWithinOneMonth = new ProductExpiredDate(['expired_date' => now()->addDays(20)->format('Y-m-d')]);
        $yellowWithinNineMonths = new ProductExpiredDate(['expired_date' => now()->addMonths(5)->format('Y-m-d')]);
        $greenOverNineMonths = new ProductExpiredDate(['expired_date' => now()->addMonths(11)->format('Y-m-d')]);

        $this->assertStringContainsString('bg-red-100', $redAlreadyExpired->badgeClasses());
        $this->assertStringContainsString('bg-red-100', $redWithinOneMonth->badgeClasses());
        $this->assertStringContainsString('bg-amber-100', $yellowWithinNineMonths->badgeClasses());
        $this->assertStringContainsString('bg-emerald-50', $greenOverNineMonths->badgeClasses());
    }
}
