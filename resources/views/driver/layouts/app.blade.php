<!DOCTYPE html>
<html lang="fa" dir="rtl" class="h-full bg-slate-100 dark:bg-slate-950">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover" />
    <meta name="apple-mobile-web-app-capable" content="yes" />
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent" />
    <meta name="theme-color" content="#f59e0b" />
    <link rel="manifest" href="{{ asset('manifest-driver.json') }}" />
    <link rel="apple-touch-icon" href="{{ asset('panel/img/apple-icon.png') }}" />

    <title>{{ isset($title) ? $title . ' - ناوگان سراج' : 'پنل راننده - قالیشویی سراج' }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    @vite(['resources/css/client/client.css', 'resources/js/app.js', 'resources/js/driver.js'])
    @livewireStyles
    <wireui:scripts />

    <style>
        /* بهینه‌سازی فونت و کنتراست روز برای محیط‌های پرنور */
        body {
            font-family: IRANSansX, system-ui, -apple-system, sans-serif;
            -webkit-tap-highlight-color: transparent;
            overscroll-behavior-y: contain;
        }
        /* در نظر گرفتن Safe Area در آیفون‌های ناچ‌دار */
        .pb-safe {
            padding-bottom: env(safe-area-inset-bottom, 1rem);
        }
    </style>
</head>
{{-- نوار وضعیت زنده شبکه و هشدارهای آفلاین --}}
<div class="max-w-lg mx-auto px-4 mt-2">
    <div id="driver-network-badge" class="hidden"></div>
    <div class="hidden flex items-center justify-between p-2.5 rounded-2xl bg-amber-500 text-white font-bold text-xs mt-1 shadow-md">
        <span>سفارشات ذخیره‌شده در حافظه آفلاین:</span>
        <span id="pending-sync-count" class="font-mono bg-white/20 px-2 py-0.5 rounded-lg">0 معوقه</span>
    </div>
</div>

<body class="h-full text-slate-800 dark:text-slate-100 antialiased flex flex-col justify-between selection:bg-amber-500 selection:text-white">
<x-srj-notifications />

{{-- هدر ساده و باکنتراست موبایلی --}}
<header class="sticky top-0 z-30 bg-white/95 dark:bg-slate-900/95 backdrop-blur-md border-b border-slate-200 dark:border-slate-800 shadow-sm px-4 py-3 flex items-center justify-between">
    <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-2xl bg-amber-500 text-white flex items-center justify-center font-black text-sm shadow-md shadow-amber-500/30">
            {{ mb_substr(auth('driver')->user()?->name ?? 'ر', 0, 1) }}
        </div>
        <div>
            <div class="flex items-center gap-1.5">
                <h1 class="text-sm font-extrabold leading-tight text-slate-900 dark:text-white">
                    {{ auth('driver')->user()?->name ?? 'راننده محترم' }}
                </h1>
                {{-- نشانگر زنده ارسال GPS --}}
                <span id="driver-gps-indicator" class="w-2 h-2 rounded-full bg-slate-300" title="در حال بررسی موقعیت"></span>
            </div>
            <div class="flex items-center gap-1 text-[11px] text-amber-600 dark:text-amber-400 font-bold">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                <span>{{ shiftSettings()->getCurrentShiftTitle() ?: 'شیفت فعال' }}</span>
            </div>
        </div>
    </div>

    <div class="flex items-center gap-2">
        <livewire:auth.logout />
    </div>
</header>

{{-- محتوای متغیر صفحه با فضای کافی جهت جلوگیری از پوشانده شدن توسط ناوبری پایین --}}
<main class="flex-1 w-full max-w-lg mx-auto px-4 pt-4 pb-28">
    {{ $slot }}
</main>

{{-- نوار ناوبری پایینی موبایل (Bottom Navigation Bar) با دسترسی ارگونومیک شست --}}
@php
    $currentRoute = request()->route() ? request()->route()->getName() : '';
    $ordersCount = \App\Models\OptimizedRoute::getOrdersCount(shiftSettings()->getCurrentShift());
@endphp

<nav class="fixed bottom-0 inset-x-0 z-40 bg-white/95 dark:bg-slate-900/95 backdrop-blur-lg border-t border-slate-200 dark:border-slate-800 shadow-[0_-8px_20px_rgba(0,0,0,0.06)] pb-safe">
    <div class="max-w-lg mx-auto grid grid-cols-4 items-center h-16 px-2">

        {{-- ۱. پیشخوان --}}
        <a href="{{ route('driver.panel.index') }}" class="flex flex-col items-center justify-center gap-1 transition-colors {{ $currentRoute === 'driver.panel.index' ? 'text-amber-600 dark:text-amber-400 font-bold' : 'text-slate-400 hover:text-slate-600' }}">
            <svg class="w-6 h-6" fill="{{ $currentRoute === 'driver.panel.index' ? 'currentColor' : 'none' }}" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
            </svg>
            <span class="text-[11px]">پیشخوان</span>
        </a>

        {{-- ۲. ماموریت‌ها و سفارشات (با بج تعداد زنده) --}}
        <a href="{{ route('driver.orders') }}" class="flex flex-col items-center justify-center gap-1 relative transition-colors {{ $currentRoute === 'driver.orders' ? 'text-amber-600 dark:text-amber-400 font-bold' : 'text-slate-400 hover:text-slate-600' }}">
            <div class="relative">
                <svg class="w-6 h-6" fill="{{ $currentRoute === 'driver.orders' ? 'currentColor' : 'none' }}" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                </svg>
                @if($ordersCount > 0)
                    <span class="absolute -top-1.5 -left-2 bg-rose-500 text-white font-mono text-[10px] font-black w-4 h-4 rounded-full flex items-center justify-center shadow">
                            {{ $ordersCount }}
                        </span>
                @endif
            </div>
            <span class="text-[11px]">ماموریت‌ها</span>
        </a>

        {{-- ۳. نقشه و مسیر بهینه --}}
        <a href="{{ route('driver.map') }}" class="flex flex-col items-center justify-center gap-1 transition-colors {{ $currentRoute === 'driver.map' ? 'text-amber-600 dark:text-amber-400 font-bold' : 'text-slate-400 hover:text-slate-600' }}">
            <svg class="w-6 h-6" fill="{{ $currentRoute === 'driver.map' ? 'currentColor' : 'none' }}" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
            </svg>
            <span class="text-[11px]">مسیر تردد</span>
        </a>

        {{-- ۴. پروفایل و حساب کاربری --}}
        <a href="{{ route('driver.panel.profile') }}" class="flex flex-col items-center justify-center gap-1 transition-colors {{ $currentRoute === 'driver.panel.profile' ? 'text-amber-600 dark:text-amber-400 font-bold' : 'text-slate-400 hover:text-slate-600' }}">
            <svg class="w-6 h-6" fill="{{ $currentRoute === 'driver.panel.profile' ? 'currentColor' : 'none' }}" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
            </svg>
            <span class="text-[11px]">پروفایل</span>
        </a>
    </div>
</nav>

{{-- ثبت خودکار سرویس ورکر PWA --}}
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw-driver.js').catch(() => {});
        });
    }
</script>

@livewireScripts
@stack('scripts')
</body>
</html>
