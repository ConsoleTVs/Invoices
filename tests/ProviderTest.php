<?php

declare(strict_types=1);

// Covers the service provider: container bindings, facade, 1.x class alias and publish tags.

use ConsoleTVs\Invoices\Facades\Invoice as InvoiceFacade;
use ConsoleTVs\Invoices\Invoice;
use ConsoleTVs\Invoices\InvoiceFactory;
use ConsoleTVs\Invoices\InvoicesServiceProvider;
use ConsoleTVs\Invoices\PdfRenderer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;

it('resolves the renderer and the factory from the container', function () {
    expect(app(PdfRenderer::class))->toBeInstanceOf(PdfRenderer::class)
        ->and(app(InvoiceFactory::class)->make('Quote'))->toBeInstanceOf(Invoice::class)
        ->and(app(InvoiceFactory::class)->make('Quote')->name)->toBe('Quote');
});

it('makes invoices through the facade', function () {
    $invoice = InvoiceFacade::make('Receipt')->addItem('A', 2);

    expect($invoice)->toBeInstanceOf(Invoice::class)
        ->and($invoice->name)->toBe('Receipt')
        ->and($invoice->total())->toBe('2.00')
        ->and($invoice->output())->toStartWith('%PDF');
});

it('registers the Invoice alias through package discovery', function () {
    $composer = json_decode((string) file_get_contents(__DIR__.'/../composer.json'), true);

    expect($composer['extra']['laravel']['aliases']['Invoice'])->toBe(InvoiceFacade::class)
        ->and($composer['extra']['laravel']['providers'])->toBe([InvoicesServiceProvider::class]);
});

it('keeps the 1.x class name working as a deprecated alias', function () {
    $legacy = ConsoleTVs\Invoices\Classes\Invoice::make()->addItem('A', 1, 2, 'x');

    expect($legacy)->toBeInstanceOf(Invoice::class)
        ->and($legacy::class)->toBe(Invoice::class)
        ->and($legacy->total())->toBe('2.00');
});

it('merges the config and loads the views', function () {
    expect(config('invoices.currency'))->toBe('EUR')
        ->and(view()->exists('invoices::default'))->toBeTrue();
});

it('publishes config and views under separate and legacy tags', function () {
    $paths = fn (string $tag): array => ServiceProvider::pathsToPublish(InvoicesServiceProvider::class, $tag);

    expect(array_values($paths('invoices-config')))->toBe([config_path('invoices.php')])
        ->and(array_values($paths('invoices-views')))->toBe([resource_path('views/vendor/invoices')])
        ->and(array_values($paths('invoices')))->toContain(config_path('invoices.php'), resource_path('views/vendor/invoices'))
        ->and(array_keys($paths('invoices-config'))[0])->toEndWith('config/invoices.php');

    expect(Artisan::all())->toHaveKey('vendor:publish');
});
