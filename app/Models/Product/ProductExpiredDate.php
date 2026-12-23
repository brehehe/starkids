<?php

namespace App\Models\Product;

use App\Models\Branch\Branch;
use App\Models\Company\Company;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductExpiredDate extends Model
{
    //
    use HasUuids, SoftDeletes;

    protected $guarded = ['id'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeSearch($query, $search)
    {
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('batch_number', 'ilike', '%'.$search.'%')
                    ->orWhere('expired_date', 'ilike', '%'.$search.'%')
                    ->orWhereHas('product', function ($q) use ($search) {
                        $q->where('name', 'ilike', '%'.$search.'%');
                    });
            });
        }

        return $query;
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($modelCreate) {
            $lastOrder = static::max('order');
            $modelCreate->order = $lastOrder ? $lastOrder + 1 : 1;
        });
    }

    /**
     * Get the Tailwind badge classes for this expired date:
     * - Red: <= 1 month remaining (or already expired)
     * - Yellow: > 1 month and <= 9 months remaining
     * - Green: > 9 months remaining
     */
    public function badgeClasses(): string
    {
        if (! $this->expired_date) {
            return 'bg-gray-100 text-gray-500 border border-gray-200';
        }

        $today = now()->startOfDay();
        $expDate = Carbon::parse($this->expired_date)->startOfDay();

        if ($expDate->lte($today->copy()->addMonth())) {
            return 'bg-red-100 text-red-700 border border-red-200';
        }

        if ($expDate->lte($today->copy()->addMonths(9))) {
            return 'bg-amber-100 text-amber-800 border border-amber-200';
        }

        return 'bg-emerald-50 text-emerald-700 border border-emerald-200';
    }
}
