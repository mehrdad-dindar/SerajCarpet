@props([
    'wireModel' => 'customerSignatureBase64',
    'title' => 'امضای دیجیتال مشتری',
    'disclaimer' => 'اینجانب صحت عیوب ثبت‌شده و تعداد اقلام را تایید می‌نمایم.',
])

<div
    x-data="{
        isDrawing: false,
        hasSignature: false,
        canvas: null,
        ctx: null,

        init() {
            this.canvas = this.$refs.sigCanvas;
            this.ctx = this.canvas.getContext('2d');
            this.resizeCanvas();

            window.addEventListener('resize', () => this.resizeCanvas());
        },

        resizeCanvas() {
            const rect = this.canvas.getBoundingClientRect();
            // دو برابر کردن رزولوشن داخلی بوم برای کیفیت بالای رندرهای رتینا در موبایل
            this.canvas.width = rect.width * 2;
            this.canvas.height = 240;
            this.ctx.scale(2, 2);
            this.ctx.lineWidth = 2.5;
            this.ctx.lineCap = 'round';
            this.ctx.lineJoin = 'round';
            this.ctx.strokeStyle = '#0f172a';
        },

        getPos(e) {
            const rect = this.canvas.getBoundingClientRect();
            const clientX = e.touches ? e.touches[0].clientX : e.clientX;
            const clientY = e.touches ? e.touches[0].clientY : e.clientY;
            return {
                x: clientX - rect.left,
                y: clientY - rect.top
            };
        },

        start(e) {
            this.isDrawing = true;
            const pos = this.getPos(e);
            this.ctx.beginPath();
            this.ctx.moveTo(pos.x, pos.y);
            e.preventDefault();
        },

        draw(e) {
            if (!this.isDrawing) return;
            const pos = this.getPos(e);
            this.ctx.lineTo(pos.x, pos.y);
            this.ctx.stroke();
            this.hasSignature = true;
            e.preventDefault();
        },

        stop() {
            if (!this.isDrawing) return;
            this.isDrawing = false;
            // استخراج Base64 تصویر امضا و ست کردن به متغیر لایووایر
            const dataUrl = this.canvas.toDataURL('image/png');
            @this.set('{{ $wireModel }}', dataUrl);
        },

        clear() {
            this.ctx.clearRect(0, 0, this.canvas.width, this.canvas.height);
            this.hasSignature = false;
            @this.set('{{ $wireModel }}', null);
        }
    }"
    class="bg-white dark:bg-slate-900 p-4 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-3"
>
    <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
        <div class="flex items-center gap-2">
            <svg class="w-5 h-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
            <span class="text-xs font-black text-slate-800 dark:text-slate-100">{{ $title }}</span>
        </div>
        <button
            type="button"
            x-on:click="clear()"
            class="text-[11px] text-rose-500 font-bold hover:underline"
            x-show="hasSignature"
        >
            پاک کردن و امضای مجدد
        </button>
    </div>

    {{-- بوم امضا --}}
    <div class="relative w-full h-[120px] bg-slate-50 dark:bg-slate-800/60 rounded-2xl border-2 border-dashed border-slate-200 dark:border-slate-700 overflow-hidden touch-none flex items-center justify-center">
        <canvas
            x-ref="sigCanvas"
            x-on:mousedown="start($event)"
            x-on:mousemove="draw($event)"
            x-on:mouseup="stop()"
            x-on:mouseleave="stop()"
            x-on:touchstart.passive="start($event)"
            x-on:touchmove.passive="draw($event)"
            x-on:touchend.passive="stop()"
            class="w-full h-full cursor-crosshair"
        ></canvas>

        <span x-show="!hasSignature" class="absolute pointer-events-none text-xs text-slate-400 font-bold select-none">
            انگشت خود را در این کادر بکشید
        </span>
    </div>

    {{-- متادیتای حقوقی و برائت ذمه --}}
    <div class="p-2.5 rounded-xl bg-amber-500/10 border border-amber-500/20 text-[10px] text-amber-900 dark:text-amber-200 leading-relaxed">
        <p class="font-bold mb-1">⚖️ متن تاییدیه حقوقی:</p>
        <p>«{{ $disclaimer }}»</p>
        <div class="flex items-center justify-between mt-1 text-slate-500 dark:text-slate-400 font-mono text-[9px]">
            <span>زمان: {{ verta()->format('Y/m/d H:i:s') }}</span>
            <span>IP کلاینت: {{ request()->ip() }}</span>
        </div>
    </div>
</div>
