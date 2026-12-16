<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

use App\Http\Controllers\StoreController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\Crm\CustomerConsentController;
use App\Http\Controllers\Admin\Crm\CustomerController;
use App\Http\Controllers\Admin\Crm\CustomerEventController;
use App\Http\Controllers\Admin\Crm\CustomerNoteController;
use App\Http\Controllers\Admin\Crm\UpcomingEventsController;
use App\Http\Controllers\Admin\Campaigns\CampaignController;
use App\Http\Controllers\Admin\Campaigns\CampaignCustomerController;
use App\Http\Controllers\Admin\Campaigns\CampaignRunController;
use App\Http\Controllers\Admin\Campaigns\HolidayController;
use App\Http\Controllers\Admin\Campaigns\HolidayDateController;
use App\Http\Controllers\Admin\Messaging\ReminderRuleController;
use App\Http\Controllers\Admin\Messaging\TemplateController;
use App\Http\Controllers\Admin\Messaging\WhatsAppSettingsController;
use App\Http\Middleware\EnsureAdminIsActive;

/*
 | Storefront. The cart is kept in the visitor's browser; checkout posts to
 | POST /api/orders (routes/api.php).
 */
Route::get('/', [StoreController::class, 'home'])->name('home');
Route::get('/shop', [StoreController::class, 'shop'])->name('shop');
Route::get('/shop/{product:slug}', [StoreController::class, 'product'])->name('product');
Route::get('/cart', [StoreController::class, 'cart'])->name('cart');
Route::get('/sitemap.xml', [StoreController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [StoreController::class, 'robots'])->name('robots');

Route::prefix('admin')
    ->name('admin.')
    ->group(function () {

        Route::middleware('guest:admin')->group(function () {

            Route::get('/login', [AuthController::class, 'showLogin'])
                ->name('login');

            // Per-IP backstop on top of the per-email lockout in
            // AuthController (blocks one IP cycling through many emails).
            Route::post('/login', [AuthController::class, 'login'])
                ->middleware('throttle:10,1,admin-login')
                ->name('login.post');

        });

        /*
         | Every route below needs a signed-in, active admin. What each role
         | may do is decided by the `can:` permission checks (config/permissions.php),
         | not by which buttons the page shows.
         */
        Route::middleware(['auth:admin', EnsureAdminIsActive::class])->group(function () {

            Route::get('/dashboard', [DashboardController::class, 'index'])
                ->name('dashboard');

            // Orders: fixed paths such as /orders/stats come before /orders/{order}.
            Route::get('/orders/stats', [OrderController::class, 'stats'])
                ->middleware('can:view_orders')
                ->name('orders.stats');
            Route::patch('/orders/{order}/status', [OrderController::class, 'changeStatus'])
                ->middleware('can:manage_orders')
                ->name('orders.status');
            Route::resource('orders', OrderController::class)
                ->only(['update', 'destroy'])
                ->middleware('can:manage_orders');
            Route::resource('orders', OrderController::class)
                ->only(['index', 'show'])
                ->middleware('can:view_orders');

            // Catalogue: every admin can see it, changing it needs manage_products.
            // The create/edit routes are registered first so that
            // /categories/create is never read as a category id.
            Route::resource('categories', CategoryController::class)
                ->only(['create', 'store', 'edit', 'update', 'destroy'])
                ->middleware('can:manage_products');
            Route::resource('categories', CategoryController::class)
                ->only(['index']);
            Route::resource('products', ProductController::class)
                ->only(['store', 'update', 'destroy'])
                ->middleware('can:manage_products');
            Route::resource('products', ProductController::class)
                ->only(['index']);

            // CRM. Fixed paths (/customers/create) come before /customers/{customer}.
            Route::middleware('can:view_customers')->group(function () {

                Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');

                Route::middleware('can:edit_customers')->group(function () {
                    Route::get('/customers/create', [CustomerController::class, 'create'])->name('customers.create');
                    Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
                    Route::get('/customers/{customer}/edit', [CustomerController::class, 'edit'])->name('customers.edit');
                    Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
                    Route::post('/customers/{customer}/notes', [CustomerNoteController::class, 'store'])->name('customers.notes.store');
                    Route::delete('/customers/{customer}/notes/{note}', [CustomerNoteController::class, 'destroy'])
                        ->scopeBindings()->name('customers.notes.destroy');
                    Route::post('/customers/{customer}/consents', [CustomerConsentController::class, 'update'])->name('customers.consents.update');
                });

                Route::middleware('can:manage_events')->scopeBindings()->group(function () {
                    Route::get('/customers/{customer}/events/create', [CustomerEventController::class, 'create'])->name('customers.events.create');
                    Route::post('/customers/{customer}/events', [CustomerEventController::class, 'store'])->name('customers.events.store');
                    Route::get('/customers/{customer}/events/{event}/edit', [CustomerEventController::class, 'edit'])->name('customers.events.edit');
                    Route::put('/customers/{customer}/events/{event}', [CustomerEventController::class, 'update'])->name('customers.events.update');
                    Route::post('/customers/{customer}/events/{event}/archive', [CustomerEventController::class, 'archive'])->name('customers.events.archive');
                    Route::post('/customers/{customer}/events/{event}/restore', [CustomerEventController::class, 'restore'])->name('customers.events.restore');
                    Route::post('/customers/{customer}/events/{event}/verify', [CustomerEventController::class, 'verify'])->name('customers.events.verify');
                });

                Route::get('/customers/{customer}', [CustomerController::class, 'show'])->name('customers.show');

                Route::get('/events', [UpcomingEventsController::class, 'index'])->name('events.index');
            });

            Route::middleware('can:manage_settings')->group(function () {
                Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
                Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');

                // WhatsApp Cloud API connection.
                Route::get('/whatsapp', [WhatsAppSettingsController::class, 'edit'])->name('whatsapp.edit');
                Route::put('/whatsapp', [WhatsAppSettingsController::class, 'update'])->name('whatsapp.update');
                Route::post('/whatsapp/check', [WhatsAppSettingsController::class, 'check'])->name('whatsapp.check');
                Route::post('/whatsapp/toggle', [WhatsAppSettingsController::class, 'toggle'])->name('whatsapp.toggle');
                Route::post('/whatsapp/verify-token', [WhatsAppSettingsController::class, 'verifyToken'])->name('whatsapp.verify-token');
                Route::post('/whatsapp/test', [WhatsAppSettingsController::class, 'test'])->name('whatsapp.test');
                Route::post('/whatsapp/disconnect', [WhatsAppSettingsController::class, 'disconnect'])->name('whatsapp.disconnect');
            });

            // WhatsApp message templates (reviewed by Meta).
            Route::middleware('can:manage_templates')->group(function () {
                Route::post('/templates/sync', [TemplateController::class, 'sync'])->name('templates.sync');
                Route::post('/templates/{template}/submit', [TemplateController::class, 'submit'])->name('templates.submit');
                Route::resource('templates', TemplateController::class)->except(['show']);
            });

            // Personal-day reminder rules.
            Route::middleware('can:manage_reminder_rules')->group(function () {
                Route::get('/reminders', [ReminderRuleController::class, 'index'])->name('reminders.index');
                Route::get('/reminders/create', [ReminderRuleController::class, 'create'])->name('reminders.create');
                Route::post('/reminders', [ReminderRuleController::class, 'store'])->name('reminders.store');
                Route::get('/reminders/{rule}/edit', [ReminderRuleController::class, 'edit'])->name('reminders.edit');
                Route::put('/reminders/{rule}', [ReminderRuleController::class, 'update'])->name('reminders.update');
                Route::delete('/reminders/{rule}', [ReminderRuleController::class, 'destroy'])->name('reminders.destroy');
            });

            /*
             | Holiday campaigns. manage_campaigns (manager and up) prepares
             | campaigns and holidays; switching a campaign on or off, its runs
             | and test messages need send_campaigns (administrator and owner).
             */
            Route::middleware('can:manage_campaigns')->group(function () {
                Route::get('/campaigns', [CampaignController::class, 'index'])->name('campaigns.index');
                Route::get('/campaigns/create', [CampaignController::class, 'create'])->name('campaigns.create');
                Route::post('/campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
                Route::get('/campaigns/{campaign}/edit', [CampaignController::class, 'edit'])->name('campaigns.edit');
                Route::put('/campaigns/{campaign}', [CampaignController::class, 'update'])->name('campaigns.update');
                Route::get('/campaigns/{campaign}/customers', [CampaignCustomerController::class, 'index'])->name('campaigns.customers.index');
                Route::post('/campaigns/{campaign}/customers', [CampaignCustomerController::class, 'store'])->name('campaigns.customers.store');
                Route::delete('/campaigns/{campaign}/customers/{customer}', [CampaignCustomerController::class, 'destroy'])->name('campaigns.customers.destroy');

                Route::middleware('can:send_campaigns')->group(function () {
                    Route::post('/campaigns/{campaign}/activate', [CampaignController::class, 'activate'])->name('campaigns.activate');
                    Route::post('/campaigns/{campaign}/deactivate', [CampaignController::class, 'deactivate'])->name('campaigns.deactivate');
                    Route::post('/campaigns/{campaign}/test', [CampaignController::class, 'test'])->name('campaigns.test');
                    Route::delete('/campaigns/{campaign}', [CampaignController::class, 'destroy'])->name('campaigns.destroy');
                    Route::post('/campaigns/{campaign}/runs/{run}/pause', [CampaignRunController::class, 'pause'])->scopeBindings()->name('campaigns.runs.pause');
                    Route::post('/campaigns/{campaign}/runs/{run}/resume', [CampaignRunController::class, 'resume'])->scopeBindings()->name('campaigns.runs.resume');
                    Route::post('/campaigns/{campaign}/runs/{run}/cancel', [CampaignRunController::class, 'cancel'])->scopeBindings()->name('campaigns.runs.cancel');
                });

                // Archived campaigns stay viewable as history.
                Route::get('/campaigns/{campaign}', [CampaignController::class, 'show'])->withTrashed()->name('campaigns.show');
                Route::get('/campaigns/{campaign}/runs/{run}', [CampaignRunController::class, 'show'])->withTrashed()->scopeBindings()->name('campaigns.runs.show');

                Route::get('/holidays', [HolidayController::class, 'index'])->name('holidays.index');
                Route::get('/holidays/create', [HolidayController::class, 'create'])->name('holidays.create');
                Route::post('/holidays', [HolidayController::class, 'store'])->name('holidays.store');
                Route::post('/holidays/suggestions/{key}', [HolidayController::class, 'addSuggestion'])->where('key', '[a-z0-9_]+')->name('holidays.suggestions.store');
                Route::get('/holidays/{holiday}/edit', [HolidayController::class, 'edit'])->name('holidays.edit');
                Route::put('/holidays/{holiday}', [HolidayController::class, 'update'])->name('holidays.update');
                Route::delete('/holidays/{holiday}', [HolidayController::class, 'destroy'])->name('holidays.destroy');
                Route::post('/holidays/{holiday}/dates', [HolidayDateController::class, 'store'])->name('holidays.dates.store');
                Route::delete('/holidays/{holiday}/dates/{date}', [HolidayDateController::class, 'destroy'])->scopeBindings()->name('holidays.dates.destroy');
            });

            Route::post('/logout', [AuthController::class, 'logout'])
                ->name('logout');

        });

    });

/*
 | Serves files from the 'public' disk when public/storage is not a working
 | symlink. When the symlink IS in place the web server returns the file
 | directly and this route is never reached, so nothing changes for a
 | correctly configured install.
 */
Route::get('/storage/{path}', function (string $path) {

    if (str_contains($path, '..')) {
        abort(404);
    }

    abort_unless(Storage::disk('public')->exists($path), 404);

    return response()->file(Storage::disk('public')->path($path));

})->where('path', '.*')->name('storage-fallback');
