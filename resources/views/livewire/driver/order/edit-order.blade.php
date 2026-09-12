<div class="space-y-6 pb-12" dir="rtl">

    {{-- هدر مشخصات مشتری و فاکتور --}}
    <div class="bg-white dark:bg-slate-900 p-5 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-3">
        <div class="flex items-center justify-between">
            <div>
                <span class="text-[10px] font-bold text-amber-600 dark:text-amber-400 block">کارشناسی و تحویل سفارش</span>
                <h2 class="text-base font-black text-slate-900 dark:text-white mt-0.5">
                    {{ $order->customer?->name ?? 'مشتری ناشناس' }} (#{{ $order->id }})
                </h2>
                <span class="text-xs font-mono text-slate-500" dir="ltr">{{ $order->customer?->phone }}</span>
            </div>

            <a href="tel:+98{{ (int) $order->customer?->phone }}" class="p-3 bg-emerald-50 text-emerald-600 dark:bg-emerald-950/60 dark:text-emerald-400 rounded-2xl">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
            </a>
        </div>

        {{-- نشان‌های مشتری مجاز برای راننده --}}
        @if($order->customer && $order->customer->driverVisibleBadges->isNotEmpty())
            <div class="flex items-center gap-1.5 flex-wrap pt-2 border-t border-slate-100 dark:border-slate-800">
                @foreach($order->customer->driverVisibleBadges as $badge)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black border bg-amber-50 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300 border-amber-200 dark:border-amber-800">
                        {{ $badge->name }}
                    </span>
                @endforeach
            </div>
        @endif

        {{-- یادداشت هشدار راننده --}}
        @if($order->customer && $order->customer->driverVisibleComments->isNotEmpty())
            <div class="p-3 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-900 dark:text-amber-200 text-xs space-y-1">
                <span class="font-bold block text-[11px]">⚠️ تذکر دفتر:</span>
                @foreach($order->customer->driverVisibleComments as $c)
                    <p class="text-[11px] leading-relaxed">{{ $c->body }}</p>
                @endforeach
            </div>
        @endif
    </div>

    {{-- لیست اقلام کارشناسی --}}
    <div class="space-y-5">
        @foreach($inspectionItems as $index => $item)
            @php
                // استخراج عکس پس‌زمینه پیش‌فرض (عکس موقت جدید یا اولین عکس ذخیره شده قبلی)
                $initialBg = ! empty($item['temp_photos'])
                    ? $item['temp_photos'][0]->temporaryUrl()
                    : (! empty($item['existing_photos']) ? $item['existing_photos'][0] : null);
            @endphp

            <div
                x-data="{
                    activeDefectLabel: 'پارگی یا سوراخ',
                    canvasBackground: '{{ $initialBg }}',
                    isCompressing: false,

                    onCanvasClick(e) {
                        const rect = e.currentTarget.getBoundingClientRect();
                        const x = ((e.clientX - rect.left) / rect.width) * 100;
                        const y = ((e.clientY - rect.top) / rect.height) * 100;
                        @this.call('addDefectPin', {{ $index }}, x, y, this.activeDefectLabel);
                    },

                    async handlePhotoCapture(event) {
                        const files = event.target.files;
                        if (!files || files.length === 0) return;

                        this.isCompressing = true;
                        const compressedFiles = [];

                        for (let i = 0; i < files.length; i++) {
                            try {
                                const compressed = await window.compressImage(files[i], 1280, 1280, 0.72);
                                compressedFiles.push(compressed);
                            } catch (e) {
                                compressedFiles.push(files[i]);
                            }
                        }

                        // تنظیم بلادرنگ اولین تصویر به عنوان پس‌زمینه بوم قبل از اتمام آپلود شبکه
                        if (compressedFiles.length > 0) {
                            this.canvasBackground = URL.createObjectURL(compressedFiles[0]);
                        }

                        // آپلود فایل‌های بهینه‌شده به Livewire
                        @this.uploadMultiple('inspectionItems.{{ $index }}.temp_photos', compressedFiles, () => {
                            this.isCompressing = false;
                        }, () => {
                            this.isCompressing = false;
                            alert('خطا در بارگذاری تصویر');
                        });
                    }
                }"
                class="bg-white dark:bg-slate-900 p-5 rounded-3xl border-2 border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4 relative"
            >
                {{-- نوار بالای هر قلم: شناسه تگ و دکمه حذف --}}
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div class="flex items-center gap-2">
                        <span class="w-7 h-7 rounded-xl bg-amber-500 text-white font-mono font-black text-xs flex items-center justify-center">
                            {{ $index + 1 }}
                        </span>
                        <div class="flex items-center gap-1.5">
                            <span class="text-xs font-bold text-slate-500">کد الصاقی تگ:</span>
                            <input
                                type="text"
                                wire:model="inspectionItems.{{ $index }}.tag_code"
                                class="bg-slate-100 dark:bg-slate-800 font-mono font-black text-xs text-amber-600 dark:text-amber-400 px-2.5 py-1 rounded-xl border-none w-28 focus:ring-amber-500"
                            />
                        </div>
                    </div>

                    @if(count($inspectionItems) > 1)
                        <button wire:click="removeItem({{ $index }})" type="button" class="p-1.5 text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/40 rounded-xl transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    @endif
                </div>

                {{-- ۱. نوع خدمت و رنگ فرش --}}
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 block mb-1">نوع شستشو / خدمت</label>
                        <select wire:model.live="inspectionItems.{{ $index }}.property_id" class="w-full bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 rounded-2xl text-xs font-bold focus:ring-amber-500">
                            @foreach($availableProperties as $prop)
                                <option value="{{ $prop->id }}">{{ $prop->fullTitle }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="text-[11px] font-bold text-slate-500 block mb-1">رنگ زمینه فرش</label>
                        <select wire:model="inspectionItems.{{ $index }}.carpet_color_id" class="w-full bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 rounded-2xl text-xs font-bold focus:ring-amber-500">
                            @foreach($availableColors as $color)
                                <option value="{{ $color->id }}">{{ $color->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- ۲. دکمه‌های متراژ سریع --}}
                <div>
                    <div class="flex items-center justify-between mb-2">
                        <label class="text-[11px] font-bold text-slate-500">اندازه / متراژ تخته فرش:</label>
                        <span class="text-xs font-black font-mono text-amber-600 dark:text-amber-400">
                            {{ $item['dimensions'] }} مترمربع
                        </span>
                    </div>

                    {{-- دکمه‌های متراژهای متداول استاندارد --}}
                    <div class="grid grid-cols-4 gap-2 mb-2.5">
                        <button type="button" wire:click="applyPresetDimension({{ $index }}, 12)" class="py-2.5 rounded-2xl text-xs font-black border transition active:scale-95 {{ $item['dimensions'] == 12 && ! $item['is_custom_dimension'] ? 'bg-amber-500 text-white border-amber-500 shadow-sm' : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700' }}">
                            ۱۲ متری
                        </button>
                        <button type="button" wire:click="applyPresetDimension({{ $index }}, 9)" class="py-2.5 rounded-2xl text-xs font-black border transition active:scale-95 {{ $item['dimensions'] == 9 && ! $item['is_custom_dimension'] ? 'bg-amber-500 text-white border-amber-500 shadow-sm' : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700' }}">
                            ۹ متری
                        </button>
                        <button type="button" wire:click="applyPresetDimension({{ $index }}, 6)" class="py-2.5 rounded-2xl text-xs font-black border transition active:scale-95 {{ $item['dimensions'] == 6 && ! $item['is_custom_dimension'] ? 'bg-amber-500 text-white border-amber-500 shadow-sm' : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700' }}">
                            ۶ متری
                        </button>
                        <button type="button" wire:click="applyPresetDimension({{ $index }}, 4)" class="py-2.5 rounded-2xl text-xs font-black border transition active:scale-95 {{ $item['dimensions'] == 4 && ! $item['is_custom_dimension'] ? 'bg-amber-500 text-white border-amber-500 shadow-sm' : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700' }}">
                            ۴ متری
                        </button>
                    </div>

                    {{-- فرم محاسبه ابعاد نامتعارف طول در عرض --}}
                    <div class="p-3 bg-slate-50 dark:bg-slate-800/60 rounded-2xl border border-slate-200/60 dark:border-slate-700">
                        <span class="text-[10px] font-bold text-slate-400 block mb-2">فرش غیر استاندارد، کناره یا ابعاد دلخواه:</span>
                        <div class="grid grid-cols-5 gap-2 items-center">
                            <div class="col-span-2">
                                <input type="number" step="0.05" wire:model.live.debounce.400ms="inspectionItems.{{ $index }}.length" wire:change="calculateCustomDimension({{ $index }})" placeholder="طول (متر)" class="w-full bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono text-center" />
                            </div>
                            <span class="text-center font-bold text-slate-400">&times;</span>
                            <div class="col-span-2">
                                <input type="number" step="0.05" wire:model.live.debounce.400ms="inspectionItems.{{ $index }}.width" wire:change="calculateCustomDimension({{ $index }})" placeholder="عرض (متر)" class="w-full bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono text-center" />
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ۳. چک‌لیست عیوب اولیه ظاهری --}}
                <div>
                    <label class="text-[11px] font-bold text-slate-500 block mb-1.5">عیوب اولیه مشاهده‌شده توسط کارشناس:</label>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach($defectDefinitions as $defectKey => $defectLabel)
                            @php $hasDefect = in_array($defectKey, $item['defects'], true); @endphp
                            <button
                                type="button"
                                wire:click="toggleDefect({{ $index }}, '{{ $defectKey }}')"
                                class="py-2 px-3 rounded-2xl text-[11px] font-bold border text-right transition flex items-center justify-between {{ $hasDefect ? 'bg-rose-500 text-white border-rose-500 shadow-sm' : 'bg-slate-50 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700' }}"
                            >
                                <span>{{ $defectLabel }}</span>
                                <span>{{ $hasDefect ? '✓' : '+' }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- ۴. بوم علامت‌گذاری با اتصال به عکس واقعی فرش --}}
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="text-[11px] font-bold text-slate-500">علامت‌گذاری محل دقیق عیب روی فرش:</label>
                        @if(! empty($item['defect_pins']))
                            <button type="button" wire:click="clearDefectPins({{ $index }})" class="text-[10px] text-rose-500 font-bold hover:underline">
                                پاک کردن نشانه‌ها
                            </button>
                        @endif
                    </div>

                    {{-- انتخاب نوع عیب برای پین بعدی --}}
                    <div class="flex items-center gap-1.5 mb-2 overflow-x-auto pb-1 text-[10px]">
                        @foreach($defectDefinitions as $dKey => $dTitle)
                            <button
                                type="button"
                                x-on:click="activeDefectLabel = '{{ $dTitle }}'"
                                x-bind:class="activeDefectLabel === '{{ $dTitle }}' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'"
                                class="px-2.5 py-1 rounded-xl whitespace-nowrap font-bold"
                            >
                                {{ $dTitle }}
                            </button>
                        @endforeach
                    </div>

                    {{-- بوم خودتطبیق‌شونده با ابعاد طبیعی تصویر --}}
                    <div
                        x-on:click="onCanvasClick($event)"
                        class="relative w-full rounded-2xl border-2 border-dashed border-amber-300 dark:border-slate-700 cursor-crosshair overflow-hidden shadow-inner flex items-center justify-center transition-all duration-300 select-none"
                        x-bind:class="canvasBackground ? 'h-auto bg-slate-950' : 'h-40 bg-gradient-to-b from-amber-100 to-amber-50 dark:from-slate-800 dark:to-slate-850'"
                    >
                        {{-- به محض انتخاب یا ثبت عکس، تصویر با عرض ۱۰۰٪ و ارتفاع طبیعی لود می‌شود و بوم را به اندازه خود درمی‌آورد --}}
                        <template x-if="canvasBackground">
                            <img
                                x-bind:src="canvasBackground"
                                alt="فرش کارشناسی"
                                class="w-full h-auto max-h-[70vh] object-contain block select-none pointer-events-none"
                                draggable="false"
                            />
                        </template>

                        {{-- لایه تاریک‌کننده بسیار ملایم روی عکس جهت خوانایی بهتر پین‌ها --}}
                        <div x-show="canvasBackground" class="absolute inset-0 bg-black/15 pointer-events-none"></div>

                        {{-- طرح شماتیک فقط در صورت نبود هیچ عکسی نمایش داده می‌شود --}}
                        <template x-if="!canvasBackground">
                            <div class="contents">
                                <div class="absolute inset-x-0 top-0 h-2 bg-white/70 dark:bg-slate-700 border-b border-amber-200 dark:border-slate-600"></div>
                                <div class="absolute inset-x-0 bottom-0 h-2 bg-white/70 dark:bg-slate-700 border-t border-amber-200 dark:border-slate-600"></div>
                                <span class="text-[11px] font-bold text-amber-700/50 dark:text-slate-500 select-none pointer-events-none">
                                    📷 عکس بگیرید تا روی تصویر واقعی علامت بزنید
                                </span>
                            </div>
                        </template>

                        {{-- راهنمای لمس روی عکس --}}
                        <span x-show="canvasBackground" class="absolute top-2 right-2 text-[10px] font-bold bg-black/70 text-white px-2.5 py-1 rounded-xl select-none pointer-events-none shadow">
                            لمس روی عکس برای ثبت نقطه عیب
                        </span>

                        {{-- پین‌های نشانه‌گذاری شده روی فرش --}}
                        @foreach($item['defect_pins'] as $pin)
                            <div
                                style="left: {{ $pin['x'] }}%; top: {{ $pin['y'] }}%;"
                                class="absolute transform -translate-x-1/2 -translate-y-1/2 pointer-events-none flex flex-col items-center z-10"
                            >
                                <span class="w-4 h-4 rounded-full bg-rose-600 border-2 border-white shadow-md animate-ping absolute"></span>
                                <span class="w-4 h-4 rounded-full bg-rose-600 border-2 border-white shadow-md relative"></span>
                                <span class="text-[9px] bg-black/90 text-white px-1.5 py-0.5 rounded-md font-bold whitespace-nowrap mt-0.5 shadow">
                                    {{ $pin['label'] }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- ۵. عکاسی با فشرده‌سازی خودکار و سوئیچ بوم با بندانگشتی‌ها --}}
                <div>
                    <label class="text-[11px] font-bold text-slate-500 block mb-1.5">تصاویر عیوب اولیه یا کل فرش:</label>
                    <div class="flex items-center gap-3">
                        <label class="flex-1 py-3 px-4 rounded-2xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 font-bold text-xs flex items-center justify-center gap-2 cursor-pointer active:scale-95 transition">
                            <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            <span x-show="!isCompressing">عکاسی با دوربین گوشی</span>
                            <span x-show="isCompressing" class="text-amber-600 animate-pulse">در حال بهینه‌سازی حجم عکس...</span>
                            <input
                                type="file"
                                accept="image/*"
                                capture="environment"
                                multiple
                                x-on:change="handlePhotoCapture($event)"
                                class="hidden"
                            />
                        </label>
                    </div>

                    {{-- گالری بندانگشتی‌ها با قابلیت لمس برای تغییر پس‌زمینه بوم --}}
                    @if(! empty($item['temp_photos']) || ! empty($item['existing_photos']))
                        <div class="flex items-center gap-2 mt-2.5 overflow-x-auto pb-1">
                            @foreach($item['existing_photos'] as $photoUrl)
                                <img
                                    src="{{ $photoUrl }}"
                                    x-on:click.stop="canvasBackground = '{{ $photoUrl }}'"
                                    class="w-14 h-14 object-cover rounded-xl border border-slate-200 dark:border-slate-700 shrink-0 cursor-pointer shadow-sm hover:ring-2 hover:ring-amber-500 transition"
                                    title="لمس برای تنظیم به عنوان بوم نشانه‌گذاری"
                                />
                            @endforeach
                            @foreach($item['temp_photos'] as $tempPhoto)
                                <img
                                    src="{{ $tempPhoto->temporaryUrl() }}"
                                    x-on:click.stop="canvasBackground = '{{ $tempPhoto->temporaryUrl() }}'"
                                    class="w-14 h-14 object-cover rounded-xl border-2 border-emerald-500 shrink-0 cursor-pointer shadow-sm hover:ring-2 hover:ring-amber-500 transition"
                                    title="لمس برای تنظیم به عنوان بوم نشانه‌گذاری"
                                />
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- ۶. قیمت این قلم کالا --}}
                <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-xs">
                    <span class="font-bold text-slate-500">هزینه محاسبه‌شده این تخته:</span>
                    <span class="font-black font-mono text-sm text-emerald-600 dark:text-emerald-400">
                        {{ number_format($item['sub_total']) }} تومان
                    </span>
                </div>
            </div>
        @endforeach
    </div>

    {{-- دکمه افزودن تخته فرش دیگر --}}
    <button
        wire:click="addEmptyItem"
        type="button"
        class="w-full py-3.5 px-4 bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 hover:bg-amber-100 border border-dashed border-amber-300 dark:border-amber-800 rounded-3xl font-black text-xs flex items-center justify-center gap-2 transition active:scale-95"
    >
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        <span>+ افزودن تخته فرش یا قلم کالای دیگر به این سفارش</span>
    </button>

    {{-- یادداشت صوتی و خدمات تکمیلی --}}
    <div class="bg-white dark:bg-slate-900 p-5 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
        {{-- خدمات ویژه --}}
        <div>
            <label class="text-[11px] font-bold text-slate-500 block mb-2">خدمات جانبی درخواستی مشتری:</label>
            <div class="grid grid-cols-2 gap-2">
                @foreach($availableOptions as $opt)
                    <label class="p-3 rounded-2xl bg-slate-50 dark:bg-slate-800 border border-slate-200/60 dark:border-slate-700 text-xs font-bold flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" wire:model="selectedGeneralOptions" value="{{ $opt->id }}" class="rounded text-amber-500 focus:ring-amber-500" />
                        <span class="text-slate-800 dark:text-slate-200">{{ $opt->name }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        {{-- یادداشت متنی راننده برای سالن شستشو --}}
        <div>
            <label class="text-[11px] font-bold text-slate-500 block mb-1">توضیحات و نکات حساس برای رفوگر و سالن شستشو:</label>
            <textarea wire:model="driverNotes" rows="2" class="w-full bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 rounded-2xl text-xs" placeholder="نکات مربوط به حساسیت رنگ، نوع لکه یا تاریخ تحویل..."></textarea>
        </div>

        {{-- ضبط صوت سریع برای کارخانه با Livewire Voice Recorder --}}
        <div
            x-data="{
                isRecording: false,
                mediaRecorder: null,
                audioChunks: [],
                recordedAudioUrl: null,
                async startVoice() {
                    try {
                        const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                        this.mediaRecorder = new MediaRecorder(stream);
                        this.audioChunks = [];
                        this.mediaRecorder.ondataavailable = (e) => this.audioChunks.push(e.data);
                        this.mediaRecorder.onstop = () => {
                            const blob = new Blob(this.audioChunks, { type: 'audio/wav' });
                            const reader = new FileReader();
                            reader.readAsDataURL(blob);
                            reader.onloadend = () => {
                                @this.set('audioNoteBase64', reader.result);
                                this.recordedAudioUrl = URL.createObjectURL(blob);
                            };
                        };
                        this.mediaRecorder.start();
                        this.isRecording = true;
                    } catch(err) {
                        alert('دسترسی به میکروفون داده نشد.');
                    }
                },
                stopVoice() {
                    if (this.mediaRecorder) {
                        this.mediaRecorder.stop();
                        this.isRecording = false;
                    }
                }
            }"
            class="pt-2 border-t border-slate-100 dark:border-slate-800"
        >
            <label class="text-[11px] font-bold text-slate-500 block mb-2">یادداشت صوتی اختصاصی برای کارخانه:</label>
            <div class="flex items-center gap-3">
                <button
                    x-show="!isRecording"
                    x-on:click="startVoice()"
                    type="button"
                    class="py-2.5 px-4 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-800 dark:text-slate-200 font-bold text-xs rounded-2xl flex items-center gap-2 active:scale-95 transition"
                >
                    <svg class="w-5 h-5 text-rose-500" fill="currentColor" viewBox="0 0 24 24"><path d="M12 14c1.66 0 3-1.34 3-3V5c0-1.66-1.34-3-3-3S9 3.34 9 5v6c0 1.66 1.34 3 3 3z"/><path d="M17 11c0 2.76-2.24 5-5 5s-5-2.24-5-5H5c0 3.53 2.61 6.43 6 6.92V21h2v-3.08c3.39-.49 6-3.39 6-6.92h-2z"/></svg>
                    <span>ضبط پیام صوتی (وویس)</span>
                </button>

                <button
                    x-show="isRecording"
                    x-on:click="stopVoice()"
                    type="button"
                    class="py-2.5 px-4 bg-rose-500 text-white font-bold text-xs rounded-2xl flex items-center gap-2 animate-pulse"
                >
                    <span>توقف و ذخیره وویس</span>
                </button>

                <template x-if="recordedAudioUrl">
                    <audio x-bind:src="recordedAudioUrl" controls class="h-8 flex-1"></audio>
                </template>
            </div>
        </div>
    </div>

    {{-- دکمه تایید نهایی و صدور رسید دیجیتال با بررسی وضعیت اینترنت --}}
    <div
        x-data="{
            async submitWithOfflineCheck() {
                if (!navigator.onLine) {
                    const payload = {
                        order_id: {{ $order->id }},
                        items: @this.get('inspectionItems'),
                        driver_notes: @this.get('driverNotes'),
                        audio_note: @this.get('audioNoteBase64'),
                        timestamp: Date.now()
                    };
                    await window.offlineManager.savePendingInspection(payload);
                    await window.offlineManager.checkPendingQueue();
                    alert('اتصال اینترنت برقرار نیست. داده‌های کارشناسی با موفقیت در حافظه گوشی ذخیره شد و به محض وصل شدن اینترنت برای کارخانه مخابره خواهد شد.');
                    window.location.href = '{{ route('driver.orders') }}';
                    return;
                }
                @this.call('submitInspection');
            }
        }"
        class="bg-gradient-to-l from-slate-900 to-slate-800 text-white p-6 rounded-3xl shadow-xl space-y-4"
    >
        <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-slate-300">مجموع برآورد هزینه کارشناسی:</span>
            <span class="text-2xl font-black font-mono text-amber-400">
                {{ number_format($this->calculatedTotal) }} تومان
            </span>
        </div>

        {{-- پد امضای دیجیتال لمسی مشتری در زمان دریافت فرش --}}
        <x-signature-pad
            wire-model="customerSignatureBase64"
            title="امضای مشتری در زمان تحویل دادن فرش به راننده"
            disclaimer="اینجانب صحت عیوب ثبت‌شده، متراژ و تعداد اقلام تحویل داده شده به قالیشویی سراج را تایید می‌نمایم."
        />

        <button
            x-on:click="submitWithOfflineCheck()"
            type="button"
            class="w-full py-4 bg-gradient-to-r from-emerald-500 to-green-600 hover:from-emerald-600 active:scale-95 text-white font-black text-base rounded-2xl flex items-center justify-center gap-2 shadow-lg shadow-green-500/30 transition"
        >
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            <span>تایید کارشناسی، تحویل گرفتن فرش و ارسال رسید پیامکی</span>
        </button>
    </div>
</div>
