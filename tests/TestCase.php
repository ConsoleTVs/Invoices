<?php

namespace ConsoleTVs\Invoices\Tests;

use ConsoleTVs\Invoices\InvoicesServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Base test case: boots a Testbench application with the package provider.
 */
abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [InvoicesServiceProvider::class];
    }
}
