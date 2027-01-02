<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\CustomerBookingController;
use App\Http\Controllers\NuiteeFlightCheckoutController;
use App\Http\Controllers\TravelSearchController;
use App\Http\Controllers\TravelDetailController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\CustomerController as AdminCustomerController;
use App\Http\Controllers\Admin\ManagedInventoryController;
use App\Http\Controllers\Admin\InventoryCreationController;
use App\Http\Controllers\Admin\InventoryContentController;
use App\Http\Controllers\Admin\SupplierReconciliationController;
use App\Http\Controllers\Admin\SupplierIntegrationController;
use App\Http\Controllers\Admin\WhatsAppSettingsController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\Admin\AvailabilityFeedAdminController;
use App\Http\Controllers\Admin\VacationRentalAdminController;
use App\Http\Controllers\Admin\HotelRateSheetController;
use App\Http\Controllers\Admin\HotelRoomCategoryAdminController;
use App\Http\Controllers\ModulePageController;
use App\Http\Controllers\Payments\StripeHotelCheckoutController;
use App\Http\Controllers\Payments\StripeModuleCheckoutController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/flight-places', [TravelSearchController::class, 'placeSuggestions'])->middleware('throttle:30,1')->name('travel.flight-places');
Route::post('/flights/nuitee/select', [NuiteeFlightCheckoutController::class, 'select'])->middleware('throttle:10,1')->name('customer.flights.nuitee.select');
Route::post('/flights/nuitee/passengers', [NuiteeFlightCheckoutController::class, 'passengers'])->middleware('throttle:10,1')->name('customer.flights.nuitee.passengers');
Route::post('/flights/nuitee/services', [NuiteeFlightCheckoutController::class, 'services'])->middleware('throttle:15,1')->name('customer.flights.nuitee.services');
Route::get('/flights/nuitee/payment-choice/{checkout}', [NuiteeFlightCheckoutController::class, 'paymentChoice'])->middleware('throttle:30,1')->name('customer.flights.nuitee.payment-choice');
Route::post('/flights/nuitee/pay/{checkout}', [NuiteeFlightCheckoutController::class, 'pay'])->middleware('throttle:10,1')->name('customer.flights.nuitee.pay');
Route::get('/flights/nuitee/confirmation/{checkout}', [NuiteeFlightCheckoutController::class, 'confirmation'])->middleware('throttle:30,1')->name('customer.flights.nuitee.confirmation');
Route::get('/{module}', ModulePageController::class)->where('module', 'hotels|vacation-rentals|flights|tours')->name('travel.module');
Route::get('/search/{module}', TravelSearchController::class)->where('module', 'flights|hotels|vacation-rentals|tours|cars')->middleware('throttle:15,1')->name('travel.search');
Route::get('/details/{module}/{id}', [TravelDetailController::class, 'show'])
    ->where(['module' => 'hotels|vacation-rentals|tours|cars', 'id' => '[0-9]+'])
    ->name('travel.detail');
Route::get('/invoice/{module}/{reference}', [AdminBookingController::class, 'publicAccommodationInvoice'])
    ->where(['module' => 'hotels', 'reference' => '[A-Za-z0-9._-]{1,17}'])
    ->middleware('signed')
    ->name('customer.bookings.invoice.public');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [CustomerAccountController::class, 'showLogin'])->name('login');
    Route::post('/login', [CustomerAccountController::class, 'login'])->middleware('throttle:5,1')->name('customer.login.submit');
    Route::get('/forgot-password', [CustomerAccountController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [CustomerAccountController::class, 'sendResetLink'])->middleware('throttle:3,1')->name('password.email');
    Route::get('/reset-password/{token}', [CustomerAccountController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [CustomerAccountController::class, 'resetPassword'])->middleware('throttle:5,1')->name('password.update');
    Route::get('/signup', [CustomerAccountController::class, 'showSignup'])->name('customer.signup');
    Route::post('/signup', [CustomerAccountController::class, 'signup'])->middleware('throttle:3,1')->name('customer.signup.submit');
    Route::post('/resend-activation', [CustomerAccountController::class, 'resendActivation'])->middleware('throttle:3,1')->name('customer.activation.resend');
    Route::get('/signup_success', [CustomerAccountController::class, 'signupSuccess'])->name('customer.signup.success');
});

Route::get('/account/activation/{user_id}/{email_code}', [CustomerAccountController::class, 'activate'])
    ->where(['user_id' => '[0-9]+', 'email_code' => '[0-9]{6}'])->middleware('throttle:10,1')->name('customer.activation');

Route::middleware('auth')->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', AdminDashboardController::class)->name('dashboard');
    Route::get('/customers', [AdminCustomerController::class, 'index'])->name('customers.index');
    Route::get('/suppliers', [SupplierIntegrationController::class, 'index'])->name('suppliers.index');
    Route::get('/whatsapp', [WhatsAppSettingsController::class, 'index'])->name('whatsapp.index');
    Route::get('/payments', [PaymentSettingsController::class, 'index'])->name('payments.index');
    Route::post('/payments/snippe/test-connection', [PaymentSettingsController::class, 'testConnection'])->middleware('throttle:5,1')->name('payments.snippe.test-connection');
    Route::put('/whatsapp', [WhatsAppSettingsController::class, 'update'])->middleware('throttle:10,1')->name('whatsapp.update');
    Route::post('/whatsapp/test-connection', [WhatsAppSettingsController::class, 'testConnection'])->middleware('throttle:5,1')->name('whatsapp.test-connection');
    Route::put('/suppliers/{provider}', [SupplierIntegrationController::class, 'update'])->where('provider', 'ratehawk|duffel|travel_terminus|flightota|welltravel|nuitee')->middleware('throttle:10,1')->name('suppliers.update');
    Route::post('/suppliers/{provider}/test-connection', [SupplierIntegrationController::class, 'testConnection'])->where('provider', 'duffel|flightota|welltravel|nuitee')->middleware('throttle:5,1')->name('suppliers.test-connection');
    Route::post('/suppliers/flightota/test-search', [SupplierIntegrationController::class, 'testFlightOtaSearch'])->middleware('throttle:3,1')->name('suppliers.flightota.test-search');
    Route::post('/suppliers/welltravel/test-search', [SupplierIntegrationController::class, 'testWelltravelSearch'])->middleware('throttle:3,1')->name('suppliers.welltravel.test-search');
    Route::post('/suppliers/welltravel/test-select', [SupplierIntegrationController::class, 'testWelltravelSelect'])->middleware('throttle:5,1')->name('suppliers.welltravel.test-select');
    Route::post('/suppliers/nuitee/test-search', [SupplierIntegrationController::class, 'testNuiteeSearch'])->middleware('throttle:3,1')->name('suppliers.nuitee.test-search');
    Route::post('/suppliers/nuitee/test-verify', [SupplierIntegrationController::class, 'testNuiteeVerify'])->middleware('throttle:5,1')->name('suppliers.nuitee.test-verify');
    Route::post('/suppliers/nuitee/test-prebook', [SupplierIntegrationController::class, 'testNuiteePrebook'])->middleware('throttle:3,1')->name('suppliers.nuitee.test-prebook');
    Route::post('/suppliers/nuitee/test-booking', [SupplierIntegrationController::class, 'testNuiteeBooking'])->middleware('throttle:2,1')->name('suppliers.nuitee.test-booking');
    Route::post('/suppliers/duffel/test-search', [SupplierIntegrationController::class, 'testDuffelSearch'])->middleware('throttle:5,1')->name('suppliers.duffel.test-search');
    Route::post('/suppliers/duffel/test-fare', [SupplierIntegrationController::class, 'testDuffelFare'])->middleware('throttle:5,1')->name('suppliers.duffel.test-fare');
    Route::get('/customers/{userId}', [AdminCustomerController::class, 'show'])->where('userId', '[A-Za-z0-9._-]{1,64}')->name('customers.show');
    Route::patch('/customers/{userId}/status', [AdminCustomerController::class, 'updateStatus'])->where('userId', '[A-Za-z0-9._-]{1,64}')->middleware('throttle:10,1')->name('customers.status');
    Route::get('/inventory/{module}/create', [InventoryCreationController::class, 'create'])->where('module', 'hotels|tours|cars')->name('inventory.create');
    Route::post('/inventory/{module}', [InventoryCreationController::class, 'store'])->where('module', 'hotels|tours|cars')->name('inventory.store');
    Route::get('/inventory/{module}', [ManagedInventoryController::class, 'index'])->where('module', 'hotels|tours|cars')->name('inventory.index');
    Route::get('/inventory/{module}/{id}', [ManagedInventoryController::class, 'edit'])->where(['module' => 'hotels|tours|cars', 'id' => '[0-9]+'])->name('inventory.edit');
    Route::put('/inventory/{module}/{id}', [ManagedInventoryController::class, 'update'])->where(['module' => 'hotels|tours|cars', 'id' => '[0-9]+'])->name('inventory.update');
    Route::put('/inventory/hotels/{hotelId}/amenities', [InventoryContentController::class, 'updateHotelAmenities'])->whereNumber('hotelId')->name('inventory.hotels.amenities.update');
    Route::put('/inventory/hotels/{hotelId}/vacation-rental', [VacationRentalAdminController::class, 'update'])->whereNumber('hotelId')->name('inventory.vacation-rental.update');
    Route::delete('/inventory/hotels/{hotelId}/vacation-rental', [VacationRentalAdminController::class, 'destroy'])->whereNumber('hotelId')->name('inventory.vacation-rental.destroy');
    Route::post('/inventory/hotels/{hotelId}/availability-feeds', [AvailabilityFeedAdminController::class, 'store'])->whereNumber('hotelId')->middleware('throttle:20,1')->name('inventory.availability-feeds.store');
    Route::post('/inventory/hotels/{hotelId}/availability-feeds/{feedId}/refresh', [AvailabilityFeedAdminController::class, 'refresh'])->whereNumber('hotelId')->whereNumber('feedId')->middleware('throttle:20,1')->name('inventory.availability-feeds.refresh');
    Route::delete('/inventory/hotels/{hotelId}/availability-feeds/{feedId}', [AvailabilityFeedAdminController::class, 'destroy'])->whereNumber('hotelId')->whereNumber('feedId')->name('inventory.availability-feeds.destroy');
    Route::put('/inventory/tours/{tourId}/lists', [InventoryContentController::class, 'updateTourLists'])->whereNumber('tourId')->name('inventory.tours.lists.update');
    Route::post('/inventory/{module}/{id}/gallery', [InventoryContentController::class, 'uploadGallery'])->where(['module' => 'hotels|tours|cars', 'id' => '[0-9]+'])->name('inventory.gallery.store');
    Route::delete('/inventory/{module}/{id}/gallery/{imageId}', [InventoryContentController::class, 'deleteGalleryImage'])->where(['module' => 'hotels|tours|cars', 'id' => '[0-9]+', 'imageId' => '[0-9]+'])->name('inventory.gallery.destroy');
    Route::post('/inventory/{module}/{id}/translations', [InventoryContentController::class, 'saveTranslation'])->where(['module' => 'hotels|tours|cars', 'id' => '[0-9]+'])->name('inventory.translations.store');
    Route::post('/inventory/hotels/{hotelId}/rooms/{roomId}/images', [InventoryContentController::class, 'uploadManagedRoomImages'])->whereNumber('hotelId')->whereNumber('roomId')->name('inventory.rooms.images.store');
    Route::delete('/inventory/hotels/{hotelId}/rooms/{roomId}/images/{imageId}', [InventoryContentController::class, 'deleteManagedRoomImage'])->whereNumber('hotelId')->whereNumber('roomId')->whereNumber('imageId')->name('inventory.rooms.images.destroy');
    Route::post('/inventory/hotels/{hotelId}/rooms/{roomId}/blocked-dates', [InventoryContentController::class, 'blockRoomDates'])->whereNumber('hotelId')->whereNumber('roomId')->name('inventory.rooms.blocked-dates.store');
    Route::delete('/inventory/hotels/{hotelId}/rooms/{roomId}/blocked-dates/{blockedDateId}', [InventoryContentController::class, 'unblockRoomDate'])->whereNumber('hotelId')->whereNumber('roomId')->whereNumber('blockedDateId')->name('inventory.rooms.blocked-dates.destroy');
    Route::post('/inventory/tours/{tourId}/itinerary', [ManagedInventoryController::class, 'storeItinerary'])->whereNumber('tourId')->name('inventory.tours.itinerary.store');
    Route::post('/inventory/hotels/{hotelId}/rooms', [ManagedInventoryController::class, 'storeRoom'])->whereNumber('hotelId')->name('inventory.rooms.store');
    Route::put('/inventory/hotels/{hotelId}/rooms/{roomId}', [ManagedInventoryController::class, 'updateRoom'])->whereNumber('hotelId')->whereNumber('roomId')->name('inventory.rooms.update');
    Route::post('/inventory/hotels/{hotelId}/room-categories', [HotelRoomCategoryAdminController::class, 'store'])->whereNumber('hotelId')->name('inventory.room-categories.store');
    Route::put('/inventory/hotels/{hotelId}/room-categories/{categoryId}', [HotelRoomCategoryAdminController::class, 'update'])->whereNumber('hotelId')->whereNumber('categoryId')->name('inventory.room-categories.update');
    Route::delete('/inventory/hotels/{hotelId}/room-categories/{categoryId}', [HotelRoomCategoryAdminController::class, 'destroy'])->whereNumber('hotelId')->whereNumber('categoryId')->name('inventory.room-categories.destroy');
    Route::post('/inventory/hotels/{hotelId}/room-categories/{categoryId}/images', [HotelRoomCategoryAdminController::class, 'storeImages'])->whereNumber('hotelId')->whereNumber('categoryId')->name('inventory.room-categories.images.store');
    Route::delete('/inventory/hotels/{hotelId}/room-categories/{categoryId}/images/{imageId}', [HotelRoomCategoryAdminController::class, 'destroyImage'])->whereNumber('hotelId')->whereNumber('categoryId')->whereNumber('imageId')->name('inventory.room-categories.images.destroy');
    Route::post('/inventory/hotels/{hotelId}/rate-sheets', [HotelRateSheetController::class, 'preview'])->whereNumber('hotelId')->middleware('throttle:20,1')->name('inventory.rate-sheets.preview');
    Route::get('/inventory/hotels/{hotelId}/rate-sheets/template', [HotelRateSheetController::class, 'template'])->whereNumber('hotelId')->name('inventory.rate-sheets.template');
    Route::get('/inventory/hotels/{hotelId}/rate-sheets/{token}', [HotelRateSheetController::class, 'review'])->whereNumber('hotelId')->where('token', '[A-Za-z0-9]{32}')->name('inventory.rate-sheets.review');
    Route::post('/inventory/hotels/{hotelId}/rate-sheets/{token}/confirm', [HotelRateSheetController::class, 'confirm'])->whereNumber('hotelId')->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:20,1')->name('inventory.rate-sheets.confirm');
    Route::put('/inventory/hotels/{hotelId}/profit-markups', [ManagedInventoryController::class, 'saveProfitMarkups'])->whereNumber('hotelId')->name('inventory.profit-markups.update');
    Route::post('/inventory/hotels/{hotelId}/rates', [ManagedInventoryController::class, 'storeRate'])->whereNumber('hotelId')->name('inventory.rates.store');
    Route::post('/inventory/hotel-contracts', [ManagedInventoryController::class, 'storeContract'])->name('inventory.contracts.store');
    Route::put('/inventory/hotel-contracts/{contractId}', [ManagedInventoryController::class, 'updateContract'])->whereNumber('contractId')->name('inventory.contracts.update');
    Route::put('/inventory/hotels/{hotelId}/rates/{rateId}', [ManagedInventoryController::class, 'updateRate'])->whereNumber('hotelId')->whereNumber('rateId')->name('inventory.rates.update');
    Route::get('/bookings', [AdminBookingController::class, 'index'])->name('bookings.index');
    Route::post('/bookings/{module}/{reference}/confirm-accommodation-availability', [AdminBookingController::class, 'confirmAccommodationAvailability'])
        ->where(['module' => 'hotels', 'reference' => '[A-Za-z0-9._-]{1,17}'])
        ->middleware('throttle:5,1')
        ->name('bookings.confirm-accommodation-availability');
    Route::post('/bookings/{module}/{reference}/mark-accommodation-paid', [AdminBookingController::class, 'markHotelBookingPaid'])
        ->where(['module' => 'hotels', 'reference' => '[A-Za-z0-9._-]{1,17}'])
        ->middleware('throttle:5,1')
        ->name('bookings.mark-accommodation-paid');
    Route::post('/bookings/{module}/{reference}/send-accommodation-invoice', [AdminBookingController::class, 'sendAccommodationInvoice'])
        ->where(['module' => 'hotels', 'reference' => '[A-Za-z0-9._-]{1,17}'])
        ->middleware('throttle:5,1')
        ->name('bookings.send-accommodation-invoice');
    Route::get('/bookings/{module}/{reference}', [AdminBookingController::class, 'show'])
        ->where(['module' => 'flights|hotels|tours|cars', 'reference' => '[A-Za-z0-9._-]{1,17}'])
        ->name('bookings.show');
    Route::post('/bookings/{module}/{reference}/retry-supplier', [AdminBookingController::class, 'retrySupplier'])
        ->where(['module' => 'flights|hotels|tours|cars', 'reference' => '[A-Za-z0-9._-]{1,17}'])
        ->middleware('throttle:5,1')
        ->name('bookings.retry-supplier');
    Route::post('/bookings/{module}/{reference}/resolve-cancellation', [AdminBookingController::class, 'resolveCancellation'])
        ->where(['module' => 'flights|hotels|tours|cars', 'reference' => '[A-Za-z0-9._-]{1,17}'])
        ->middleware('throttle:5,1')
        ->name('bookings.resolve-cancellation');
    Route::post('/bookings/{module}/{reference}/refund-cancellation', [AdminBookingController::class, 'refundCancellation'])
        ->where(['module' => 'flights|hotels|tours|cars', 'reference' => '[A-Za-z0-9._-]{1,17}'])
        ->middleware('throttle:3,1')
        ->name('bookings.refund-cancellation');
    Route::post('/bookings/{module}/{reference}/reconcile-supplier', SupplierReconciliationController::class)
        ->where(['module' => 'flights|hotels|tours|cars', 'reference' => '[A-Za-z0-9._-]{1,17}'])
        ->middleware('throttle:5,1')
        ->name('bookings.reconcile-supplier');
});

Route::middleware('throttle:10,1')->group(function (): void {
    Route::post('/bookings/hotel-room-categories', [CustomerBookingController::class, 'storeRoomCategory'])->name('customer.bookings.room-categories.store');
    Route::post('/quotes/managed-hotels', [CustomerBookingController::class, 'quoteManagedHotel'])

        ->name('customer.quotes.managed-hotels');
    Route::post('/quotes/hotels', [CustomerBookingController::class, 'quoteHotel'])

        ->name('customer.quotes.hotels');
    Route::post('/quotes/flights', [CustomerBookingController::class, 'quoteFlight'])

        ->name('customer.quotes.flights');
    Route::post('/quotes/tours', [CustomerBookingController::class, 'quoteTour'])

        ->name('customer.quotes.tours');
    Route::post('/quotes/cars', [CustomerBookingController::class, 'quoteCar'])

        ->name('customer.quotes.cars');
    Route::post('/bookings/{module}/{reference}/pay/stripe', StripeModuleCheckoutController::class)
        ->where(['module' => 'flights|tours|cars', 'reference' => '[A-Za-z0-9._-]{1,17}'])

        ->name('customer.bookings.modules.pay.stripe');
    Route::post('/bookings/hotels/{reference}/pay/stripe', StripeHotelCheckoutController::class)
        ->where(['reference' => '[A-Za-z0-9._-]{1,17}'])

        ->name('customer.bookings.hotels.pay.stripe');
    Route::post('/bookings/{module}/{reference}/request-cancellation', [CustomerBookingController::class, 'requestCancellation'])
        ->where(['module' => 'flights|hotels|tours|cars', 'reference' => '[A-Za-z0-9._-]{1,17}'])

        ->name('customer.bookings.request-cancellation');
    Route::post('/bookings/{module}', [CustomerBookingController::class, 'store'])
        ->where(['module' => 'flights|hotels|tours|cars'])

        ->name('customer.bookings.store');
    Route::get('/bookings/{module}/{reference}', [CustomerBookingController::class, 'show'])
        ->where(['module' => 'flights|hotels|tours|cars', 'reference' => '[A-Za-z0-9._-]{1,17}'])
        ->name('customer.bookings.show');
    Route::get('/bookings/{module}/{reference}/invoice', [CustomerBookingController::class, 'invoice'])
        ->where(['module' => 'flights|hotels|tours|cars', 'reference' => '[A-Za-z0-9._-]{1,17}'])
        ->name('customer.bookings.invoice');

});

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', [CustomerAccountController::class, 'dashboard'])->name('customer.dashboard');
    Route::get('/profile', [CustomerAccountController::class, 'profile'])->name('customer.profile');
    Route::put('/profile', [CustomerAccountController::class, 'updateProfile'])->name('customer.profile.update');
    Route::get('/bookings', [CustomerAccountController::class, 'bookings'])->name('customer.bookings');
    Route::get('/wallet', [CustomerAccountController::class, 'wallet'])->name('customer.wallet');
    Route::post('/logout', [CustomerAccountController::class, 'logout'])->name('customer.logout');
    Route::get('/logout', [CustomerAccountController::class, 'logout']);
});