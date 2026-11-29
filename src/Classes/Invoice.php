<?php

declare(strict_types=1);

/*
 * Backward compatibility for 1.x: `ConsoleTVs\Invoices\Classes\Invoice` is now
 * `ConsoleTVs\Invoices\Invoice`. Composer autoloads this file the first time the
 * old name is used, and it makes the old name an alias of the new class.
 *
 * Only the class name is kept: the 1.x snake_case methods are gone, see UPGRADE.md.
 *
 * @deprecated Use \ConsoleTVs\Invoices\Invoice. This alias will be removed in 3.0.
 */
class_alias(\ConsoleTVs\Invoices\Invoice::class, 'ConsoleTVs\Invoices\Classes\Invoice');
