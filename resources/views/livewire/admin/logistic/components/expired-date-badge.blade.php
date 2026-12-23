@php
    $nearestExpired = $product->productExpiredDates->first();
    $expiredCount = $product->productExpiredDates->count();
@endphp

@if ($nearestExpired && $nearestExpired->expired_date)
    <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs font-semibold {{ $nearestExpired->badgeClasses() }}">
        {{ \Carbon\Carbon::parse($nearestExpired->expired_date)->format('d/m/Y') }}
        @if ($expiredCount > 1)
            <span class="text-[10px] opacity-80">(+{{ $expiredCount - 1 }})</span>
        @endif
    </span>
@else
    <span class="text-xs text-gray-400">-</span>
@endif
