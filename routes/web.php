<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admin\{
    AdminAuthController,
    AdminDashboardController,
    AdminBookingController,
	AdminPriestBookingController,
    AdminPoojaCatalogController,
	AdminPoojaCategoryController,
	AdminGodController,
	AdminPoojaAvailabilityController,
	AdminPoojaAddonController,
    AdminOrderController,
    AdminProductController,
    AdminProductImportController,
    AdminProductCategoryController,
    AdminPujariVerificationController,
    AdminPoojaRequestController,
    AdminPriestPoojaController,
	AdminPujariAvailabilityController,
    //AdminTempleController,
    AdminAstrologyController,
    AdminDigitalPoojaController,
    AdminSettlementController,
    AdminSupportController,
    AdminCmsController,
	AdminDonationController,
	AdminTaxController,
	AdminReviewController,
	AdminDonationTypeController,
	AdminStoreSettingsController,
	AdminHoroscopeController,
	AdminZodiacSignController,
	AdminAstrologyPageController,
	AdminPriestsPageController,
	AdminPriestPageController,
	AdminPriestUpdateController,
	AdminVisitorStatsController,
	AdminSearchController,
	AdminAccountController,
	AdminPaymentController,
	AdminCustomerController,
	AdminEnquiryController,
	AdminNewsletterController,
	AdminContactDetailsController,
	AdminGoogleMeetController
};


/*
|--------------------------------------------------------------------------
| Admin Portal Authentication Routes
|--------------------------------------------------------------------------
*/

Route::get('/login', [AdminAuthController::class, 'showLoginForm'])
    ->name('admin.login');

Route::post('/login', [AdminAuthController::class, 'login'])
    ->middleware('throttle:20,1,admin-login')
    ->name('admin.login.submit');

Route::post('/logout', [AdminAuthController::class, 'logout'])
    ->name('admin.logout');

// Redirect root of admin app
Route::get('/', function () {
    return redirect()->route('admin.dashboard');
});


/*
|--------------------------------------------------------------------------
| Protected Administration Routes
|--------------------------------------------------------------------------
*/
Route::middleware(['web', 'admin'])->prefix('admin')->name('admin.')->group(function () {
	
	// Donations Management
	Route::resource('donations', AdminDonationController::class)
	->only(['index', 'show']);
	
	// Tax Management
	Route::resource('taxes', AdminTaxController::class)
	->except(['show']);
	
	// Donation Types Management
    Route::resource('donation-types', AdminDonationTypeController::class)
        ->except(['show']);
		
	// Reviews & Ratings Management
	Route::resource('reviews', AdminReviewController::class)
	->only(['index', 'show']);
	
	Route::patch('reviews/{review}/approve', [AdminReviewController::class, 'approve'])
    ->name('reviews.approve');

	Route::patch('reviews/{review}/reject', [AdminReviewController::class, 'reject'])
    ->name('reviews.reject');
    
    // Dashboard
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/visitors', [AdminVisitorStatsController::class, 'show'])->name('dashboard.visitors');
    Route::get('/dashboard/visitors/online', [AdminVisitorStatsController::class, 'online'])->name('dashboard.visitors.online');

    // Search box of the top bar
    Route::get('/search', AdminSearchController::class)->middleware('throttle:120,1,admin-search')->name('search');

    // Signed-in administrator
    Route::get('account', [AdminAccountController::class, 'edit'])->name('account.edit');
    Route::put('account', [AdminAccountController::class, 'update'])->name('account.update');
    Route::put('account/password', [AdminAccountController::class, 'password'])->middleware('throttle:10,1,admin-password')->name('account.password');

    // Every customer payment in one list
    Route::get('payments', [AdminPaymentController::class, 'index'])->name('payments.index');
    Route::get('payments/export', [AdminPaymentController::class, 'export'])->name('payments.export');

    // Customers, contact page enquiries and newsletter sign-ups
    Route::get('customers', [AdminCustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/{customer}', [AdminCustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
    Route::resource('enquiries', AdminEnquiryController::class)->only(['index', 'show', 'update', 'destroy']);
    Route::get('newsletter', [AdminNewsletterController::class, 'index'])->name('newsletter.index');
    Route::get('newsletter/export', [AdminNewsletterController::class, 'export'])->name('newsletter.export');
    Route::delete('newsletter/{subscriber}', [AdminNewsletterController::class, 'destroy'])->name('newsletter.destroy');

    // Phone, email, hours and address shown on the website
    Route::get('contact-details', [AdminContactDetailsController::class, 'edit'])->name('contact-details.edit');
    Route::put('contact-details', [AdminContactDetailsController::class, 'update'])->name('contact-details.update');

    // Google account that makes the Google Meet links, and the link of one booking
    Route::controller(AdminGoogleMeetController::class)->group(function () {
        Route::get('google-meet', 'show')->middleware('cache.headers:no_store;private')->name('google-meet.show');
        Route::middleware('throttle:20,1,admin-google-meet')->group(function () {
            Route::post('google-meet/connect', 'connect')->name('google-meet.connect');
            Route::get('google-meet/callback', 'callback')->name('google-meet.callback');
            Route::delete('google-meet', 'disconnect')->name('google-meet.disconnect');
            Route::post('google-meet/test', 'test')->name('google-meet.test');
            Route::post('bookings/{booking}/meeting', 'poojaLink')->name('bookings.meeting');
            Route::post('priest-bookings/{priestBooking}/meeting', 'priestLink')->name('priest-bookings.meeting');
        });
    });

    // Pooja Bookings Management & Assignment
    Route::resource('bookings', AdminBookingController::class)->only(['index', 'show'])->middlewareFor('show', 'cache.headers:no_store;private');
    Route::post('bookings/{booking}/assign', [AdminBookingController::class, 'assignPujari'])->name('bookings.assign');
    Route::post('bookings/{booking}/status', [AdminBookingController::class, 'updateStatus'])->name('bookings.status');
	
	// Priest Bookings Management
	Route::resource('priest-bookings', AdminPriestBookingController::class)->only(['index', 'show'])->middlewareFor('show', 'cache.headers:no_store;private');
	Route::patch('priest-bookings/{priestBooking}/status', [AdminPriestBookingController::class, 'updateStatus'])->name('priest-bookings.status');

	// Bookings cancelled by customers from their website account, and their refunds
	Route::get('cancellations', [\App\Http\Controllers\Admin\AdminCancellationController::class, 'index'])->name('cancellations.index');
	Route::patch('cancellations/{cancellation}/refunded', [\App\Http\Controllers\Admin\AdminCancellationController::class, 'markRefunded'])->name('cancellations.refunded');
   
	// Pooja Catalog Management
    Route::patch('poojas/{pooja}/restore', [AdminPoojaCatalogController::class, 'restore'])->whereNumber('pooja')->name('poojas.restore');
    // Poojas asked for by priests, and matching the poojas priests typed before the list existed
    Route::patch('poojas/{pooja}/reject', [AdminPoojaRequestController::class, 'reject'])->name('poojas.reject');
    Route::patch('poojas/{pooja}/use-existing', [AdminPoojaRequestController::class, 'useExisting'])->name('poojas.use-existing');
    Route::get('priest-poojas', [AdminPriestPoojaController::class, 'index'])->name('priest-poojas.index');
    Route::post('priest-poojas/link', [AdminPriestPoojaController::class, 'link'])->name('priest-poojas.link');
    Route::post('priest-poojas/archive', [AdminPriestPoojaController::class, 'archive'])->name('priest-poojas.archive');
    Route::resource('poojas', AdminPoojaCatalogController::class)->except('show');
	Route::resource('pooja-categories',AdminPoojaCategoryController::class)->except(['show']);
	// Pooja Deity Management
	Route::resource('gods', AdminGodController::class)->except(['show']);
    Route::patch('poojas/{pooja}/toggle-status', [AdminPoojaCatalogController::class, 'toggleStatus'])->name('poojas.toggle-status');
    Route::post('pooja-categories/quick-store', [AdminPoojaCatalogController::class, 'quickStoreCategory'])->name('pooja-categories.quick-store');
    Route::post('categories/quick-store', [AdminPoojaCatalogController::class, 'quickStoreCategory'])->name('categories.quickStore');
	
	Route::post('gods/quick-store', [AdminPoojaCatalogController::class, 'quickStoreGod'])->name('gods.quickStore');
	
	// Pooja Add-ons (extra sevas offered on the website booking page)
	Route::resource('pooja-addons', AdminPoojaAddonController::class)->except(['show'])->parameters(['pooja-addons' => 'addon']);
	Route::patch('pooja-addons/{addon}/toggle-status', [AdminPoojaAddonController::class, 'toggleStatus'])->name('pooja-addons.toggle-status');

	// Pooja Availability Management
	Route::get('pooja-availability', [AdminPoojaAvailabilityController::class, 'index'])->name('pooja-availability.index');

	Route::post('pooja-availability', [AdminPoojaAvailabilityController::class, 'store'])->name('pooja-availability.store');

	Route::get('pooja-availability/{schedule}/edit', [AdminPoojaAvailabilityController::class, 'edit'])
		->name('pooja-availability.edit');

	Route::put('pooja-availability/{schedule}', [AdminPoojaAvailabilityController::class, 'update'])
		->name('pooja-availability.update');

	Route::patch('pooja-availability/{schedule}/toggle-status', [AdminPoojaAvailabilityController::class, 'toggleStatus'])
		->name('pooja-availability.toggle-status');

	Route::delete('pooja-availability/{schedule}', [AdminPoojaAvailabilityController::class, 'destroy'])->name('pooja-availability.destroy');
	
	Route::get('pooja-availability/{schedule}/slots',[AdminPoojaAvailabilityController::class, 'slots'])->name('pooja-availability.slots');
	
	Route::patch('pooja-availability/{schedule}/slots/{slot}/block',[AdminPoojaAvailabilityController::class, 'blockSlot'])->name('pooja-availability.slots.block');

	Route::patch('pooja-availability/{schedule}/slots/{slot}/unblock',[AdminPoojaAvailabilityController::class, 'unblockSlot'])->name('pooja-availability.slots.unblock');

    // E-Commerce Orders & Fulfillment
    Route::resource('orders', AdminOrderController::class)->only(['index', 'show']);
    Route::post('orders/{order}/dispatch', [AdminOrderController::class, 'dispatch'])->name('orders.dispatch');
    Route::post('orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.status');
    Route::post('orders/{order}/mark-paid', [AdminOrderController::class, 'markCodPaid'])->name('orders.mark-paid');

    // Products & Inventory (bulk import routes come first so "import" is not read as a product ID)
    Route::get('products/import', [AdminProductImportController::class, 'show'])->name('products.import');
    Route::get('products/import/sample', [AdminProductImportController::class, 'template'])->name('products.import.template');
    Route::post('products/import', [AdminProductImportController::class, 'import'])->name('products.import.store');
    Route::patch('products/{product}/restore', [AdminProductController::class, 'restore'])->whereNumber('product')->name('products.restore');
    Route::delete('products/{product}/forever', [AdminProductController::class, 'forceDestroy'])->whereNumber('product')->name('products.force-destroy');
    Route::resource('products', AdminProductController::class)->except(['show']);
    Route::resource('product-categories', AdminProductCategoryController::class)->except(['show']);

    // Store settings & delivery pincodes
    Route::get('store-settings', [AdminStoreSettingsController::class, 'edit'])->name('store-settings.edit');
    Route::put('store-settings', [AdminStoreSettingsController::class, 'update'])->name('store-settings.update');
    Route::post('store-settings/pincodes', [AdminStoreSettingsController::class, 'storePincodes'])->name('store-settings.pincodes.store');
    Route::patch('store-settings/pincodes/{pincode}', [AdminStoreSettingsController::class, 'updatePincode'])->name('store-settings.pincodes.update');
    Route::delete('store-settings/pincodes/{pincode}', [AdminStoreSettingsController::class, 'destroyPincode'])->name('store-settings.pincodes.destroy');

    // Pujari Management (Full CRUD + Status Verification)
    Route::resource('verifications/pujaris', AdminPujariVerificationController::class)
        ->names('verifications.pujaris');

    Route::post('verifications/pujaris/{pujari}/verify', [AdminPujariVerificationController::class, 'updateVerification'])
        ->name('verifications.pujaris.update-status');

    // Short address of the priest's personal page on the website
    Route::put('verifications/pujaris/{pujari}/page', [AdminPriestPageController::class, 'update'])
        ->whereNumber('pujari')->name('verifications.pujaris.page.update');

    // Private link for a priest to edit their own details, and the decision on what they sent
    Route::controller(AdminPriestUpdateController::class)->prefix('verifications/pujaris/{pujari}/update-link')
        ->whereNumber('pujari')->name('verifications.pujaris.update-link.')->group(function () {
            Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
            Route::delete('/', 'destroy')->name('destroy');
            Route::post('decide', 'decide')->name('decide');
        });

    // Priests choose poojas and prices on their own page now; old links lead there
    Route::get('verifications/pujaris/{pujari}/services', fn (int $pujari) => redirect()->to(route('admin.verifications.pujaris.edit', $pujari) . '#poojas'))
        ->whereNumber('pujari')->name('verifications.pujaris.services.index');
	
	Route::get(
	'verifications/pujaris/{pujari}/availability',
	[AdminPujariAvailabilityController::class, 'index']
	)->name('verifications.pujaris.availability.index');
	
	// Priest Availability Management
	Route::post(
	'verifications/pujaris/{pujari}/availability',
	[AdminPujariAvailabilityController::class, 'store']
	)->name('verifications.pujaris.availability.store');

	Route::put(
	'verifications/pujaris/{pujari}/availability/{availability}',
	[AdminPujariAvailabilityController::class, 'update']
	)->name('verifications.pujaris.availability.update');

	Route::delete(
	'verifications/pujaris/{pujari}/availability/{availability}',
	[AdminPujariAvailabilityController::class, 'destroy']
	)->name('verifications.pujaris.availability.destroy');

    // Temples & Verification
    /*Route::resource('temples', AdminTempleController::class)->only(['index', 'show']);
    Route::post('temples/{temple}/verify', [AdminTempleController::class, 'verify'])->name('temples.verify');*/

    // Astrology page content (website /astrology)
    Route::get('horoscopes', [AdminHoroscopeController::class, 'index'])->name('horoscopes.index');
    Route::get('horoscopes/{date}/edit', [AdminHoroscopeController::class, 'edit'])
        ->where('date', '\d{4}-\d{2}-\d{2}')->name('horoscopes.edit');
    Route::put('horoscopes/{date}', [AdminHoroscopeController::class, 'update'])
        ->where('date', '\d{4}-\d{2}-\d{2}')->name('horoscopes.update');
    Route::delete('horoscopes/{date}', [AdminHoroscopeController::class, 'destroy'])
        ->where('date', '\d{4}-\d{2}-\d{2}')->name('horoscopes.destroy');
    Route::resource('zodiac-signs', AdminZodiacSignController::class)->only(['index', 'edit', 'update']);
    Route::get('astrology-page', [AdminAstrologyPageController::class, 'edit'])->name('astrology-page.edit');
    Route::put('astrology-page', [AdminAstrologyPageController::class, 'update'])->name('astrology-page.update');

    // Priests page texts and banner (website /priests)
    Route::get('priests-page', [AdminPriestsPageController::class, 'edit'])->name('priests-page.edit');
    Route::put('priests-page', [AdminPriestsPageController::class, 'update'])->name('priests-page.update');

    // Astrology Consultations
    Route::resource('astrology', AdminAstrologyController::class)->only(['index', 'show'])->parameters(['astrology' => 'booking']);
    Route::post('astrology/{booking}/status', [AdminAstrologyController::class, 'updateStatus'])->name('astrology.status');

    // Digital & Live Poojas
    Route::get('digital-poojas', [AdminDigitalPoojaController::class, 'index'])->name('digital-poojas.index');
    Route::get('digital-poojas/live/{livePooja}', [AdminDigitalPoojaController::class, 'showLivePooja'])->name('digital-poojas.live');
    Route::post('digital-poojas/live/{livePooja}', [AdminDigitalPoojaController::class, 'updateSession'])->name('digital-poojas.live.update');

    // Finance, Settlements & Payouts
    Route::get('settlements', [AdminSettlementController::class, 'index'])->name('settlements.index');
    Route::post('settlements/payout/{payout}', [AdminSettlementController::class, 'executePayout'])->name('settlements.payout');

    // Customer Support Desk
    Route::resource('support', AdminSupportController::class)->only(['index', 'show'])->parameters(['support' => 'ticket']);
    Route::post('support/options', [AdminSupportController::class, 'addOptions'])->name('support.options');
    Route::post('support/{ticket}/reply', [AdminSupportController::class, 'reply'])->name('support.reply');
    Route::get('support/attachments/{attachment}', [AdminSupportController::class, 'attachment'])->name('support.attachment');

    // CMS & Banners
    Route::get('cms/banners', [AdminCmsController::class, 'banners'])->name('cms.banners');
    Route::post('cms/banners', [AdminCmsController::class, 'storeBanner'])->name('cms.banners.store');
});