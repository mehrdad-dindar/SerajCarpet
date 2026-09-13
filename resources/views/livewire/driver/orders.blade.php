<div class="space-y-4 pb-44" dir="rtl">

    {{-- نوار هدر شیفت و تعداد توقف‌ها --}}
    <div class="bg-white dark:bg-slate-900 p-4 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm flex items-center justify-between">
        <div>
            <span class="text-[10px] font-bold text-amber-600 dark:text-amber-400 block">لیست مانیفست تردد</span>
            <h2 class="text-sm font-black text-slate-900 dark:text-white mt-0.5">
                {{ $shiftTitle ?: 'شیفت آزاد' }}
            </h2>
        </div>

        <div class="flex items-center gap-2">
            <span class="px-3 py-1 rounded-2xl bg-amber-500 text-white font-mono font-black text-xs shadow-sm">
                {{ $orderedMissions->count() }} ایستگاه
            </span>
            <a href="{{ route('driver.map') }}" class="p-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300" title="نمایش مسیر روی نقشه">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
            </a>
        </div>
    </div>

    {{-- لیست کارت‌های سفارش به ترتیب اولویت TSP --}}
    @if($orderedMissions->isNotEmpty())
        <div>
            @foreach($orderedMissions as $index => $order)
                <livewire:driver.order.card
                    :order="$order"
                    :stop-number="$index + 1"
                    :key="'mission-' . $order->id"
                />
            @endforeach
        </div>
    @else
        <div class="p-8 text-center bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 space-y-3">
            <div class="w-12 h-12 rounded-2xl bg-amber-50 text-amber-500 mx-auto flex items-center justify-center">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">سفارشی برای این شیفت تخصیص داده نشده است.</h3>
            <p class="text-xs text-slate-400">به محض تخصیص سفارش جدید توسط انباردار یا بارگیری، لیست خودکار بروزرسانی می‌شود.</p>
        </div>
    @endif

</div>
