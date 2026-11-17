<?php

namespace App\Providers;

use App\Composers\AdminSidebarLayout;
use App\Filesystem\AwsS3V3Adapter;
use App\Pagination\LengthAwarePaginator;
use App\Routing\RouteCollection;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        /*
         * Route names registered more than once resolve to the last registered
         * route, as on Laravel 8-11 (App\Routing\RouteCollection). Routes that are
         * already registered at this point are carried over.
         */
        $router = $this->app['router'];
        $routes = new RouteCollection();
        foreach ($router->getRoutes() as $route) {
            $routes->add($route);
        }
        $router->setRoutes($routes);

        /*
         * Paginated JSON without the "page" key that Laravel 12 adds to each entry
         * of "links" (App\Pagination\LengthAwarePaginator).
         */
        $this->app->bind(\Illuminate\Pagination\LengthAwarePaginator::class, LengthAwarePaginator::class);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        /*
         * Local disks cannot create temporary URLs (S3 can). Views call
         * Storage::temporaryUrl() for documents, so on a local disk fall back
         * to the disk's regular url(). Only disks with the "local" driver are
         * affected; s3 disks get no callback (they sign real temporary URLs).
         */
        Storage::extend('local', function ($app, array $config) {
            $disk = $app['filesystem']->createLocalDriver($config);
            $disk->buildTemporaryUrlsUsing(function ($path) use ($disk) {
                return $disk->url($path);
            });

            return $disk;
        });

        /*
         * The s3 driver as Laravel creates it, wrapped in App\Filesystem\AwsS3V3Adapter
         * so that url(null) (folders) returns the disk's base URL as on Laravel 8
         * instead of throwing a TypeError.
         */
        Storage::extend('s3', function ($app, array $config) {
            $disk = $app['filesystem']->createS3Driver($config);

            return new AwsS3V3Adapter($disk->getDriver(), $disk->getAdapter(), $disk->getConfig(), $disk->getClient());
        });

        /*
         * Laravel 12 adds a Blade @context directive. The JSON-LD partials write the
         * literal schema.org key "@context"; keep it as text, as on Laravel 8-11.
         * Custom directives take precedence over Blade's built-in ones.
         */
        Blade::directive('context', function ($expression) {
            return '@context'.($expression === null || $expression === '' ? '' : '('.$expression.')');
        });

        /*
         * Order and group headings of the admin sidebar (App\Composers\AdminSidebarLayout).
         * Registered once every provider has booted, so it runs after all module
         * sidebar composers, including Pages (registered after the App providers).
         */
        $this->app->booted(function () {
            View::composer('core::admin._sidebar', AdminSidebarLayout::class);
        });
    }
}
