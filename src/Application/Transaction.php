<?php

declare(strict_types=1);

namespace App\Application;

interface Transaction
{
    /**
     * Commits when the callback returns and rolls everything back when it throws.
     */
    public function run(callable $callback): void;
}
