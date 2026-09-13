<x-filament-panels::page>
    <div
        x-data="{
            audioCtx: null,
            initAudio() {
                if (!this.audioCtx) {
                    this.audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                }
            },
            playSuccess() {
                this.initAudio();
                const osc = this.audioCtx.createOscillator();
                const gain = this.audioCtx.createGain();
                osc.connect(gain);
                gain.connect(this.audioCtx.destination);
                osc.type = 'sine';
                osc.frequency.setValueAtTime(880, this.audioCtx.currentTime); // A5
                osc.frequency.exponentialRampToValueAtTime(1760, this.audioCtx.currentTime + 0.12);
                gain.gain.setValueAtTime(0.3, this.audioCtx.currentTime);
                gain.gain.linearRampToValueAtTime(0.01, this.audioCtx.currentTime + 0.15);
                osc.start();
                osc.stop(this.audioCtx.currentTime + 0.15);
            },
            playError() {
                this.initAudio();
                const osc = this.audioCtx.createOscillator();
                const gain = this.audioCtx.createGain();
                osc.connect(gain);
                gain.connect(this.audioCtx.destination);
                osc.type = 'sawtooth';
                osc.frequency.setValueAtTime(220, this.audioCtx.currentTime);
                osc.frequency.setValueAtTime(160, this.audioCtx.currentTime + 0.1);
                gain.gain.setValueAtTime(0.4, this.audioCtx.currentTime);
                gain.gain.linearRampToValueAtTime(0.01, this.audioCtx.currentTime + 0.28);
                osc.start();
                osc.stop(this.audioCtx.currentTime + 0.28);
            },
            playWarning() {
                this.initAudio();
                const osc = this.audioCtx.createOscillator();
                const gain = this.audioCtx.createGain();
                osc.connect(gain);
                gain.connect(this.audioCtx.destination);
                osc.type = 'triangle';
                osc.frequency.setValueAtTime(440, this.audioCtx.currentTime);
                osc.frequency.setValueAtTime(330, this.audioCtx.currentTime + 0.1);
                gain.gain.setValueAtTime(0.3, this.audioCtx.currentTime);
                gain.gain.linearRampToValueAtTime(0.01, this.audioCtx.currentTime + 0.2);
                osc.start();
                osc.stop(this.audioCtx.currentTime + 0.2);
            },
            keepFocus() {
                this.$nextTick(() => {
                    if (this.$refs.barcodeInput) {
                        this.$refs.barcodeInput.focus();
                    }
                });
            }
        }"
        x-init="keepFocus()"
        x-on:click="keepFocus()"
        x-on:play-success-sound.window="playSuccess(); keepFocus()"
        x-on:play-error-sound.window="playError(); keepFocus()"
        x-on:play-warning-sound.window="playWarning(); keepFocus()"
        class="space-y-6 select-none"
        dir="rtl"
    >
        {{-- ۱. نوار وضعیت راننده و کنترل درصد پیشرفت تخلیه وانت --}}
        <div class="p-6 bg-white dark:bg-gray-900 rounded-3xl border border-gray-200/80 dark:border-gray-800 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 rounded-2xl bg-amber-500 text-white flex items-center justify-center shadow-md shadow-amber-500/30">
                        <x-filament::icon icon="heroicon-o-truck" class="w-7 h-7" />
                    </div>
                    <div>
                        <span class="text-xs font-bold text-gray-400 block">انتخاب وانت تحویل‌دهنده بار</span>
                        <select
                            wire:model.live="selectedDriverId"
                            class="mt-1 bg-gray-50 dark:bg-gray-800 border-gray-200 dark:border-gray-700 rounded-xl text-sm font-bold text-gray-800 dark:text-gray-100 focus:ring-amber-500"
                        >
                            <option value="">-- همه وانت‌ها (شناسایی هوشمند با اسکن بارکد) --</option>
                            @foreach(\App\Models\Driver::where('status', 'active')->get() as $driver)
                                <option value="{{ $driver->id }}">{{ $driver->name }} ({{ $driver->car_tag ?: 'بدون پلاک' }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- وضعیت پیشرفت تخلیه وانت --}}
                @if($selectedDriverId)
                    <div class="flex items-center gap-4 bg-gray-50 dark:bg-gray-800/60 p-3 rounded-2xl border border-gray-200/60 dark:border-gray-700">
                        <div class="text-left">
                            <span class="text-xs font-bold text-gray-500 block">فرش‌های تخلیه‌شده:</span>
                            <span class="text-base font-black font-mono text-amber-600 dark:text-amber-400">
                                {{ $unloadedCarpetsCount }} از {{ $totalCarpetsInVan }} تخته
                            </span>
                        </div>
                        <div class="w-14 h-14 rounded-2xl bg-amber-500/10 text-amber-600 dark:text-amber-400 font-black font-mono flex items-center justify-center text-sm border border-amber-500/20">
                            {{ $progressPercentage }}%
                        </div>
                    </div>
                @endif
            </div>

            {{-- نوار پیشرفت افقی --}}
            @if($selectedDriverId && $totalCarpetsInVan > 0)
                <div class="w-full h-3 bg-gray-100 dark:bg-gray-800 rounded-full overflow-hidden">
                    <div
                        class="h-full bg-gradient-to-r from-amber-500 to-emerald-500 rounded-full transition-all duration-500"
                        style="width: {{ $progressPercentage }}%"
                    ></div>
                </div>
            @endif
        </div>

        {{-- ۲. باکس اصلی اسکنر تفنگی و دوربین انباردار (POS Style Terminal) --}}
        <div class="p-8 bg-gradient-to-br from-slate-900 to-slate-800 text-white rounded-3xl shadow-xl space-y-6 relative overflow-hidden">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="space-y-1">
                    <h3 class="text-lg font-black flex items-center gap-2">
                        <span class="w-3 h-3 rounded-full bg-emerald-400 animate-ping"></span>
                        <span>آماده اسکن بارکد لیبل فرش</span>
                    </h3>
                    <p class="text-xs text-slate-300">
                        بارکدخوان تفنگی را روی تگ منگنه‌شده پشت فرش بگیرید؛ سیستم خودکار ثبت خواهد کرد.
                    </p>
                </div>

                {{-- دکمه فعال‌سازی اسکنر با دوربین گوشی/تبلت --}}
                <div
                    x-data="{
                        scannerActive: false,
                        startScanner() {
                            this.scannerActive = true;
                            // بارگذاری داینامیک کتابخانه استاندارد بارکد
                            if (!window.Html5Qrcode) {
                                const script = document.createElement('script');
                                script.src = 'https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js';
                                script.onload = () => this.runCamera();
                                document.head.appendChild(script);
                            } else {
                                this.runCamera();
                            }
                        },
                        runCamera() {
                            const html5QrCode = new Html5Qrcode('camera-reader');
                            html5QrCode.start(
                                { facingMode: 'environment' },
                                { fps: 15, qrbox: 250 },
                                (decodedText) => {
                                    @this.set('barcodeInput', decodedText);
                                    @this.call('processBarcode');
                                    html5QrCode.stop().then(() => this.scannerActive = false);
                                },
                                (err) => {}
                            );
                        }
                    }"
                >
                    <button
                        x-on:click="startScanner()"
                        type="button"
                        class="px-4 py-2.5 bg-white/10 hover:bg-white/20 active:scale-95 text-white rounded-2xl text-xs font-bold border border-white/20 flex items-center gap-2 transition"
                    >
                        <x-filament::icon icon="heroicon-o-camera" class="w-4 h-4 text-amber-400" />
                        <span>اسکن با دوربین دستگاه</span>
                    </button>

                    {{-- مودال دوربین --}}
                    <div x-show="scannerActive" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-md">
                        <div class="bg-white dark:bg-gray-900 rounded-3xl p-5 max-w-sm w-full space-y-4">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-gray-800 dark:text-gray-100">دوربین را روی بارکد بگیرید:</span>
                                <button x-on:click="scannerActive = false" class="text-gray-400 text-lg">&times;</button>
                            </div>
                            <div id="camera-reader" class="rounded-2xl overflow-hidden border"></div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- اینپوت بارکد با فوکوس خودکار بدون نیاز به لمس ماوس --}}
            <div class="relative">
                <input
                    x-ref="barcodeInput"
                    wire:model="barcodeInput"
                    wire:keydown.enter="processBarcode"
                    type="text"
                    autofocus
                    placeholder="بارکد را اسکن کنید یا کد تگ را تایپ نمایید (مثال: 10045-1)..."
                    class="w-full py-4 px-5 bg-white/10 dark:bg-black/30 text-white placeholder-slate-400 border-2 border-amber-400/80 rounded-2xl text-base font-mono font-bold tracking-wider text-center focus:ring-4 focus:ring-amber-400/30 focus:outline-none"
                    dir="ltr"
                />
            </div>

            {{-- نمایش بازخورد درشت آخرین اسکن روی مانیتور --}}
            @if($lastScannedItem)
                <div class="p-5 bg-white/10 backdrop-blur-md rounded-2xl border border-white/20 grid grid-cols-2 md:grid-cols-4 gap-4 items-center">
                    <div>
                        <span class="text-[10px] text-slate-300 block">تگ اسکن‌شده:</span>
                        <strong class="text-sm font-mono text-amber-400">{{ $lastScannedItem['tag_code'] }}</strong>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-300 block">نام مشتری / سفارش:</span>
                        <strong class="text-sm text-white">{{ $lastScannedItem['customer_name'] }} (#{{ $lastScannedItem['order_id'] }})</strong>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-300 block">مشخصات فرش:</span>
                        <span class="text-xs text-slate-200">{{ $lastScannedItem['property_name'] }} ({{ $lastScannedItem['dimensions'] }} متری)</span>
                    </div>
                    <div>
                        <span class="text-[10px] text-slate-300 block">وضعیت سفارش:</span>
                        @if($lastScannedItem['is_completed'])
                            <span class="inline-flex px-2.5 py-1 rounded-lg text-xs font-black bg-emerald-500 text-white">
                                ✓ انتقال کامل به سالن
                            </span>
                        @else
                            <span class="inline-flex px-2.5 py-1 rounded-lg text-xs font-black bg-amber-500 text-white">
                                در حال تخلیه اقلام...
                            </span>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        {{-- ۳. جدول زنده آخرین اقلام تخلیه‌شده در بارانداز --}}
        <div class="p-6 bg-white dark:bg-gray-900 rounded-3xl border border-gray-200/80 dark:border-gray-800 shadow-sm space-y-4">
            <h4 class="text-sm font-black text-gray-800 dark:text-gray-100 flex items-center gap-2">
                <x-filament::icon icon="heroicon-o-queue-list" class="w-5 h-5 text-amber-500" />
                <span>گزارش زنده اقلام تخلیه‌شده اخیر در کارخانه</span>
            </h4>

            <div class="overflow-x-auto">
                <table class="w-full text-xs text-right">
                    <thead class="bg-gray-50 dark:bg-gray-800 text-gray-400">
                    <tr>
                        <th class="p-3 rounded-r-xl">تگ الصاقی</th>
                        <th class="p-3">شماره سفارش</th>
                        <th class="p-3">مشتری</th>
                        <th class="p-3">نوع فرش</th>
                        <th class="p-3">رنگ</th>
                        <th class="p-3">راننده تحویل‌دهنده</th>
                        <th class="p-3 rounded-l-xl text-left">زمان اسکن</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse($recentScans as $scan)
                        <tr>
                            <td class="p-3 font-mono font-bold text-amber-600 dark:text-amber-400">{{ $scan['tag_code'] }}</td>
                            <td class="p-3 font-mono">#{{ $scan['order_id'] }}</td>
                            <td class="p-3 font-bold text-gray-900 dark:text-white">{{ $scan['customer_name'] }}</td>
                            <td class="p-3">{{ $scan['property_name'] }} ({{ $scan['dimensions'] }} متری)</td>
                            <td class="p-3">{{ $scan['color_name'] }}</td>
                            <td class="p-3 text-gray-500">{{ $scan['driver_name'] }}</td>
                            <td class="p-3 font-mono text-left text-gray-400">{{ $scan['scanned_time'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-6 text-center text-gray-400">
                                هنوز فرشی در این سشن اسکن نشده است.
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
