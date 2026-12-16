<?php

namespace App\Providers;

use App\Models\Admin;
use App\Models\Order;
use App\Models\WhatsAppSettings;
use App\Services\Messaging\DisabledGateway;
use App\Services\Messaging\ErrorClassifier;
use App\Services\Messaging\Gateway;
use App\Services\Messaging\WhatsAppClient;
use App\Services\Messaging\WhatsAppCloudGateway;
use App\Support\ShopInfo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Read once per request; App\Models\Setting forgets it on save.
        $this->app->scoped(ShopInfo::class);

        // WhatsApp: the real Cloud API only while the integration is connected,
        // checked and switched on; otherwise a gateway that never sends.
        // Resolved fresh every time, so a change in the panel applies at once.
        $this->app->bind(Gateway::class, function ($app) {
            $settings = WhatsAppSettings::current();

            return $settings->isReady()
                ? new WhatsAppCloudGateway(new WhatsAppClient($settings), $app->make(ErrorClassifier::class))
                : new DisabledGateway();
        });

        $this->app->bind(WhatsAppClient::class, fn () => new WhatsAppClient(WhatsAppSettings::current()));
    }

    public function boot(): void
    {
        if (request()->header('x-forwarded-proto') === 'https') {
            URL::forceScheme('https');
        }

        $this->registerPermissions();

        // Every storefront view gets the shop details (contact, delivery terms).
        View::composer('store.*', function ($view) {
            $view->with('shop', $this->app->make(ShopInfo::class));
        });

        // The number next to "Sifarişlər" in the admin sidebar.
        View::composer('admin.partials.sidebar', function ($view) {
            $admin = auth('admin')->user();

            $view->with(
                'pendingOrdersCount',
                $admin instanceof Admin && $admin->can('view_orders')
                    ? Order::query()->where('status', 'pending')->count()
                    : 0
            );
        });
    }

    /**
     * One Gate per permission in config/permissions.php. An active owner
     * passes every check; everyone else gets exactly their role's list.
     */
    private function registerPermissions(): void
    {
        Gate::before(function ($user) {
            if ($user instanceof Admin && $user->is_active && $user->isOwner()) {
                return true;
            }

            return null;
        });

        foreach (config('permissions.permissions', []) as $permission) {
            Gate::define(
                $permission,
                fn ($user) => $user instanceof Admin && $user->hasPermission($permission)
            );
        }
    }
}
