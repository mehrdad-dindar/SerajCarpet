// import "../css/client/client.css";
//
// import { driver } from "driver.js";
// import "driver.js/dist/driver.css";

/**
 * Seraj Carpet Fleet - Driver Background GPS, Offline Resilience & Image Compressor
 */

// ================== ۱. موتور فشرده‌سازی تصاویر در مرورگر ==================
window.compressImage = function (file, maxWidth = 1280, maxHeight = 1280, quality = 0.72) {
    return new Promise((resolve, reject) => {
        if (!file || !file.type.startsWith('image/')) {
            return reject(new Error('فایل ورودی تصویر نیست.'));
        }

        const reader = new FileReader();
        reader.readAsDataURL(file);

        reader.onload = (event) => {
            const img = new Image();
            img.src = event.target.result;

            img.onload = () => {
                let width = img.width;
                let height = img.height;

                // محاسبه نسبت تصویر برای حفظ تناسب ابعاد
                if (width > height) {
                    if (width > maxWidth) {
                        height = Math.round((height * maxWidth) / width);
                        width = maxWidth;
                    }
                } else {
                    if (height > maxHeight) {
                        width = Math.round((width * maxHeight) / height);
                        height = maxHeight;
                    }
                }

                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;

                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, width, height);

                // تبدیل خروجی به JPEG با کیفیت کنترل‌شده (زیر ۲۵۰ کیلوبایت)
                canvas.toBlob(
                    (blob) => {
                        if (!blob) {
                            return reject(new Error('خطا در فشرده‌سازی تصویر.'));
                        }
                        const compressedFile = new File([blob], file.name.replace(/\.[^/.]+$/, "") + ".jpg", {
                            type: 'image/jpeg',
                            lastModified: Date.now(),
                        });
                        resolve(compressedFile);
                    },
                    'image/jpeg',
                    quality
                );
            };

            img.onerror = (err) => reject(err);
        };

        reader.onerror = (err) => reject(err);
    });
};

// ================== ۲. پایگاه داده آفلاین IndexedDB ==================
class SerajOfflineManager {
    constructor() {
        this.dbName = 'SerajDriverDB';
        this.dbVersion = 1;
        this.db = null;
        this.isOnline = navigator.onLine;
    }

    async init() {
        await this.openDatabase();
        this.listenNetworkStatus();
        this.checkPendingQueue();
    }

    openDatabase() {
        return new Promise((resolve, reject) => {
            const request = indexedDB.open(this.dbName, this.dbVersion);

            request.onupgradeneeded = (e) => {
                const db = e.target.result;
                if (!db.objectStoreNames.contains('pending_inspections')) {
                    db.createObjectStore('pending_inspections', { keyPath: 'order_id' });
                }
            };

            request.onsuccess = (e) => {
                this.db = e.target.result;
                resolve(this.db);
            };

            request.onerror = (e) => {
                console.error('IndexedDB error:', e.target.error);
                reject(e.target.error);
            };
        });
    }

    listenNetworkStatus() {
        window.addEventListener('online', () => {
            this.isOnline = true;
            this.updateNetworkUI(true);
            this.syncPendingInspections();
        });

        window.addEventListener('offline', () => {
            this.isOnline = false;
            this.updateNetworkUI(false);
        });

        this.updateNetworkUI(navigator.onLine);
    }

    updateNetworkUI(isOnline) {
        const badge = document.getElementById('driver-network-badge');
        if (badge) {
            if (isOnline) {
                badge.className = 'hidden';
            } else {
                badge.className = 'flex items-center gap-1.5 px-3 py-1 rounded-xl bg-rose-500 text-white font-bold text-[11px] animate-pulse';
                badge.innerHTML = '<span>⚠️ اینترنت قطع است (حالت آفلاین)</span>';
            }
        }
    }

    async savePendingInspection(inspectionData) {
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('pending_inspections', 'readwrite');
            const store = tx.objectStore('pending_inspections');

            store.put(inspectionData);

            tx.oncomplete = () => {
                resolve(true);
            };

            tx.onerror = (e) => {
                reject(e.target.error);
            };
        });
    }

    async getAllPendingInspections() {
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('pending_inspections', 'readonly');
            const store = tx.objectStore('pending_inspections');
            const request = store.getAll();

            request.onsuccess = () => resolve(request.result || []);
            request.onerror = (e) => reject(e.target.error);
        });
    }

    async removePendingInspection(orderId) {
        return new Promise((resolve, reject) => {
            const tx = this.db.transaction('pending_inspections', 'readwrite');
            const store = tx.objectStore('pending_inspections');
            store.delete(orderId);

            tx.oncomplete = () => resolve(true);
            tx.onerror = (e) => reject(e.target.error);
        });
    }

    async checkPendingQueue() {
        const pending = await this.getAllPendingInspections();
        const countSpan = document.getElementById('pending-sync-count');
        if (countSpan) {
            if (pending.length > 0) {
                countSpan.innerText = pending.length + ' معوقه';
                countSpan.parentElement.classList.remove('hidden');
            } else {
                countSpan.parentElement.classList.add('hidden');
            }
        }
    }

    async syncPendingInspections() {
        const pendingList = await this.getAllPendingInspections();
        if (pendingList.length === 0) return;

        console.log(`Syncing ${pendingList.length} offline inspections with server...`);

        for (const item of pendingList) {
            try {
                // ارسال به متد لایووایر یا اندپوینت همگام‌سازی
                if (window.Livewire) {
                    await window.Livewire.dispatch('sync-offline-order', { payload: item });
                    await this.removePendingInspection(item.order_id);
                }
            } catch (err) {
                console.error(`Failed to sync order ${item.order_id}:`, err);
            }
        }

        this.checkPendingQueue();
    }
}

// ================== ۳. ردیاب موقعیت مکانی GPS راننده ==================
class DriverGPSTracker {
    constructor() {
        this.updateInterval = 30000;
        this.lastLat = null;
        this.lastLng = null;
        this.timerId = null;
    }

    init() {
        if (!('geolocation' in navigator)) return;
        this.sendCurrentPosition();
        this.timerId = setInterval(() => this.sendCurrentPosition(), this.updateInterval);
    }

    async sendCurrentPosition() {
        if (!navigator.onLine) return;

        // دریافت درصد شارژ باتری گوشی راننده در صورت پشتیبانی مرورگر
        let batteryLevel = null;
        if ('getBattery' in navigator) {
            try {
                const battery = await navigator.getBattery();
                batteryLevel = Math.round(battery.level * 100);
            } catch (e) {}
        }

        navigator.geolocation.getCurrentPosition(
            (pos) => {
                const lat = pos.coords.latitude;
                const lng = pos.coords.longitude;
                // تبدیل سرعت از متر بر ثانیه به کیلومتر بر ساعت
                const speed = pos.coords.speed ? Math.round(pos.coords.speed * 3.6) : 0;

                this.lastLat = lat;
                this.lastLng = lng;

                this.postLocationToServer(lat, lng, speed, batteryLevel);
            },
            () => {
                this.updateIndicatorUI(false);
            },
            { enableHighAccuracy: true, timeout: 8000 }
        );
    }

    async postLocationToServer(latitude, longitude, speed, battery_level) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        try {
            await fetch('/dashboard/update-location', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken || '',
                },
                body: JSON.stringify({ latitude, longitude, speed, battery_level }),
            });
            this.updateIndicatorUI(true);
        } catch (e) {
            this.updateIndicatorUI(false);
        }
    }
}

// مقداردهی اولیه پس از بارگذاری DOM
document.addEventListener('DOMContentLoaded', async () => {
    window.offlineManager = new SerajOfflineManager();
    await window.offlineManager.init();

    window.driverTracker = new DriverGPSTracker();
    window.driverTracker.init();
});
