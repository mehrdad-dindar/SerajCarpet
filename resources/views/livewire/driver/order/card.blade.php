<div
    x-data="{
        startX: 0,
        currentX: 0,
        distance: 0,
        swiping: false,
        threshold: 85,
        showNavModal: false,

        onTouchStart(e) {
            this.startX = e.touches[0].clientX;
            this.swiping = true;
        },
        onTouchMove(e) {
            if (!this.swiping) return;
            this.currentX = e.touches[0].clientX;
            let diff = this.currentX - this.startX;
            this.distance = Math.max(-110, Math.min(110, diff));
        },
        onTouchEnd() {
            if (!this.swiping) return;
            if (this.distance > this.threshold) {
                if (navigator.vibrate) navigator.vibrate(50);
                window.location.href = 'tel:+98' + parseInt('{{ $order->customer?->phone }}');
            } else if (this.distance < -this.threshold) {
                if (navigator.vibrate) navigator.vibrate(50);
                this.showNavModal = true;
            }
            this.distance = 0;
            this.swiping = false;
        },
        copyAddress(text) {
            navigator.clipboard.writeText(text);
            alert('آدرس در حافظه کپی شد.');
        }
    }"
    class="relative overflow-hidden rounded-3xl mb-4 select-none shadow-sm"
>
    {{-- لایه پس‌زمینه اکشن‌های سوایپ --}}
    <div class="absolute inset-0 flex justify-between items-center px-6 font-bold text-white text-xs">
        <div class="flex items-center gap-2 bg-emerald-500 absolute inset-y-0 right-0 w-1/2 px-6 justify-start">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
            <span>تماس با مشتری</span>
        </div>

        <div class="flex items-center gap-2 bg-sky-500 absolute inset-y-0 left-0 w-1/2 px-6 justify-end">
            <span>انتخاب مسیریاب</span>
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
        </div>
    </div>

    {{-- کارت اصلی --}}
    <div
        x-on:touchstart="onTouchStart($event)"
        x-on:touchmove="onTouchMove($event)"
        x-on:touchend="onTouchEnd()"
        x-bind:style="'transform: translateX(' + distance + 'px); transition: ' + (swiping ? 'none' : 'transform 0.25s ease-out')"
        class="relative bg-white dark:bg-slate-900 p-5 rounded-3xl border border-slate-200/80 dark:border-slate-800 z-10 transition-shadow"
    >
        @php
            $isDistribution = in_array($order->status?->name, ['ready_for_delivery', 'in_distribution_list']);
        @endphp

        {{-- هدر کارت همراه با شماره ایستگاه مسیر بهینه --}}
        <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100 dark:border-slate-800">
            <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-2xl flex flex-col items-center justify-center font-mono font-black text-xs shadow-sm {{ $isDistribution ? 'bg-sky-50 text-sky-600 dark:bg-sky-950/60 dark:text-sky-400' : 'bg-amber-50 text-amber-600 dark:bg-amber-950/60 dark:text-amber-400' }}">
                    @if($stopNumber)
                        <span class="text-[9px] font-sans font-bold leading-none text-slate-400">ایستگاه</span>
                        <span class="text-sm leading-none mt-0.5">{{ $stopNumber }}</span>
                    @else
                        #{{ $order->id }}
                    @endif
                </div>
                <div>
                    <div class="flex items-center gap-2">
                        <h3 class="text-base font-black text-slate-900 dark:text-white leading-tight">
                            {{ $order->customer?->name ?? 'مشتری ناشناس' }}
                        </h3>
                        <span class="text-[10px] font-mono text-slate-400">#{{ $order->id }}</span>
                    </div>

                    {{-- نمایش نشان‌های مجاز برای راننده --}}
                    @if($order->customer && $order->customer->driverVisibleBadges->isNotEmpty())
                        <div class="flex items-center gap-1.5 flex-wrap my-1.5">
                            @foreach($order->customer->driverVisibleBadges as $badge)
                                @php
                                    $badgeColorClass = match ($badge->color) {
                                        'danger'  => 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300 border-rose-200 dark:border-rose-800',
                                        'warning' => 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300 border-amber-200 dark:border-amber-800',
                                        'success' => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800',
                                        'info'    => 'bg-sky-50 text-sky-700 dark:bg-sky-950/50 dark:text-sky-300 border-sky-200 dark:border-sky-800',
                                        default   => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300 border-slate-200 dark:border-slate-700',
                                    };
                                @endphp
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black border flex items-center gap-1 {{ $badgeColorClass }}">
                                    <span>{{ $badge->name }}</span>
                                </span>
                            @endforeach
                        </div>
                    @endif

                    <div class="flex items-center gap-2 mt-1">
                        <span class="text-xs font-mono text-slate-500 dark:text-slate-400" dir="ltr">
                            {{ $order->customer?->phone }}
                        </span>
                        {{-- نشان نوع عملیات لجستیک --}}
                        <span class="text-slate-300 dark:text-slate-700">•</span>
                        <span class="text-[11px] font-bold {{ $isDistribution ? 'text-sky-600 dark:text-sky-400' : 'text-amber-600 dark:text-amber-400' }}">
                            {{ $isDistribution ? '📦 تحویل فرش تمیز' : '🚚 جمع‌آوری فرش کثیف' }}
                        </span>
                    </div>
                </div>
            </div>

            <span class="px-2.5 py-1 rounded-full text-[10px] font-black border bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700">
                {{ $order->getStatusLabel() }}
            </span>
        </div>

        {{-- نمایش کادر هشدارهای مهم دفتر برای راننده درباره این مشتری --}}
        @if($order->customer && $order->customer->driverVisibleComments->isNotEmpty())
            <div class="my-3 p-3 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-900 dark:text-amber-200 text-xs space-y-1.5">
                <div class="flex items-center gap-1.5 font-bold text-amber-800 dark:text-amber-300 text-[11px]">
                    <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span>یادداشت ضروری دفتر برای راننده:</span>
                </div>
                @foreach($order->customer->driverVisibleComments as $driverComment)
                    <p class="text-[11px] leading-relaxed font-medium pr-5">{{ $driverComment->body }}</p>
                @endforeach
            </div>
        @endif

        {{-- بدنه کارت: جزئیات آدرس --}}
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
                    <span>فاقد آدرس ثبت‌شده (تماس الزامی است)</span>
                </div>
            @endif
        </div>

        {{-- نوار دکمه‌های اقدام لمسی --}}
        <div class="grid grid-cols-3 gap-2 pt-3 border-t border-slate-100 dark:border-slate-800">
            @if($isDistribution)
                <a href="{{ route('driver.orders.deliver', $order) }}" class="py-2.5 px-3 bg-sky-500 hover:bg-sky-600 active:scale-95 text-white font-extrabold text-xs rounded-2xl flex items-center justify-center gap-1.5 shadow-md shadow-sky-500/20 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span>تحویل و تسویه</span>
                </a>
            @else
                <a href="{{ route('driver.orders.edit', $order) }}" class="py-2.5 px-3 bg-emerald-500 hover:bg-emerald-600 active:scale-95 text-white font-extrabold text-xs rounded-2xl flex items-center justify-center gap-1.5 shadow-md shadow-emerald-500/20 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>کارشناسی</span>
                </a>
            @endif

            {{-- دکمه تماس با مشتری --}}
            <button wire:click="customerCall('{{ $order->customer?->phone }}')" type="button" class="py-2.5 px-3 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-800 dark:text-slate-200 font-extrabold text-xs rounded-2xl flex items-center justify-center gap-1.5 transition active:scale-95">
                <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                <span>تماس</span>
            </button>

            {{-- دکمه باز کردن مودال دیپ‌لینک مسیریاب‌ها --}}
            @if($order->address && $order->address->latitude)
                <button x-on:click="showNavModal = true" type="button" class="py-2.5 px-3 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-800 dark:text-slate-200 font-extrabold text-xs rounded-2xl flex items-center justify-center gap-1.5 transition active:scale-95">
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

    {{-- مودال دیپ‌لینک ناوبری با اپلیکیشن‌های گوشی (نشان، بلد، گوگل مپ) --}}
    @if($order->address && $order->address->latitude)
        @php
            $lat = $order->address->latitude;
            $lng = $order->address->longitude;
            $fullAddr = $order->address->getFullAddress();
        @endphp

        <div
            x-show="showNavModal"
            x-cloak
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 translate-y-full"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-full"
            class="fixed inset-0 z-50 flex items-end justify-center p-3 bg-black/60 backdrop-blur-sm"
        >
            <div x-on:click.outside="showNavModal = false" class="bg-white dark:bg-slate-900 rounded-3xl w-full max-w-sm p-5 space-y-4 shadow-2xl border border-slate-200 dark:border-slate-800">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2.5">
                    <div>
                        <h4 class="text-sm font-black text-slate-900 dark:text-white">انتخاب مسیریاب</h4>
                        <span class="text-[10px] text-slate-400">مقصد: {{ $order->customer?->name }}</span>
                    </div>
                    <button x-on:click="showNavModal = false" class="text-slate-400 hover:text-slate-600 text-lg">&times;</button>
                </div>

                <div class="space-y-2">
                    {{-- اپلیکیشن نشان --}}
                    <a
                        href="nshn:?lat={{ $lat }}&lng={{ $lng }}"
                        x-on:click="setTimeout(() => window.location.href = 'https://nshn.ir/?lat={{ $lat }}&lng={{ $lng }}', 800)"
                        class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800 hover:bg-amber-50 dark:hover:bg-amber-950/40 border border-slate-200/80 dark:border-slate-700 flex items-center justify-between font-bold text-xs transition active:scale-95"
                    >
                        <div class="flex items-center gap-2.5 text-slate-800 dark:text-slate-200">
                            <span class="w-8 h-8 rounded-xl bg-amber-500 text-white flex items-center justify-center font-black">N</span>
                            <span>اپلیکیشن نشان (Neshan)</span>
                        </div>
                        <span class="text-amber-600 dark:text-amber-400">&larr;</span>
                    </a>

                    {{-- اپلیکیشن بلد --}}
                    <a
                        href="balad://navigation?lat={{ $lat }}&long={{ $lng }}"
                        x-on:click="setTimeout(() => window.location.href = 'https://balad.ir/location?latitude={{ $lat }}&longitude={{ $lng }}', 800)"
                        class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 border border-slate-200/80 dark:border-slate-700 flex items-center justify-between font-bold text-xs transition active:scale-95"
                    >
                        <div class="flex items-center gap-2.5 text-slate-800 dark:text-slate-200">
                            <span class="w-8 h-8 rounded-xl bg-emerald-500 text-white flex items-center justify-center font-black">B</span>
                            <span>اپلیکیشن بلد (Balad)</span>
                        </div>
                        <span class="text-emerald-600 dark:text-emerald-400">&larr;</span>
                    </a>

                    {{-- گوگل مپ --}}
                    <a
                        href="https://www.google.com/maps/dir/?api=1&destination={{ $lat }},{{ $lng }}"
                        target="_blank"
                        class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800 hover:bg-sky-50 dark:hover:bg-sky-950/40 border border-slate-200/80 dark:border-slate-700 flex items-center justify-between font-bold text-xs transition active:scale-95"
                    >
                        <div class="flex items-center gap-2.5 text-slate-800 dark:text-slate-200">
                            <span class="w-8 h-8 rounded-xl bg-sky-500 text-white flex items-center justify-center font-black">G</span>
                            <span>گوگل مپ (Google Maps)</span>
                        </div>
                        <span class="text-sky-600 dark:text-sky-400">&larr;</span>
                    </a>

                    {{-- کپی نشانی کامل --}}
                    <button
                        type="button"
                        x-on:click="copyAddress('{{ addslashes($fullAddr) }}'); showNavModal = false;"
                        class="w-full p-3 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-bold text-xs flex items-center justify-center gap-2 hover:bg-slate-200 transition"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                        <span>کپی آدرس در حافظه</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
