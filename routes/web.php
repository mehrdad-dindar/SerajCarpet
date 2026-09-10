<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\Customer\InvoiceController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DriverLocationController;
use App\Http\Controllers\PropertyController;
use App\Http\Controllers\VoipRecordingController;
use App\Livewire\Auth\Login;
use App\Livewire\Customer\Addresses;
use App\Livewire\Customer\Invoice as CustomerInvoices;
use App\Livewire\Customer\Invoice\Show as CustomerInvoiceShow;
use App\Livewire\Customer\Panel as CustomerPanel;
use App\Livewire\Driver\MapView;
use App\Livewire\Driver\Order\CreateWizard;
use App\Livewire\Driver\Order\DeliverOrder;
use App\Livewire\Driver\Order\EditOrder;
use App\Livewire\Driver\Orders as DriverOrders;
use App\Livewire\Driver\Panel as DriverPanel;
use App\Livewire\Customer\Profile as CustomerProfile;
use App\Livewire\Driver\Profile as DriverProfile;
use App\Livewire\Driver\Tasks;
use App\Livewire\SetLocation;
use App\Models\Address;
use App\Models\Customer;
use App\Livewire\Customer\Orders as CustomerOrders;
use App\Livewire\Customer\Order\Show as CustomerOrderShow;
use Hashids\Hashids;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route("login");
});

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');
});

// TODO: Hashed link for submitting location
Route::get('test', function () {
    ////    return view('welcome');
    //    $recipient = auth()->user();
    //
    //    \Filament\Notifications\Notification::make()
    //        ->title('Saved successfully')
    //        ->sendToDatabase($recipient);
    //    dd("sent");
    $hashids = new Hashids('', 6);
    $hashedID = $hashids->encode(56);
    return '<a href="'.\route("set-location", $hashedID).'">hi</a>';
});
Route::get('/set-location/{id}', SetLocation::class)->name('set-location');

Route::post('neshan', [CustomerController::class, 'getFullAddress'])->name('getFullAddress');
Route::post('create_address', [CustomerController::class, 'createAddress'])->name('create.address');


Route::middleware(['guest'])->group(function () {
    //    Route::get('login-phone', [AuthController::class, 'loginPhone'])->name('login-phone');
    //    Route::post('login-phone', [AuthController::class, 'doLoginPhone'])->name('doLoginPhone');
    //    Route::get('verify', [AuthController::class, 'verify'])->name('verify');
    //    Route::post('doVerify', [AuthController::class, 'doVerify'])->name('doVerify');
});
Route::get('/login', Login::class)->name('login');

Route::middleware(['auth:customer'])->prefix('panel')->group(function () {
    Route::get('/', CustomerPanel::class)->name('customer.panel.index');
    Route::get('/profile', CustomerProfile::class)->name('customer.panel.profile');
    Route::get('/addresses', Addresses::class)->name('customer.panel.addresses');

    Route::prefix('orders')->group(function () {
        Route::get('/', CustomerOrders::class)->name('customer.panel.orders');
        Route::get('/new', \App\Livewire\Customer\Order\CreateOrderWizard::class)->name('customer.panel.orders.new'); // روت جدید
        Route::get('{order}', CustomerOrderShow::class)->name('customer.panel.order.show');
    });

    Route::prefix('invoices')->group(function () {
        Route::get('/', CustomerInvoices::class)->name('customer.panel.invoices');
        Route::get('{invoice}', CustomerInvoiceShow::class)->name('customer.panel.invoice.show');
        Route::get('{invoice}/purchase', [InvoiceController::class, 'purchase'])->name('customer.panel.invoice.purchase');
        Route::get('{invoice}/purchase/result', [InvoiceController::class, 'result'])->name('customer.panel.invoice.purchase.result');
    });
});

Route::middleware(['auth:driver'])->prefix('dashboard')->group(function () {
    Route::post('/update-location', [DriverLocationController::class, 'updateLocation']);
    Route::get('/', DriverPanel::class)->name('driver.panel.index');
    Route::get('/orders', DriverOrders::class)->name('driver.orders');
    Route::get('/orders/{order}/edit', EditOrder::class)->name('driver.orders.edit');
    Route::get('/orders/{order}/deliver', DeliverOrder::class)->name('driver.orders.deliver');
    Route::get('/map', MapView::class)->name('driver.map');
    Route::get('/profile', DriverProfile::class)->name('driver.panel.profile');
    Route::get('/order/wizard', CreateWizard::class)->name('driver.order.wizard');
    Route::get('/customers', CustomerController::class)->name('customer.index');
    Route::get('/properties', PropertyController::class)->name('property.index');
    Route::get('/properties/dimensions/{property}', [PropertyController::class,'getDimensions'])
        ->name('property.dimensions');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/voip/recordings/{callLog}', [VoipRecordingController::class, 'stream'])
        ->name('voip.recordings.stream');
});
