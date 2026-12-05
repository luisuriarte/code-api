<?php

namespace Modules\OrigenSaludSso\Providers;

use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Modules\OrigenSaludSso\Http\Middleware\OrigenSsoCustomerAuth;

class OrigenSaludSsoServiceProvider extends ServiceProvider
{
    public function boot(Router $router)
    {
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        $router->aliasMiddleware('origensso.auth', OrigenSsoCustomerAuth::class);

        // Grupo equivalente a "web" pero sin VerifyCsrfToken. El callback recibe
        // un POST cross-site desde Origen Salud y no puede obtener el token CSRF
        // de FreeScout; la autenticidad se valida servidor-a-servidor (HMAC) y el
        // ticket es aleatorio, de un solo uso y con TTL <= 60 s.
        $router->middlewareGroup('origensso.web', [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\HttpsRedirect::class,
            \App\Http\Middleware\CheckBrowser::class,
            \App\Http\Middleware\Localize::class,
            \App\Http\Middleware\FrameGuard::class,
            \App\Http\Middleware\CustomHandle::class,
            \App\Http\Middleware\ContentSecurityPolicy::class,
        ]);
    }

    public function register()
    {
        //
    }

    protected function registerConfig()
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('origensaludsso.php'),
        ], 'config');

        $this->mergeConfigFrom(
            __DIR__ . '/../Config/config.php',
            'origensaludsso'
        );
    }

    protected function registerViews()
    {
        $viewPath = resource_path('views/modules/origensaludsso');
        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/origensaludsso';
        }, \Config::get('view.paths')), [$sourcePath]), 'origensaludsso');
    }
}
