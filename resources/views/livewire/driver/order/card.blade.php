<div
    x-data="{
        startX: 0,
        currentX: 0,
        distance: 0,
        swiping: false,
        threshold: 85,

        onTouchStart(e) {
            this.startX = e.touches[0].clientX;
            this.swiping = true;
        },
        onTouchMove(e) {
            if (!this.swiping) return;
            this.currentX = e.touches[0].clientX;
            let diff = this.currentX - this.startX;
            // محدود کردن بازه درگ به منفی ۱۱۰ تا مثبت ۱۱۰ پیکسل
            this.distance = Math.max(-110, Math.min(110, diff));
        },
        onTouchEnd() {
            if (!this.swiping) return;
            // در حالت RTL: کشیدن به راست یعنی رفتن به سمت اعداد مثبت
            if (this.distance > this.threshold) {
                if (navigator.vibrate) navigator.vibrate(50);
                window.location.href = 'tel:+98' + parseInt('{{ $order->customer?->phone }}');
            } else if (this.distance < -this.threshold) {
                if (navigator.vibrate) navigator.vibrate(50);
                @if($order->address && $order->address->latitude)
                    window.open('https://nshn.ir/?lat={{ $order->address->latitude }}&lng={{ $order->address->longitude }}', '_blank');
                @endif
            }
            this.distance = 0;
            this.swiping = false;
        }
    }"
    class="relative overflow-hidden rounded-3xl mb-4 select-none shadow-sm"
>
    {{-- لایه پس‌زمینه اکشن‌ها هنگام کشیدن با لمس --}}
    <div class="absolute inset-0 flex justify-between items-center px-6 font-bold text-white text-xs">
        {{-- سوایپ به راست: تماس --}}
        <div class="flex items-center gap-2 bg-emerald-500 absolute inset-y-0 right-0 w-1/2 px-6 justify-start">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
            <span>تماس با مشتری</span>
        </div>

        {{-- سوایپ به چپ: مسیریابی --}}
        <div class="flex items-center gap-2 bg-sky-500 absolute inset-y-0 left-0 w-1/2 px-6 justify-end">
            <span>مسیریابی نشان</span>
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
        </div>
    </div>

    {{-- کارت اصلی که روی صفحه حرکت می‌کند --}}
    <div
        x-on:touchstart="onTouchStart($event)"
        x-on:touchmove="onTouchMove($event)"
        x-on:touchend="onTouchEnd()"
        x-bind:style="'transform: translateX(' + distance + 'px); transition: ' + (swiping ? 'none' : 'transform 0.25s ease-out')"
        class="relative bg-white dark:bg-slate-900 p-5 rounded-3xl border border-slate-200/80 dark:border-slate-800 z-10 transition-shadow"
    >
        {{-- هدر کارت: نام مشتری و نشان وضعیت --}}
        <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100 dark:border-slate-800">
            <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-2xl bg-amber-50 dark:bg-amber-900/30 text-amber-600 dark:text-amber-400 flex items-center justify-center font-black text-base shadow-sm">
                    #{{ $order->id }}
                </div>
                <div>
                    <h3 class="text-base font-black text-slate-900 dark:text-white leading-tight">
                        {{ $order->customer?->name ?? 'مشتری ناشناس' }}
                    </h3>
                    <div class="flex items-center gap-2 mt-1">
                        <span class="text-xs font-mono text-slate-500 dark:text-slate-400" dir="ltr">
                            {{ $order->customer?->phone }}
                        </span>
                        @if($order->customer?->phone2)
                            <span class="text-slate-300 dark:text-slate-600">•</span>
                            <span class="text-xs font-mono text-slate-400" dir="ltr">
                                {{ $order->customer->phone2 }}
                            </span>
                        @endif
                    </div>
                </div>
            </div>

            <span class="px-3 py-1 rounded-full text-[11px] font-black border bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800">
                {{ $order->getStatusLabel() }}
            </span>
        </div>

        {{-- بدنه کارت: جزئیات آدرس و منطقه --}}
        <div class="py-3.5 space-y-2">
            @if($order->address)
                <div class="flex items-start gap-2 text-xs font-medium text-slate-700 dark:text-slate-300 leading-relaxed">
                    <svg class="w-4 h-4 text-amber-500 mt-0.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span>
                        <strong class="text-slate-900 dark:text-white">منطقه {{ $order->address->municipality_zone ?? '-' }} ({{ $order->address->neighbourhood ?? 'تهران' }}):</strong>
                        {{ $order->address->getFullAddress() }}
                    </span>
                </div>
                @if($order->address->description)
                    <div class="text-[11px] bg-amber-50/70 dark:bg-slate-800/60 p-2.5 rounded-xl text-amber-900 dark:text-amber-200 border border-amber-100 dark:border-slate-700">
                        یادداشت آدرس: {{ $order->address->description }}
                    </div>
                @endif
            @else
                <div class="text-xs text-rose-500 font-bold flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span>فاقد آدرس ثبت‌شده (تماس تلفنی الزامی است)</span>
                </div>
            @endif
        </div>

        {{-- نوار دکمه‌های اقدام سریع لمسی --}}
        <div class="grid grid-cols-3 gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
            {{-- اگر سفارش در وضعیت آماده تحویل یا لیست پخش باشد: رفتن به تحویل، در غیر این صورت: کارشناسی --}}
            @if(in_array($order->status?->name, ['ready_for_delivery', 'in_distribution_list']))
                <a href="{{ route('driver.orders.deliver', $order) }}" class="col-span-1 py-2.5 px-3 bg-sky-500 hover:bg-sky-600 active:scale-95 text-white font-extrabold text-xs rounded-2xl flex items-center justify-center gap-1.5 shadow-md shadow-sky-500/20 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span>تحویل و تسویه</span>
                </a>
            @else
                <a href="{{ route('driver.orders.edit', $order) }}" class="col-span-1 py-2.5 px-3 bg-emerald-500 hover:bg-emerald-600 active:scale-95 text-white font-extrabold text-xs rounded-2xl flex items-center justify-center gap-1.5 shadow-md shadow-emerald-500/20 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>کارشناسی</span>
                </a>
            @endif

            {{-- دکمه تماس با مشتری --}}
            <button wire:click="customerCall('{{ $order->customer?->phone }}')" type="button" class="py-2.5 px-3 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-800 dark:text-slate-200 font-extrabold text-xs rounded-2xl flex items-center justify-center gap-1.5 transition active:scale-95">
                <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                <span>تماس</span>
            </button>

            {{-- دکمه مسیریابی نشان --}}
            @if($order->address && $order->address->latitude)
                <button wire:click="direction({{ $order->address->id }})" type="button" class="py-2.5 px-3 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-800 dark:text-slate-200 font-extrabold text-xs rounded-2xl flex items-center justify-center gap-1.5 transition active:scale-95">
                    <svg class="w-4 h-4 text-sky-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span>مسیریابی</span>
                </button>
            @else
                <button disabled class="py-2.5 px-3 bg-slate-50 dark:bg-slate-800/40 text-slate-400 font-bold text-xs rounded-2xl cursor-not-allowed">
                    فاقد لوکیشن
                </button>
            @endif
        </div>
    </div>
</div>
