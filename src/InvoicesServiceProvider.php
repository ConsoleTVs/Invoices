<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices;

use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Support\ServiceProvider;

/**
 * Registers the config, the views, the translations, the PDF renderer and the
 * invoice factory.
 *
 * Publish tags: `invoices-config`, `invoices-views`, `invoices-translations`,
 * and `invoices` for all three (kept from 1.x).
 *
 * Example:
 *
 *     php artisan vendor:publish --tag=invoices-config
 */
class InvoicesServiceProvider extends ServiceProvider
{
    /**
     * Merge the config and bind the renderer and the factory.
     *
     * Both are `bind`s, not singletons, so they read the config at the moment
     * they are resolved and tests can change it freely.
     */
    #[\Override]
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/invoices.php', 'invoices');

        $this->app->bind(PdfRenderer::class, function ($app): PdfRenderer {
            $config = $app->make('config');
            $hosts = $config->get('invoices.pdf.allowed_remote_hosts');
            $chroot = $config->get('invoices.pdf.chroot') ?? [public_path(), storage_path('app')];

            return new PdfRenderer(
                $app->make(ViewFactory::class),
                (bool) $config->get('invoices.pdf.remote_enabled', true),
                $hosts === null ? null : array_values((array) $hosts),
                array_values((array) $chroot),
            );
        });

        $this->app->bind(InvoiceFactory::class);
    }

    /** Load the views and translations (`invoices::invoice.*`) and declare what can be published. */
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'invoices');
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'invoices');

        if (!$this->app->runningInConsole()) {
            return;
        }

        $config = [__DIR__.'/../config/invoices.php' => config_path('invoices.php')];
        $views = [__DIR__.'/../resources/views' => resource_path('views/vendor/invoices')];

        $translations = [__DIR__.'/../lang' => lang_path('vendor/invoices')];

        $this->publishes($config, 'invoices-config');
        $this->publishes($views, 'invoices-views');
        $this->publishes($translations, 'invoices-translations');
        $this->publishes($config + $views + $translations, 'invoices');
    }
}
