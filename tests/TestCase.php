<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use LogicException;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTraits(): array
    {
        $connection = $this->app['db']->connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new LogicException('Laravel tests must run against MySQL 8.4.');
        }

        $serverVersion = (string) $connection->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);
        if (! str_starts_with($serverVersion, '8.4.')) {
            throw new LogicException('Laravel tests must run against MySQL 8.4.');
        }

        if ($connection->getDatabaseName() !== 'tableleaf_test') {
            throw new LogicException('Laravel tests must use the dedicated tableleaf_test database.');
        }

        return parent::setUpTraits();
    }
}
