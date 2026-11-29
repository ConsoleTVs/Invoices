<?php

declare(strict_types=1);

namespace ConsoleTVs\Invoices\Tests;

use ConsoleTVs\Invoices\InvoicesServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Base test case: boots a Testbench application with the package provider.
 */
abstract class TestCase extends Orchestra
{
    /**
     * @param  \Illuminate\Foundation\Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [InvoicesServiceProvider::class];
    }
}
