<div class="space-y-5 pb-12" dir="rtl" wire:poll.3s="checkInvoicePaymentStatus">

    {{-- هدر مشخصات مشتری و سفارش --}}
    <div class="bg-white dark:bg-slate-900 p-5 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-3">
        <div class="flex items-center justify-between">
            <div>
                <span class="text-[10px] font-bold text-sky-600 dark:text-sky-400 block">تحویل فرش‌های تمیز به مشتری</span>
                <h2 class="text-base font-black text-slate-900 dark:text-white mt-0.5">
                    {{ $order->customer?->name ?? 'مشتری محترم' }} (#{{ $order->id }})
                </h2>
                <span class="text-xs font-mono text-slate-500" dir="ltr">{{ $order->customer?->phone }}</span>
            </div>

            {{-- دکمه عدم حضور مشتری / مراجعه مجدد --}}
            <button
                wire:click="$set('showRevisitModal', true)"
                type="button"
                class="py-2 px-3 rounded-2xl bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 font-bold text-xs border border-rose-200 dark:border-rose-900 flex items-center gap-1.5 active:scale-95 transition"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>مراجعه مجدد</span>
            </button>
        </div>

        {{-- نشان‌های مشتری مجاز برای راننده --}}
        @if($order->customer && $order->customer->driverVisibleBadges->isNotEmpty())
            <div class="flex items-center gap-1.5 flex-wrap pt-2 border-t border-slate-100 dark:border-slate-800">
                @foreach($order->customer->driverVisibleBadges as $badge)
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black border bg-sky-50 dark:bg-sky-950/50 text-sky-800 dark:text-sky-300 border-sky-200 dark:border-sky-800">
                        {{ $badge->name }}
                    </span>
                @endforeach
            </div>
        @endif

        {{-- تذکرات و هشدارهای مهم تسویه --}}
        @if($order->customer && $order->customer->driverVisibleComments->isNotEmpty())
            <div class="p-3 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-900 dark:text-amber-200 text-xs space-y-1">
                <span class="font-bold block text-[11px]">⚠️ تذکر مهم دفتر در زمان تحویل:</span>
                @foreach($order->customer->driverVisibleComments as $c)
                    <p class="text-[11px] leading-relaxed">{{ $c->body }}</p>
                @endforeach
            </div>
        @endif
    </div>

    {{-- ۱. چک‌لیست تطبیق اقلام در زمان تحویل --}}
    <div class="bg-white dark:bg-slate-900 p-5 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-3">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2.5">
            <div>
                <h3 class="text-xs font-black text-slate-900 dark:text-white">چک‌لیست اقلام تحویلی</h3>
                <span class="text-[10px] text-slate-400">قبل از تحویل، سلامت فرش‌ها را با مشتری بررسی و تیک بزنید.</span>
            </div>
            <button wire:click="selectAllItems" type="button" class="text-[11px] text-amber-600 dark:text-amber-400 font-bold hover:underline">
                تایید سلامت همه
            </button>
        </div>

        <div class="space-y-2">
            @foreach($order->items as $item)
                @php
                    $isVerified = in_array($item->id, $verifiedItemIds, true);
                    $opts = is_array($item->options) ? $item->options : [];
                    $tagCode = $opts['tag_code'] ?? "{$order->id}-{$loop->iteration}";
                @endphp

                <div
                    wire:click="toggleItemVerification({{ $item->id }})"
                    class="p-3.5 rounded-2xl border transition cursor-pointer flex items-center justify-between {{ $isVerified ? 'bg-emerald-50/70 border-emerald-500 dark:bg-emerald-950/40' : 'bg-slate-50 dark:bg-slate-800/60 border-slate-200 dark:border-slate-700' }}"
                >
                    <div class="flex items-center gap-3">
                        <div class="w-5 h-5 rounded-lg border-2 flex items-center justify-center transition {{ $isVerified ? 'bg-emerald-500 border-emerald-500 text-white' : 'border-slate-300 dark:border-slate-600' }}">
                            @if($isVerified)
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                            @endif
                        </div>

                        <div>
                            <strong class="text-xs font-bold text-slate-800 dark:text-slate-100 block">
                                {{ $item->property?->fullTitle ?? 'فرش' }}
                            </strong>
                            <div class="flex items-center gap-2 mt-0.5 text-[10px] text-slate-500 font-mono">
                                <span>تگ: {{ $tagCode }}</span>
                                <span>•</span>
                                <span>{{ $item->dimensions }} متری</span>
                                @if($item->color)
                                    <span>•</span>
                                    <span class="font-sans">رنگ: {{ $item->color->name }}</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <span class="text-xs font-mono font-bold text-slate-700 dark:text-slate-300">
                        {{ number_format((int) $item->sub_total) }} ت
                    </span>
                </div>
            @endforeach
        </div>
    </div>

    {{-- ۱. چک‌لیست اقلام تحویلی با تفکیک تحویل یا کسری کارخانه --}}
    <div class="space-y-2.5">
        @foreach($order->items as $item)
            @php
                $decision = $itemDeliveryDecisions[$item->id] ?? 'delivered';
                $isDelivered = $decision === 'delivered';
                $opts = is_array($item->options) ? $item->options : [];
                $tagCode = $opts['tag_code'] ?? "{$order->id}-{$loop->iteration}";
            @endphp

            <div class="p-3.5 rounded-2xl border transition {{ $isDelivered ? 'bg-emerald-50/70 border-emerald-500 dark:bg-emerald-950/40' : 'bg-rose-50/80 border-rose-400 dark:bg-rose-950/40' }}">
                <div class="flex items-center justify-between mb-2">
                    <div>
                        <strong class="text-xs font-bold text-slate-800 dark:text-slate-100 block">
                            {{ $item->property?->fullTitle ?? 'فرش' }}
                        </strong>
                        <div class="flex items-center gap-2 text-[10px] text-slate-500 font-mono">
                            <span>تگ: {{ $tagCode }}</span>
                            <span>•</span>
                            <span>{{ $item->dimensions }} متری</span>
                        </div>
                    </div>
                    <span class="text-xs font-mono font-bold {{ $isDelivered ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-500' }}">
                            {{ number_format((int) $item->sub_total) }} ت
                        </span>
                </div>

                {{-- سوئیچ تعیین وضعیت این تخته: تحویل به مشتری یا کسری کارخانه --}}
                <div class="grid grid-cols-2 gap-1.5 p-1 bg-white/80 dark:bg-slate-900/80 rounded-xl border border-slate-200 dark:border-slate-700 text-center">
                    <button
                        type="button"
                        wire:click="setItemDecision({{ $item->id }}, 'delivered')"
                        class="py-1.5 rounded-lg text-[11px] font-black transition {{ $isDelivered ? 'bg-emerald-500 text-white shadow-sm' : 'text-slate-500 hover:bg-slate-100' }}"
                    >
                        ✓ تحویل به مشتری
                    </button>
                    <button
                        type="button"
                        wire:click="setItemDecision({{ $item->id }}, 'delayed')"
                        class="py-1.5 rounded-lg text-[11px] font-black transition {{ ! $isDelivered ? 'bg-rose-500 text-white shadow-sm' : 'text-slate-500 hover:bg-slate-100' }}"
                    >
                        ⚠️ مانده در کارخانه (کسری)
                    </button>
                </div>
            </div>
        @endforeach
    </div>

    {{-- پد امضای دیجیتال تحویل مشتری --}}
    <x-signature-pad
        wire-model="customerSignatureBase64"
        title="امضای مشتری در زمان تحویل گرفتن فرش شسته شده"
        disclaimer="اینجانب اقلام فوق را به صورت کامل و سالم تحویل گرفته و صحت تسویه حساب را تایید می‌نمایم."
    />

    {{-- ۲. بخش تسویه حساب و روش‌های پرداخت --}}
    <div class="bg-white dark:bg-slate-900 p-5 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
        <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
            <div>
                <span class="text-[10px] font-bold text-slate-400 block">مبلغ قابل پرداخت فاکتور:</span>
                <span class="text-xl font-black font-mono text-emerald-600 dark:text-emerald-400">
                    {{ number_format($remainingPayable) }} تومان
                </span>
            </div>

            @if($invoice && $invoice->status === 'paid')
                <span class="px-3 py-1 bg-emerald-100 dark:bg-emerald-950/80 text-emerald-700 dark:text-emerald-300 text-xs font-black rounded-full flex items-center gap-1">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span>تسویه شده آنلاین</span>
                </span>
            @elseif($previouslyPaidAmount > 0)
                <span class="text-[11px] font-bold text-amber-600">
                    (کسر بیعانه: {{ number_format($previouslyPaidAmount) }} ت)
                </span>
            @endif
        </div>

        {{-- تب‌های انتخاب روش پرداخت --}}
        <div class="grid grid-cols-4 gap-1.5 p-1 bg-slate-100 dark:bg-slate-800 rounded-2xl">
            <button
                type="button"
                wire:click="$set('paymentMethod', 'pos')"
                class="py-2.5 rounded-xl text-xs font-black transition {{ $paymentMethod === 'pos' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500' }}"
            >
                کارتخوان
            </button>
            <button
                type="button"
                wire:click="$set('paymentMethod', 'online_qr')"
                class="py-2.5 rounded-xl text-xs font-black transition {{ $paymentMethod === 'online_qr' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500' }}"
            >
                اسکن QR
            </button>
            <button
                type="button"
                wire:click="$set('paymentMethod', 'online_sms')"
                class="py-2.5 rounded-xl text-xs font-black transition {{ $paymentMethod === 'online_sms' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500' }}"
            >
                پیامک درگاه
            </button>
            <button
                type="button"
                wire:click="$set('paymentMethod', 'cash')"
                class="py-2.5 rounded-xl text-xs font-black transition {{ $paymentMethod === 'cash' ? 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500' }}"
            >
                نقدی
            </button>
        </div>

        {{-- فرم پرداخت کارتخوان سیار (POS) --}}
        @if($paymentMethod === 'pos')
            <div class="space-y-3 p-4 bg-slate-50 dark:bg-slate-800/60 rounded-2xl border border-slate-200/60 dark:border-slate-700 animate-fade-in">
                <div>
                    <label class="text-[11px] font-bold text-slate-500 block mb-1">شماره مرجع / پیگیری کارتخوان (RRN) *</label>
                    <input
                        type="text"
                        wire:model="posRrn"
                        placeholder="مثال: 00482910"
                        class="w-full bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 rounded-xl text-sm font-mono text-center focus:ring-amber-500"
                        dir="ltr"
                    />
                    @error('posRrn') <span class="text-xs text-rose-500 mt-1 block">{{ $message }}</span> @enderror
                </div>

                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 block mb-1">دستگاه کارتخوان</label>
                        <select wire:model="posBankName" class="w-full bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-700 rounded-xl text-xs">
                            <option value="ملی / سداد">ملی (سداد)</option>
                            <option value="سامان / سپ">سامان (سپ)</option>
                            <option value="بهپرداخت ملت">ملت (بهپرداخت)</option>
                            <option value="پاسارگاد">پاسارگاد</option>
                        </select>
                    </div>

                    <div>
                        <label class="text-[11px] font-bold text-slate-500 block mb-1">عکس رسید پوز (اختیاری)</label>
                        <label class="w-full py-2 px-3 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-600 dark:text-slate-300 font-bold flex items-center justify-center gap-1.5 cursor-pointer">
                            <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/></svg>
                            <span>{{ $posReceiptPhoto ? 'عکس رسید انتخاب شد' : 'عکاسی از رسید' }}</span>
                            <input type="file" wire:model="posReceiptPhoto" accept="image/*" capture="environment" class="hidden" />
                        </label>
                    </div>
                </div>
            </div>
        @endif

        {{-- فرم پرداخت اینترنتی با اسکن QR کد --}}
        @if($paymentMethod === 'online_qr')
            @php
                $qrUrl = route('customer.panel.invoice.purchase', ['invoice' => $this->invoice?->id]);
                $qrImageSrc = "https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=" . urlencode($qrUrl);
            @endphp
            <div class="p-5 bg-slate-50 dark:bg-slate-800/60 rounded-2xl border border-slate-200/60 dark:border-slate-700 text-center space-y-3 animate-fade-in">
                <span class="text-xs font-bold text-slate-600 dark:text-slate-300 block">
                    مشتری می‌تواند تصویر زیر را با دوربین گوشی اسکن کرده و وارد درگاه پرداخت زرین‌پال شود:
                </span>
                <div class="inline-block p-3 bg-white rounded-2xl shadow-md border border-slate-200">
                    <img src="{{ $qrImageSrc }}" alt="QR Code" class="w-44 h-44 mx-auto" />
                </div>
                <div class="flex items-center justify-center gap-1 text-[11px] text-amber-600 dark:text-amber-400 font-bold">
                    <span class="w-2 h-2 rounded-full bg-amber-500 animate-ping"></span>
                    <span>سیستم در حال شنود تایید پرداخت آنلاین است...</span>
                </div>
            </div>
        @endif

        {{-- ارسال پیامک لینک پرداخت در لحظه --}}
        @if($paymentMethod === 'online_sms')
            <div class="p-5 bg-slate-50 dark:bg-slate-800/60 rounded-2xl border border-slate-200/60 dark:border-slate-700 text-center space-y-3 animate-fade-in">
                <span class="text-xs font-bold text-slate-600 dark:text-slate-300 block">
                    ارسال لینک فاکتور و درگاه پرداخت به شماره موبایل مشتری ({{ $order->customer?->phone }}):
                </span>
                <button
                    wire:click="sendPaymentLinkSms"
                    type="button"
                    class="py-3 px-6 bg-sky-500 hover:bg-sky-600 text-white font-extrabold text-xs rounded-2xl shadow-md shadow-sky-500/20 active:scale-95 transition inline-flex items-center gap-2"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                    <span>ارسال فوری پیامک لینک درگاه</span>
                </button>
            </div>
        @endif

        {{-- پرداخت نقدی --}}
        @if($paymentMethod === 'cash')
            <div class="p-4 bg-amber-50 dark:bg-amber-950/40 rounded-2xl border border-amber-200 dark:border-amber-900 text-xs text-amber-800 dark:text-amber-300 leading-relaxed animate-fade-in">
                <strong>توجه:</strong> راننده گرامی، شما مسئول دریافت مبلغ دقیق <strong>{{ number_format($remainingPayable) }} تومان</strong> به صورت نقدی از مشتری هستید.
            </div>
        @endif
    </div>

    {{-- دکمه تایید نهایی تحویل و تسویه کامل --}}
    <button
        wire:click="finalizeDelivery"
        type="button"
        class="w-full py-4 bg-gradient-to-r from-emerald-500 to-green-600 hover:from-emerald-600 text-white font-black text-base rounded-2xl flex items-center justify-center gap-2 shadow-xl shadow-green-500/30 transition transform active:scale-95"
    >
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <span>تایید تسویه و تحویل قطعی سفارش</span>
    </button>

    {{-- مودال ثبت مراجعه مجدد / عدم حضور مشتری --}}
    @if($showRevisitModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-sm" dir="rtl">
            <div class="bg-white dark:bg-slate-900 p-6 rounded-3xl max-w-sm w-full space-y-4 shadow-2xl border border-slate-200 dark:border-slate-800 animate-fade-in">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <h3 class="text-sm font-black text-slate-900 dark:text-white">ثبت مراجعه مجدد سفارش #{{ $order->id }}</h3>
                    <button wire:click="$set('showRevisitModal', false)" class="text-slate-400 hover:text-slate-600">&times;</button>
                </div>

                <div class="space-y-3">
                    <div>
                        <label class="text-[11px] font-bold text-slate-500 block mb-1">علت عدم تحویل:</label>
                        <select wire:model="revisitReason" class="w-full bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 rounded-xl text-xs font-bold">
                            <option value="not_home">عدم حضور مشتری در محل</option>
                            <option value="postponed_by_customer">درخواست موکول به زمان دیگر توسط مشتری</option>
                            <option value="money_issue">عدم آمادگی وجه تسویه توسط مشتری</option>
                            <option value="other">سایر دلایل</option>
                        </select>
                    </div>

                    <div>
                        <label class="text-[11px] font-bold text-slate-500 block mb-1">توضیحات تکمیلی راننده:</label>
                        <textarea wire:model="revisitNotes" rows="2" class="w-full bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 rounded-xl text-xs" placeholder="توضیحات کوتاه درباره هماهنگی با مشتری..."></textarea>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2 pt-2">
                    <button wire:click="$set('showRevisitModal', false)" type="button" class="py-2.5 px-4 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100">
                        انصراف
                    </button>
                    <button wire:click="submitRevisit" type="button" class="py-2.5 px-4 bg-rose-500 hover:bg-rose-600 text-white font-black text-xs rounded-xl shadow-md shadow-rose-500/20 active:scale-95 transition">
                        ثبت مراجعه مجدد
                    </button>
                </div>
            </div>
        </div>
    @endif

</div>
