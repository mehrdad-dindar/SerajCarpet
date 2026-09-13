<x-filament-panels::page>
    <div wire:poll.15s class="space-y-4" dir="rtl">

        {{-- نوار فیلتر و کارت‌های مشخصات رانندگان --}}
        <div class="p-5 bg-white dark:bg-gray-900 rounded-3xl border border-gray-200/80 dark:border-gray-800 shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-2xl bg-amber-500 text-white flex items-center justify-center">
                    <x-filament::icon icon="heroicon-o-truck" class="w-6 h-6" />
                </div>
                <div>
                    <h3 class="text-sm font-black text-gray-900 dark:text-white">نمایش خط سیر راننده:</h3>
                    <select wire:model.live="selectedDriverId" class="mt-1 bg-gray-50 dark:bg-gray-800 border-gray-200 dark:border-gray-700 rounded-xl text-xs font-bold">
                        <option value="">-- نمایش آخرین موقعیت همه رانندگان --</option>
                        @foreach($this->activeDrivers as $driver)
                            <option value="{{ $driver->id }}">{{ $driver->name }} ({{ $driver->car_tag ?: 'بدون پلاک' }})</option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- راهنمای رنگ‌های خط سیر سرعت روی نقشه --}}
            <div class="flex items-center gap-4 text-xs font-bold text-gray-500">
                <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-emerald-500"></span> حرکت روان (>20 km/h)</span>
                <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-amber-500"></span> ترافیک / آهسته (5-20 km/h)</span>
                <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-rose-500"></span> توقف در محل (<5 km/h)</span>
            </div>
        </div>

        {{-- کانتینر نقشه Leaflet --}}
        <div class="relative w-full h-[600px] rounded-3xl overflow-hidden border border-gray-200 dark:border-gray-800 shadow-md">
            <div id="fleet-map" class="w-full h-full" wire:ignore></div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof L === 'undefined') return;

                const map = L.map('fleet-map', { zoomControl: false }).setView([35.6892, 51.3890], 12);
                L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(map);
                L.control.zoom({ position: 'topright' }).addTo(map);

                let markersLayer = L.layerGroup().addTo(map);
                let polylineLayer = L.layerGroup().addTo(map);

                function updateMapData() {
                    markersLayer.clearLayers();
                    polylineLayer.clearLayers();

                    const trail = @json($this->driverTrail);
                    const drivers = @json($this->activeDrivers);

                    // ۱. اگر راننده خاصی انتخاب شده باشد، خط سیر او با پالت سرعت ترسیم می‌شود
                    if (trail.length > 1) {
                        for (let i = 0; i < trail.length - 1; i++) {
                            const pt1 = [trail[i].lat, trail[i].lng];
                            const pt2 = [trail[i + 1].lat, trail[i + 1].lng];
                            const speed = trail[i].speed;

                            // تعیین رنگ بر مبنای سرعت
                            const color = speed > 20 ? '#10b981' : (speed >= 5 ? '#f59e0b' : '#ef4444');

                            L.polyline([pt1, pt2], { color: color, weight: 5, opacity: 0.85 }).addTo(polylineLayer);
                        }

                        // آخرین نقطه به عنوان موقعیت فعلی راننده با آیکون ون
                        const lastPt = trail[trail.length - 1];
                        const driverMarker = L.circleMarker([lastPt.lat, lastPt.lng], {
                            radius: 10,
                            fillColor: '#3b82f6',
                            color: '#ffffff',
                            weight: 3,
                            fillOpacity: 1
                        }).addTo(markersLayer);

                        driverMarker.bindPopup(`
                        <div class="text-right font-sans text-xs space-y-1">
                            <strong class="font-bold block">موقعیت لحظه‌ای راننده</strong>
                            <div>سرعت: <b>${lastPt.speed} km/h</b></div>
                            <div>شارژ باتری: <b>${lastPt.battery ? lastPt.battery + '%' : 'نامشخص'}</b></div>
                            <div>آخرین ثبت: <b>${lastPt.time}</b></div>
                        </div>
                    `).openPopup();

                        map.panTo([lastPt.lat, lastPt.lng]);
                    } else {
                        // ۲. حالت پیش‌فرض: نمایش آخرین مکان کلیه رانندگان فعال
                        const bounds = [];
                        drivers.forEach(d => {
                            if (d.location && d.location.latitude && d.location.longitude) {
                                const pos = [d.location.latitude, d.location.longitude];
                                bounds.push(pos);

                                const m = L.circleMarker(pos, {
                                    radius: 9,
                                    fillColor: d.status === 'active' ? '#10b981' : '#f59e0b',
                                    color: '#ffffff',
                                    weight: 2,
                                    fillOpacity: 0.9
                                }).addTo(markersLayer);

                                m.bindPopup(`
                                <div class="text-right font-sans text-xs space-y-1">
                                    <strong class="font-bold block">${d.name}</strong>
                                    <div>وضعیت: <b>${d.status === 'active' ? 'در ماموریت' : 'استراحت'}</b></div>
                                    <div>سرعت: <b>${d.location.speed || 0} km/h</b></div>
                                    <div>باتری گوشی: <b>${d.location.battery_level ? d.location.battery_level + '%' : 'نامشخص'}</b></div>
                                    <div class="text-gray-400 font-mono">${d.location.updated_at || ''}</div>
                                </div>
                            `);
                            }
                        });

                        if (bounds.length > 0) {
                            map.fitBounds(bounds, { padding: [50, 50] });
                        }
                    }
                }

                updateMapData();

                // همگام‌سازی نقشه با پولینگ لایووایر
                document.addEventListener('livewire:navigated', updateMapData);
                window.addEventListener('update-map', updateMapData);
            });
        </script>
    @endpush
</x-filament-panels::page>
