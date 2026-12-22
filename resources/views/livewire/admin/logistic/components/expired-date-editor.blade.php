<div class="bg-gray-50/70 p-3.5 rounded-xl border border-gray-200/80">
    <div class="flex items-center justify-between gap-2 mb-2.5">
        <div class="text-xs font-bold text-gray-700 uppercase tracking-wider flex items-center gap-1.5">
            <i class="fas fa-calendar-alt text-amber-600"></i>
            Expired Date (Opsional)
        </div>
        <button type="button" wire:click="addExpiredDateRow"
            class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 rounded-lg text-xs font-semibold transition cursor-pointer">
            <i class="fas fa-plus text-[10px]"></i>
            Tambah Expired
        </button>
    </div>

    @if (count($expiredDates) > 0)
        <div class="space-y-2">
            @foreach ($expiredDates as $idx => $expRow)
                <div wire:key="exp-row-{{ $idx }}-{{ $expRow['id'] ?? 'new' }}"
                    class="grid grid-cols-12 gap-2 items-start bg-white p-2 rounded-lg border border-gray-200">
                    <div class="col-span-5">
                        <label class="block text-[11px] font-medium text-gray-600 mb-0.5">Tanggal Expired</label>
                        <input type="date" wire:model="expiredDates.{{ $idx }}.expired_date"
                            class="form-control text-xs py-1.5">
                        @error("expiredDates.{$idx}.expired_date")
                            <p class="text-[11px] text-red-600 mt-0.5">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="col-span-4">
                        <label class="block text-[11px] font-medium text-gray-600 mb-0.5">No. Batch</label>
                        <input type="text" wire:model="expiredDates.{{ $idx }}.batch_number"
                            placeholder="Opsional" class="form-control text-xs py-1.5">
                    </div>
                    <div class="col-span-2">
                        <label class="block text-[11px] font-medium text-gray-600 mb-0.5">Qty</label>
                        <input type="number" min="0" step="1" wire:model="expiredDates.{{ $idx }}.quantity"
                            placeholder="0" class="form-control text-xs py-1.5">
                    </div>
                    <div class="col-span-1 flex justify-center pt-5">
                        <button type="button" wire:click="removeExpiredDateRow({{ $idx }})"
                            title="Hapus Expired Date"
                            class="p-1.5 text-red-500 hover:text-red-700 hover:bg-red-50 rounded-lg transition cursor-pointer">
                            <i class="fas fa-trash text-xs"></i>
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <p class="text-xs text-gray-500 italic">
            Belum ada data expired date. Klik <strong>Tambah Expired</strong> jika ingin mengisi, atau lewati jika tidak diperlukan.
        </p>
    @endif
</div>
