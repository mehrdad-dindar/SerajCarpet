<div
    x-data="{
        startX: 0,
        currentX: 0,
        distance: 0,
        swiping: false,
        threshold: 85,
        isRemoving: false,
        showNavModal: false,
        showStatusModal: false,
        showAllCommentsModal: false,

        onTouchStart(e) {
            // جلوگیری از فعال شدن سوایپ هنگام لمس روی دکمه‌ها، لینک‌ها یا فیلدها
            if (e.target.closest('button, a, input, select, textarea')) {
                return;
            }

            this.startX = e.touches[0].clientX;
            this.swiping = true;
        },
        onTouchMove(e) {
            if (!this.swiping) return;
            this.currentX = e.touches[0].clientX;
            let diff = this.currentX - this.startX;
            this.distance = Math.max(-200, Math.min(200, diff));
        },
        onTouchEnd() {
            if (!this.swiping) return;
            // در چیدمان راست‌به‌چپ: کشیدن به راست = تماس با مشتری
            if (this.distance > this.threshold) {
                if (navigator.vibrate) navigator.vibrate(50);
                window.location.href = 'tel:+98' + parseInt('{{ $order->customer?->phone }}');
            } else if (this.distance < -this.threshold) {
                // کشیدن به چپ = باز کردن مودال مسیریاب‌ها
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
    x-show="!isRemoving"
    x-transition:leave="transition ease-in duration-300"
    x-transition:leave-start="opacity-100 scale-100 max-h-[1000px]"
    x-transition:leave-end="opacity-0 scale-95 max-h-0 -translate-x-full overflow-hidden"
    class="relative overflow-hidden rounded-3xl mb-4 select-none shadow-sm transition-all duration-300"
>
    {{-- لایه زیرین اکشن‌های سوایپ --}}
    <div class="absolute inset-0 flex justify-between items-center px-6 font-bold text-white text-xs">
        {{-- سوایپ به راست: تماس --}}
        <div class="flex items-center gap-2 bg-emerald-500 absolute inset-y-0 right-0 w-1/2 px-6 justify-start">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
            <span>تماس با مشتری</span>
        </div>

        {{-- سوایپ به چپ: مسیریابی --}}
        <div class="flex items-center gap-2 bg-sky-500 absolute inset-y-0 left-0 w-1/2 px-6 justify-end">
            <span>انتخاب مسیریاب</span>
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
        </div>
    </div>

    {{-- کارت رویی با واکنش‌پذیری به لمس و کشیدن --}}
    <div
        x-on:touchstart="onTouchStart($event)"
        x-on:touchmove="onTouchMove($event)"
        x-on:touchend="onTouchEnd()"
        x-bind:style="'transform: translateX(' + distance + 'px); transition: ' + (swiping ? 'none' : 'transform 0.25s ease-out')"
        class="relative bg-white dark:bg-slate-900 p-5 rounded-3xl border border-slate-200/80 dark:border-slate-800 z-10 space-y-3.5 transition-shadow"
    >
        {{-- هدر کارت: نام، تگ ایستگاه و نشان‌ها --}}
        <div class="flex items-start justify-between gap-3 pb-3 border-b border-slate-100 dark:border-slate-800">
            <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-2xl flex flex-col items-center justify-center font-mono font-black text-xs shadow-sm bg-amber-50 text-amber-600 dark:bg-amber-950/60 dark:text-amber-400">
                    @if(isset($stopNumber) && $stopNumber)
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

                    {{-- نمایش دقیق نشان‌ها همراه با آیکون و رنگ‌های هماهنگ --}}
                    @if($order->customer && $order->customer->driverVisibleBadges->isNotEmpty())
                        <div class="flex items-center gap-1.5 flex-wrap my-1.5">
                            @foreach($order->customer->driverVisibleBadges as $badge)
                                @php
                                    $badgeClasses = match (strtolower((string) $badge->color)) {
                                        'danger', 'red', 'rose'       => 'bg-rose-100 text-rose-800 border-rose-300 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-800',
                                        'warning', 'amber', 'orange'  => 'bg-amber-100 text-amber-800 border-amber-300 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800',
                                        'success', 'emerald', 'green' => 'bg-emerald-100 text-emerald-800 border-emerald-300 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800',
                                        'info', 'sky', 'cyan'         => 'bg-sky-100 text-sky-800 border-sky-300 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800',
                                        'primary', 'purple', 'violet' => 'bg-purple-100 text-purple-800 border-purple-300 dark:bg-purple-950/60 dark:text-purple-300 dark:border-purple-800',
                                        default                       => 'bg-slate-100 text-slate-800 border-slate-300 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
                                    };
                                @endphp
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black border flex items-center gap-1 {{ $badgeClasses }}">
                                    @if($badge->icon)
                                        <x-filament::icon :icon="$badge->icon" class="w-3.5 h-3.5 shrink-0" />
                                    @endif
                                    <span>{{ $badge->name }}</span>
                                </span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <span class="px-2.5 py-1 rounded-full text-[10px] font-black border bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700">
                {{ $order->getStatusLabel() }}
            </span>
        </div>

        {{-- نمایش شماره‌های تماس مشتری با دسترسی درشت و ارگونومیک برای راننده --}}
        <div class="p-3 bg-slate-50 dark:bg-slate-800/70 rounded-2xl border border-slate-100 dark:border-slate-700/60 flex items-center justify-between flex-wrap gap-2">
            <span class="text-xs font-bold text-slate-500">تماس با مشتری:</span>
            <div class="flex items-center gap-2 flex-1 justify-end">
                @if($order->customer?->phone)
                    <a href="tel:+98{{ (int) $order->customer->phone }}"
                       class="py-2.5 px-4 rounded-2xl bg-emerald-500 hover:bg-emerald-600 text-white font-mono font-black text-base md:text-lg flex items-center gap-2 shadow-md shadow-emerald-500/20 active:scale-95 transition min-h-[48px]"
                       dir="ltr">
                        <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                        </svg>
                        <span>{{ $order->customer->phone }}</span>
                    </a>
                @endif

                @if($order->customer?->phone2)
                    <a href="tel:+98{{ (int) $order->customer->phone2 }}"
                       class="py-2.5 px-3.5 rounded-2xl bg-slate-200 dark:bg-slate-700 text-slate-900 dark:text-slate-100 font-mono font-black text-sm md:text-base flex items-center gap-1.5 shadow-sm active:scale-95 transition min-h-[48px]"
                       dir="ltr" title="شماره دوم مشتری">
                        <svg class="w-4 h-4 shrink-0 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                        </svg>
                        <span>{{ $order->customer->phone2 }}</span>
                    </a>
                @endif
            </div>
        </div>

        {{-- فیلد آدرس با فونت درشت و خوانا --}}
        <div class="py-1">
            @if($order->address)
                <div class="flex items-start gap-2.5 leading-relaxed">
                    <svg class="w-5 h-5 text-amber-500 mt-1 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <div>
                        <span class="text-xs font-black text-amber-600 dark:text-amber-400 block mb-0.5">
                            منطقه {{ $order->address->municipality_zone ?? '-' }} ({{ $order->address->neighbourhood ?? 'تهران' }})
                        </span>
                        <p class="text-sm font-extrabold text-slate-900 dark:text-white leading-normal">
                            {{ $order->address->getFullAddress() }}
                        </p>
                    </div>
                </div>

                @if($order->address->description)
                    <div class="mt-2 text-xs bg-slate-50 dark:bg-slate-800 p-2.5 rounded-xl text-slate-700 dark:text-slate-300 border border-slate-100 dark:border-slate-700">
                        <strong>نکته آدرس:</strong> {{ $order->address->description }}
                    </div>
                @endif
            @else
                <div class="text-xs text-rose-500 font-bold p-2 bg-rose-50 dark:bg-rose-950/40 rounded-xl">
                    ⚠️ فاقد آدرس ثبت‌شده (تماس تلفنی الزامی است)
                </div>
            @endif
        </div>

        {{-- ۳. بخش نظرات: نمایش پیام مشتری و یادداشت سفارش --}}
        <div class="space-y-2 pt-1">
            {{-- پیام/توضیح ثبت‌شده توسط خود مشتری --}}
            @if($this->latestCustomerComment && filled($this->latestCustomerComment->body))
                <div class="p-3 bg-sky-50 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-900 rounded-2xl text-xs text-sky-950 dark:text-sky-200 leading-relaxed">
                    <div class="font-bold flex items-center gap-1.5 text-sky-700 dark:text-sky-300 mb-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                        <span>پیام و خواسته مشتری:</span>
                    </div>
                    <p class="font-medium pr-5">{{ $this->latestCustomerComment->body }}</p>
                </div>
            @endif

            {{-- یادداشت ثبت‌شده روی سفارش (توسط دفتر یا راننده قبلی) --}}
            @if($this->latestOrderComment && filled($this->latestOrderComment->body))
                <div class="p-3 bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-900 rounded-2xl text-xs text-amber-950 dark:text-amber-200 leading-relaxed">
                    <div class="font-bold flex items-center gap-1.5 text-amber-800 dark:text-amber-300 mb-0.5">
                        <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 8h10M7 12h4m1 8l-4-4H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-3l-4 4z"/></svg>
                        <span>یادداشت سفارش ({{ $this->latestOrderComment->commenter?->name ?? 'دفتر' }}):</span>
                    </div>
                    <p class="font-medium pr-5">{{ $this->latestOrderComment->body }}</p>
                </div>
            @endif

            {{-- نوار ابزار نظرات: دکمه دیدن همه نظرات و ثبت نظر جدید توسط راننده --}}
            <div class="flex items-center justify-between pt-1 text-xs">
                @if($this->allComments->count() > 1)
                    <button
                        type="button"
                        x-on:click="showAllCommentsModal = true"
                        class="text-amber-600 dark:text-amber-400 font-bold hover:underline flex items-center gap-1"
                    >
                        <span>مشاهده همه نظرات ({{ $this->allComments->count() }})</span>
                        <span>&larr;</span>
                    </button>
                @else
                    <div></div>
                @endif

                <button
                    type="button"
                    x-on:click="showAllCommentsModal = true"
                    class="py-1.5 px-3 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 font-bold text-[11px] hover:bg-slate-200 transition flex items-center gap-1"
                >
                    <svg class="w-3.5 h-3.5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    <span>+ ثبت یادداشت راننده</span>
                </button>
            </div>
        </div>

        {{-- نوار دکمه‌های عملیاتی پایین کارت --}}
        <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
            <button
                type="button"
                x-on:click="showStatusModal = true"
                class="py-3 px-4 bg-amber-500 hover:bg-amber-600 active:scale-95 text-white font-black text-xs rounded-2xl flex items-center justify-center gap-1.5 shadow-md shadow-amber-500/20 transition"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                <span>تغییر وضعیت سفارش</span>
            </button>

            @if($order->address && $order->address->latitude)
                <button
                    type="button"
                    x-on:click="showNavModal = true"
                    class="py-3 px-4 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-800 dark:text-slate-200 font-extrabold text-xs rounded-2xl flex items-center justify-center gap-1.5 transition active:scale-95"
                >
                    <svg class="w-4 h-4 text-sky-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span>مسیریابی</span>
                </button>
            @else
                <button disabled class="py-3 px-4 bg-slate-50 dark:bg-slate-800/40 text-slate-400 font-bold text-xs rounded-2xl cursor-not-allowed text-center">
                    فاقد لوکیشن
                </button>
            @endif
        </div>
    </div>

    {{-- مودال مشاهده کل نظرات و ثبت نظر جدید توسط راننده --}}
    <div
        x-show="showAllCommentsModal"
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-full"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-full"
        class="fixed inset-0 z-50 flex items-end justify-center p-3 bg-black/60 backdrop-blur-sm"
    >
        <div x-on:click.outside="showAllCommentsModal = false" class="bg-white dark:bg-slate-900 rounded-3xl w-full max-w-md p-5 space-y-4 shadow-2xl border border-slate-200 dark:border-slate-800 max-h-[85vh] flex flex-col">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3 shrink-0">
                <div>
                    <h4 class="text-sm font-black text-slate-900 dark:text-white">نظرات و پیام‌های سفارش #{{ $order->id }}</h4>
                    <span class="text-[10px] text-slate-400">مشتری: {{ $order->customer?->name }}</span>
                </div>
                <button x-on:click="showAllCommentsModal = false" class="text-slate-400 hover:text-slate-600 text-xl font-bold">&times;</button>
            </div>

            {{-- تاریخچه اسکرول‌خور نظرات --}}
            <div class="space-y-3 overflow-y-auto flex-1 pr-1">
                @forelse($this->allComments as $c)
                    @php
                        $isCustomer = $c->commenter_type === Customer::class;
                    @endphp
                    <div class="p-3 rounded-2xl border text-xs leading-relaxed space-y-1 {{ $isCustomer ? 'bg-sky-50 dark:bg-sky-950/40 border-sky-200 dark:border-sky-900' : 'bg-slate-50 dark:bg-slate-800/70 border-slate-200 dark:border-slate-700' }}">
                        <div class="flex items-center justify-between text-[11px]">
                            <span class="font-black {{ $isCustomer ? 'text-sky-700 dark:text-sky-300' : 'text-amber-700 dark:text-amber-300' }}">
                                {{ $c->commenter?->name ?? ($isCustomer ? 'مشتری' : 'سیستم') }}
                            </span>
                            <span class="text-slate-400 font-mono text-[10px]">
                                {{ verta($c->created_at)->format('Y/m/d - H:i') }}
                            </span>
                        </div>
                        <p class="text-slate-800 dark:text-slate-200 font-medium">{{ $c->body }}</p>
                    </div>
                @empty
                    <p class="text-center text-xs text-slate-400 py-4">هنوز هیچ نظری برای این سفارش ثبت نشده است.</p>
                @endforelse
            </div>

            {{-- فرم ثبت نظر جدید توسط راننده --}}
            <div class="pt-3 border-t border-slate-100 dark:border-slate-800 shrink-0 space-y-2">
                <textarea
                    wire:model="newCommentText"
                    rows="2"
                    placeholder="نوشتن نظر یا گزارش راننده..."
                    class="w-full bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 rounded-2xl text-xs focus:ring-amber-500"
                ></textarea>
                @error('newCommentText') <span class="text-[10px] text-rose-500 block">{{ $message }}</span> @enderror

                <div class="flex justify-end gap-2">
                    <button
                        type="button"
                        x-on:click="showAllCommentsModal = false"
                        class="py-2 px-4 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100"
                    >
                        بستن
                    </button>
                    <button
                        wire:click="addDriverComment"
                        type="button"
                        class="py-2 px-5 bg-amber-500 hover:bg-amber-600 text-white font-black text-xs rounded-xl shadow-md shadow-amber-500/20 active:scale-95 transition"
                    >
                        ثبت یادداشت
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- مودال تغییر وضعیت سریع --}}
    <div
        x-show="showStatusModal"
        x-cloak
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-full"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 translate-y-full"
        class="fixed inset-0 z-50 flex items-end justify-center p-3 bg-black/60 backdrop-blur-sm"
    >
        <div x-on:click.outside="showStatusModal = false" class="bg-white dark:bg-slate-900 rounded-3xl w-full max-w-sm p-5 space-y-3 shadow-2xl border border-slate-200 dark:border-slate-800">
            <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2.5">
                <h4 class="text-sm font-black text-slate-900 dark:text-white">تغییر وضعیت سفارش #{{ $order->id }}</h4>
                <button x-on:click="showStatusModal = false" class="text-slate-400 hover:text-slate-600 text-lg">&times;</button>
            </div>

            <div class="space-y-2">
                <button
                    wire:click="carpetsReceived()"
                    x-on:click="showStatusModal = false; isRemoving = true"
                    type="button"
                    class="w-full py-3 px-4 rounded-2xl bg-emerald-500 hover:bg-emerald-600 text-white font-extrabold text-xs flex items-center justify-between shadow-sm active:scale-95 transition"
                >
                    <span>✓ تحویل گرفته شد (ورود به کارخانه)</span>
                    <span>&larr;</span>
                </button>

                <button
                    wire:click="deliveredAndPaid()"
                    x-on:click="showStatusModal = false; isRemoving = true"
                    type="button"
                    class="w-full py-3 px-4 rounded-2xl bg-sky-500 hover:bg-sky-600 text-white font-extrabold text-xs flex items-center justify-between shadow-sm active:scale-95 transition"
                >
                    <span>✓ تحویل مشتری و تسویه شد</span>
                    <span>&larr;</span>
                </button>

                <button
                    x-on:click="showStatusModal = false; $openModal('cancel-{{ $order->id }}')"
                    type="button"
                    class="w-full py-3 px-4 rounded-2xl bg-rose-50 text-rose-600 hover:bg-rose-100 font-extrabold text-xs flex items-center justify-between active:scale-95 transition border border-rose-200"
                >
                    <span>⚠️ مراجعه مجدد راننده / کنسل</span>
                    <span>&larr;</span>
                </button>
            </div>
        </div>
    </div>

    {{-- مودال دیپ‌لینک پایدار مسیریابی --}}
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
            <div x-on:click.outside="showNavModal = false" class="bg-white dark:bg-slate-900 rounded-3xl w-full max-w-sm p-5 space-y-3.5 shadow-2xl border border-slate-200 dark:border-slate-800">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2.5">
                    <div>
                        <h4 class="text-sm font-black text-slate-900 dark:text-white">انتخاب مسیریاب</h4>
                        <span class="text-[10px] text-slate-400">مقصد: {{ $order->customer?->name }}</span>
                    </div>
                    <button x-on:click="showNavModal = false" class="text-slate-400 hover:text-slate-600 text-lg">&times;</button>
                </div>

                <div class="space-y-2">
                    <a
                        href="https://nshn.ir/?lat={{ $lat }}&lng={{ $lng }}"
                        target="_blank"
                        x-on:click="showNavModal = false"
                        class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800 hover:bg-amber-50 dark:hover:bg-amber-950/40 border border-slate-200/80 dark:border-slate-700 flex items-center justify-between font-bold text-xs transition active:scale-95"
                    >
                        <div class="flex items-center gap-2.5 text-slate-800 dark:text-slate-200">
                            <span class="w-8 h-8 rounded-xl bg-amber-500 text-white flex items-center justify-center font-black">N</span>
                            <span>مسیریاب نشان (اپلیکیشن / وب)</span>
                        </div>
                        <span class="text-amber-600 dark:text-amber-400">&larr;</span>
                    </a>

                    <a
                        href="https://balad.ir/location?latitude={{ $lat }}&longitude={{ $lng }}"
                        target="_blank"
                        x-on:click="showNavModal = false"
                        class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 border border-slate-200/80 dark:border-slate-700 flex items-center justify-between font-bold text-xs transition active:scale-95"
                    >
                        <div class="flex items-center gap-2.5 text-slate-800 dark:text-slate-200">
                            <span class="w-8 h-8 rounded-xl bg-emerald-500 text-white flex items-center justify-center font-black">B</span>
                            <span>مسیریاب بلد (اپلیکیشن / وب)</span>
                        </div>
                        <span class="text-emerald-600 dark:text-emerald-400">&larr;</span>
                    </a>

                    <a
                        href="https://www.google.com/maps/dir/?api=1&destination={{ $lat }},{{ $lng }}"
                        target="_blank"
                        x-on:click="showNavModal = false"
                        class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800 hover:bg-sky-50 dark:hover:bg-sky-950/40 border border-slate-200/80 dark:border-slate-700 flex items-center justify-between font-bold text-xs transition active:scale-95"
                    >
                        <div class="flex items-center gap-2.5 text-slate-800 dark:text-slate-200">
                            <span class="w-8 h-8 rounded-xl bg-sky-500 text-white flex items-center justify-center font-black">G</span>
                            <span>گوگل مپ (Google Maps)</span>
                        </div>
                        <span class="text-sky-600 dark:text-sky-400">&larr;</span>
                    </a>

                    <button
                        type="button"
                        x-on:click="copyAddress('{{ addslashes($fullAddr) }}'); showNavModal = false;"
                        class="w-full p-3 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 font-bold text-xs flex items-center justify-center gap-2 hover:bg-slate-200 transition"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                        <span>کپی آدرس در حافظه</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- مودال ثبت کنسلی / مراجعه مجدد --}}
    <x-srj-modal-card title="کنسل کردن / مراجعه مجدد" name="cancel-{{ $order->id }}" z-index="z-50" align="items-center">
        <div class="grid grid-cols-1 gap-3">
            <x-srj-alert title="توجه!" warning padding="medium">
                <x-slot name="slot">
                    علت عدم انجام سفارش مشتری <strong>{{ $order->customer?->name }}</strong> را ذکر فرمایید:
                </x-slot>
            </x-srj-alert>
            <x-srj-textarea wire:model.defer="reason" required label="توضیحات و علت مراجعه مجدد" placeholder="مثلاً: مشتری پاسخگو نبود، در منزل حضور نداشتند..." />
        </div>
        <x-slot name="footer" class="flex justify-between gap-x-4">
            <x-srj-button negative label="ثبت مراجعه مجدد" wire:click="cancel" />
            <x-srj-button outline primary label="انصراف" x-on:click="close" />
        </x-slot>
    </x-srj-modal-card>
</div>
