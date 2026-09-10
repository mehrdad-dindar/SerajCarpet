<div class="h-[calc(100vh-8.5rem)] w-full relative rounded-3xl overflow-hidden border border-gray-200 dark:border-gray-700 shadow-md">
    <div id="driver-fullscreen-map" class="w-full h-full"></div>

    {{-- نوار شناور وضعیت بالای نقشه --}}
    <div class="absolute top-4 inset-x-4 z-[400] flex justify-between items-center bg-white/90 dark:bg-gray-900/90 backdrop-blur-md px-4 py-2.5 rounded-2xl shadow-lg border border-gray-200/60 dark:border-gray-700 text-xs">
        <div class="flex items-center gap-2 font-bold text-gray-800 dark:text-gray-200">
            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
            <span>مسیر بهینه شیفت: {{ $currentShift ?: 'عادی' }}</span>
        </div>
        <span class="font-bold text-amber-600 dark:text-amber-400">
            {{ count($routeOrders) }} توقف در مسیر
        </span>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof L === 'undefined') return;

                const map = L.map('driver-fullscreen-map', { zoomControl: false }).setView([35.6892, 51.3890], 13);
                L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(map);

                L.control.zoom({ position: 'bottomright' }).addTo(map);

                const orders = @json($routeOrders);
                const latlngs = [];

                orders.forEach((order, index) => {
                    if (order.address && order.address.latitude && order.address.longitude) {
                        const lat = order.address.latitude;
                        const lng = order.address.longitude;
                        latlngs.push([lat, lng]);

                        const marker = L.circleMarker([lat, lng], {
                            color: '#f59e0b',
                            fillColor: '#d97706',
                            fillOpacity: 0.9,
                            radius: 12
                        }).addTo(map);

                        marker.bindPopup(`
                        <div class="text-right font-sans text-xs space-y-1">
                            <strong class="block font-bold">${index + 1}. ${order.customer?.name || 'مشتری'}</strong>
                            <p class="text-gray-600">${order.address.address || ''}</p>
                            <a href="https://nshn.ir/?lat=${lat}&lng=${lng}" target="_blank" class="text-amber-600 font-bold block mt-1">مسیریابی با نشان &larr;</a>
                        </div>
                    `);
                    }
                });

                if (latlngs.length > 0) {
                    const polyline = L.polyline(latlngs, { color: '#f59e0b', weight: 4, dashArray: '6, 8' }).addTo(map);
                    map.fitBounds(polyline.getBounds(), { padding: [40, 40] });
                }
            });
        </script>
    @endpush
</div>
