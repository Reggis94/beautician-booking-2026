<?php

namespace App\Tests;

/**
 * The configured or reached database is not the approved local test database: tests fail instead of being
 * skipped, and no data is changed.
 */
final class UnsafeTestDatabaseException extends \RuntimeException
{
}
