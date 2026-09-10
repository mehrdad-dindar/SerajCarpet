<div class="space-y-4" dir="rtl">

    {{-- ۱. سوئیچ وضعیت راننده (آنلاین / استراحت / آفلاین) --}}
    <div class="bg-white dark:bg-slate-900 p-2 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-sm flex items-center justify-between gap-1.5">
        <button
            wire:click="updateDriverStatus('active')"
            type="button"
            class="flex-1 py-2 rounded-xl text-xs font-black transition-all flex items-center justify-center gap-1.5 {{ $driverStatus === 'active' ? 'bg-emerald-500 text-white shadow-md shadow-emerald-500/30' : 'text-slate-500 hover:bg-slate-50 dark:hover:bg-slate-800' }}"
        >
            <span class="w-2 h-2 rounded-full {{ $driverStatus === 'active' ? 'bg-white animate-ping' : 'bg-emerald-500' }}"></span>
            <span>آماده / آنلاین</span>
        </button>

        <button
            wire:click="updateDriverStatus('break')"
            type="button"
            class="flex-1 py-2 rounded-xl text-xs font-black transition-all flex items-center justify-center gap-1.5 {{ $driverStatus === 'break' ? 'bg-amber-500 text-white shadow-md shadow-amber-500/30' : 'text-slate-500 hover:bg-slate-50 dark:hover:bg-slate-800' }}"
        >
            <span class="w-2 h-2 rounded-full {{ $driverStatus === 'break' ? 'bg-white animate-pulse' : 'bg-amber-500' }}"></span>
            <span>استراحت</span>
        </button>

        <button
            wire:click="updateDriverStatus('offline')"
            type="button"
            class="flex-1 py-2 rounded-xl text-xs font-black transition-all flex items-center justify-center gap-1.5 {{ $driverStatus === 'offline' ? 'bg-rose-500 text-white shadow-md shadow-rose-500/30' : 'text-slate-500 hover:bg-slate-50 dark:hover:bg-slate-800' }}"
        >
            <span class="w-2 h-2 rounded-full {{ $driverStatus === 'offline' ? 'bg-white' : 'bg-rose-500' }}"></span>
            <span>آفلاین</span>
        </button>
    </div>

    {{-- ۲. کارت وضعیت شیفت جاری با تایمر معکوس (Shift Header Card) --}}
    <div
        x-data="{
            endTimeStr: '{{ $shiftEndTimestamp }}',
            remainingSeconds: 0,
            timerInterval: null,
            timerText: '--:--',
            init() {
                if (!this.endTimeStr) {
                    this.timerText = 'بدون محدودیت';
                    return;
                }
                const target = new Date(this.endTimeStr).getTime();
                const updateTimer = () => {
                    const now = Date.now();
                    const diff = Math.floor((target - now) / 1000);
                    if (diff <= 0) {
                        this.remainingSeconds = 0;
                        this.timerText = 'پایان شیفت';
                        clearInterval(this.timerInterval);
                    } else {
                        this.remainingSeconds = diff;
                        const h = Math.floor(diff / 3600);
                        const m = Math.floor((diff % 3600) / 60);
                        const s = diff % 60;
                        this.timerText = (h > 0 ? h + ':' : '') + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
                    }
                };
                updateTimer();
                this.timerInterval = setInterval(updateTimer, 1000);
            }
        }"
        class="bg-gradient-to-l from-amber-600 via-amber-500 to-yellow-500 p-5 rounded-3xl text-white shadow-lg shadow-amber-500/20 relative overflow-hidden"
    >
        <div class="relative z-10 flex items-center justify-between">
            <div class="space-y-1">
                <span class="text-[11px] font-bold text-amber-100 uppercase tracking-wider block">شیفت کاری فعال امروز</span>
                <h2 class="text-lg font-black tracking-tight">
                    {{ $currentShiftTitle ?: 'شیفت آزاد' }}
                </h2>
                <span class="text-xs text-amber-100/90 font-mono" dir="ltr">{{ $currentShift }}</span>
            </div>

            {{-- شمارنده معکوس پایان شیفت --}}
            <div class="bg-white/15 backdrop-blur-md px-4 py-2.5 rounded-2xl border border-white/20 text-center min-w-[100px]">
                <span class="text-[10px] text-amber-100 font-bold block mb-0.5">فرصت انجام سفارشات</span>
                <span x-text="timerText" class="text-base font-black font-mono tracking-wider text-white">00:00</span>
            </div>
        </div>
    </div>

    {{-- ۳. کارت برجسته «توقف بعدی» (Next Destination Highlight) --}}
    @if($nextOrder)
        <div class="bg-white dark:bg-slate-900 p-5 rounded-3xl border-2 border-amber-500/80 shadow-md relative overflow-hidden">
            <div class="flex items-center justify-between mb-3">
                <div class="flex items-center gap-2">
                    <span class="p-2 rounded-xl bg-amber-500 text-white">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 5l7 7-7 7M5 5l7 7-7 7"/></svg>
                    </span>
                    <div>
                        <span class="text-[10px] font-bold text-amber-600 dark:text-amber-400 block">مقصد اولویت‌دار بعدی</span>
                        <h3 class="text-sm font-black text-slate-900 dark:text-white">
                            {{ $nextOrder->customer?->name ?? 'مشتری ناشناس' }} (#{{ $nextOrder->id }})
                        </h3>
                    </div>
                </div>

                <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300">
                    {{ $nextOrder->getStatusLabel() }}
                </span>
            </div>

            @if($nextOrder->address)
                <p class="text-xs text-slate-600 dark:text-slate-300 font-medium leading-relaxed mb-4 bg-slate-50 dark:bg-slate-800/60 p-3 rounded-2xl border border-slate-100 dark:border-slate-800">
                    <strong class="text-slate-900 dark:text-white">منطقه {{ $nextOrder->address->municipality_zone ?? '-' }}:</strong>
                    {{ $nextOrder->address->getFullAddress() }}
                </p>
            @endif

            <div class="grid grid-cols-2 gap-2.5">
                {{-- دکمه درشت مسیریابی با نشان --}}
                @if($nextOrder->address && $nextOrder->address->latitude)
                    <a
                        href="https://nshn.ir/?lat={{ $nextOrder->address->latitude }}&lng={{ $nextOrder->address->longitude }}"
                        target="_blank"
                        class="py-3 px-4 bg-sky-500 hover:bg-sky-600 active:scale-95 text-white font-black text-xs rounded-2xl flex items-center justify-center gap-2 shadow-md shadow-sky-500/20 transition"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <span>شروع مسیریابی</span>
                    </a>
                @endif

                {{-- دکمه تماس با مشتری --}}
                <a
                    href="tel:+98{{ (int) $nextOrder->customer?->phone }}"
                    class="py-3 px-4 bg-emerald-500 hover:bg-emerald-600 active:scale-95 text-white font-black text-xs rounded-2xl flex items-center justify-center gap-2 shadow-md shadow-emerald-500/20 transition"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                    <span>تماس با مشتری</span>
                </a>
            </div>
        </div>
    @endif

    {{-- ۴. ویجت‌های آماری سریع راننده و نوار پیشرفت حلقوی --}}
    <div class="grid grid-cols-2 gap-3">
        {{-- کارت راندمان حلقوی --}}
        <div class="bg-white dark:bg-slate-900 p-4 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm flex items-center justify-between">
            <div>
                <span class="text-[11px] font-bold text-slate-400 block mb-1">راندمان شیفت</span>
                <span class="text-2xl font-black font-mono text-slate-900 dark:text-white">{{ $efficiencyRate }}٪</span>
            </div>

            {{-- Circular Progress Bar با SVG --}}
            @php
                $radius = 24;
                $circumference = 2 * pi() * $radius;
                $strokeDashoffset = $circumference - ($circumference * $efficiencyRate / 100);
            @endphp
            <div class="relative w-14 h-14 flex items-center justify-center">
                <svg class="w-full h-full transform -rotate-90" viewBox="0 0 60 60">
                    <circle cx="30" cy="30" r="{{ $radius }}" stroke="currentColor" stroke-width="6" class="text-slate-100 dark:text-slate-800 fill-none" />
                    <circle
                        cx="30"
                        cy="30"
                        r="{{ $radius }}"
                        stroke="currentColor"
                        stroke-width="6"
                        stroke-dasharray="{{ $circumference }}"
                        stroke-dashoffset="{{ $strokeDashoffset }}"
                        stroke-linecap="round"
                        class="text-amber-500 fill-none transition-all duration-1000 ease-out"
                    />
                </svg>
            </div>
        </div>

        {{-- کارت مبالغ تسویه شده --}}
        <div class="bg-white dark:bg-slate-900 p-4 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm flex flex-col justify-between">
            <span class="text-[11px] font-bold text-slate-400 block">تسویه نقدی / کارتخوان</span>
            <div class="mt-2">
                <span class="text-lg font-black font-mono text-emerald-600 dark:text-emerald-400 block leading-tight">
                    {{ number_format($settledAmount) }}
                </span>
                <span class="text-[10px] text-slate-400">تومان وصولی امروز</span>
            </div>
        </div>

        {{-- فرش‌های جمع‌آوری شده --}}
        <div class="bg-white dark:bg-slate-900 p-4 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm flex items-center justify-between">
            <div>
                <span class="text-[11px] font-bold text-slate-400 block">جمع‌آوری شده</span>
                <span class="text-xl font-black font-mono text-slate-900 dark:text-white mt-1 block">
                    {{ $collectedCount }} <span class="text-xs font-normal text-slate-400">سفارش</span>
                </span>
            </div>
            <div class="w-10 h-10 rounded-2xl bg-indigo-50 dark:bg-indigo-950/50 text-indigo-500 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
            </div>
        </div>

        {{-- فرش‌های تحویل شده به مشتری --}}
        <div class="bg-white dark:bg-slate-900 p-4 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm flex items-center justify-between">
            <div>
                <span class="text-[11px] font-bold text-slate-400 block">تحویل و تسویه</span>
                <span class="text-xl font-black font-mono text-slate-900 dark:text-white mt-1 block">
                    {{ $deliveredCount }} <span class="text-xs font-normal text-slate-400">سفارش</span>
                </span>
            </div>
            <div class="w-10 h-10 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-500 flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
        </div>
    </div>

    {{-- دسترسی سریع به لیست کامل ماموریت‌ها --}}
    <a
        href="{{ route('driver.orders') }}"
        class="w-full py-3.5 px-4 bg-slate-900 dark:bg-slate-800 hover:bg-slate-800 text-white font-black text-xs rounded-2xl flex items-center justify-between shadow-md transition"
    >
        <span class="flex items-center gap-2">
            <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            <span>مشاهده و مدیریت کل ماموریت‌های شیفت ({{ $totalAssignedCount }} سفارش)</span>
        </span>
        <span>&larr;</span>
    </a>
</div>
