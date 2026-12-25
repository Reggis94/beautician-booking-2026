<?php

namespace App\Tests;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

/**
 * Runs SQL against a dedicated, local test database, never against development or production data
 * (docs/testing-guidelines.md).
 *
 * Approved target: the `DATABASE_URL` database name with the `_test` suffix (as Doctrine names it in the `test`
 * environment) on a loopback host only. Every connection checks `current_database()`, `inet_server_addr()` and
 * `inet_server_port()` against that target and fails closed on a mismatch, before any SQL that changes data.
 *
 * The test database is recreated from `data/update.sql` once per run, so its schema always matches the branch.
 * After each test, open transactions are rolled back on every connection, the verified test database is truncated
 * and every connection is closed, even when one of these steps fails. Tests are skipped when PostgreSQL is not
 * reachable; a skipped run is not a database verification.
 *
 * Tests in one run share one database: do not run test processes in parallel against it.
 */
abstract class DatabaseTestCase extends TestCase
{
    private const SCHEMA_FILE = __DIR__ . '/../data/update.sql';
    private const TEST_DATABASE_SUFFIX = '_test';
    private const MAINTENANCE_DATABASE = 'postgres';
    private const LOOPBACK_HOSTS = ['127.0.0.1', '::1', 'localhost'];
    private const LOOPBACK_SERVER_ADDRESSES = ['127.0.0.1', '::1'];
    private const DEFAULT_PORT = 5432;

    private static bool $isTestDatabaseCreated = false;

    protected Connection $connection;

    /**
     * @var list<Connection>
     */
    private array $otherConnections = [];

    protected function setUp(): void
    {
        $params = self::testDatabaseParams();

        try {
            if (!self::$isTestDatabaseCreated) {
                self::createTestDatabase($params);
                self::$isTestDatabaseCreated = true;
            }

            $this->connection = self::connectToTestDatabase($params);
        } catch (ConnectionException $exception) {
            // Only an unreachable server is skipped: a broken schema file or an unsafe target must fail the run.
            self::markTestSkipped('The test database is not available: ' . $exception->getMessage());
        }
    }

    protected function tearDown(): void
    {
        $connections = $this->otherConnections;
        if (isset($this->connection)) {
            $connections[] = $this->connection;
        }
        $this->otherConnections = [];
        $steps = [];

        foreach ($connections as $connection) {
            $steps[] = static function () use ($connection): void {
                while ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
            };
        }

        if (isset($this->connection)) {
            $steps[] = function (): void {
                $this->truncateTestDatabase();
            };
        }

        foreach ($connections as $connection) {
            $steps[] = static function () use ($connection): void {
                $connection->close();
            };
        }

        self::runEveryCleanupStep($steps);
    }

    /**
     * A separate database session on the test database, to model an independent, concurrent request.
     */
    protected function openOtherConnection(): Connection
    {
        $connection = self::connectToTestDatabase(self::testDatabaseParams());
        $this->otherConnections[] = $connection;

        return $connection;
    }

    /**
     * Runs the operation in the other session with a bounded lock timeout and asserts it had to wait for the
     * uncommitted first transaction (PostgreSQL SQLSTATE 55P03, lock not available) instead of running in parallel.
     *
     * The timeout is left set: the failed operation may have aborted a transaction the caller still has to roll back.
     */
    protected function assertWaitsForTheFirstTransaction(Connection $otherConnection, callable $operation): void
    {
        $otherConnection->executeStatement("SET lock_timeout = '500ms'");
        $sqlState = null;

        try {
            $operation();
        } catch (DriverException $exception) {
            $sqlState = $exception->getSQLState();
        }

        self::assertSame('55P03', $sqlState, 'The concurrent operation did not wait for the first transaction.');
    }

    private function truncateTestDatabase(): void
    {
        // Checked again right before the only destructive statement of a test.
        self::assertConnectedToTestDatabase($this->connection, self::testDatabaseParams());

        $tables = $this->connection->fetchFirstColumn(
            "SELECT quote_ident(tablename) FROM pg_tables WHERE schemaname = 'public'"
        );
        if ($tables !== []) {
            $this->connection->executeStatement(
                sprintf('TRUNCATE %s RESTART IDENTITY CASCADE', implode(', ', $tables))
            );
        }
    }

    /**
     * Runs every step, even when one fails, then throws the first failure.
     *
     * @param list<callable(): void> $steps
     *
     * @throws \Throwable
     */
    private static function runEveryCleanupStep(array $steps): void
    {
        $firstFailure = null;

        foreach ($steps as $step) {
            try {
                $step();
            } catch (\Throwable $exception) {
                $firstFailure ??= $exception;
            }
        }

        if ($firstFailure !== null) {
            throw $firstFailure;
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function createTestDatabase(array $params): void
    {
        $maintenanceParams = $params;
        $maintenanceParams['dbname'] = self::MAINTENANCE_DATABASE;
        $maintenanceConnection = DriverManager::getConnection($maintenanceParams);
        $testDatabase = $maintenanceConnection->quoteIdentifier($params['dbname']);

        try {
            // Before the drop: a loopback host can be a tunnel to another server.
            self::assertConnectedToTestDatabase($maintenanceConnection, $maintenanceParams);

            $maintenanceConnection->executeStatement(
                sprintf('DROP DATABASE IF EXISTS %s WITH (FORCE)', $testDatabase)
            );
            $maintenanceConnection->executeStatement(sprintf('CREATE DATABASE %s', $testDatabase));
        } finally {
            $maintenanceConnection->close();
        }

        $connection = self::connectToTestDatabase($params);
        try {
            $connection->executeStatement((string) file_get_contents(self::SCHEMA_FILE));
        } finally {
            $connection->close();
        }
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function connectToTestDatabase(array $params): Connection
    {
        $connection = DriverManager::getConnection($params);

        try {
            self::assertConnectedToTestDatabase($connection, $params);
        } catch (\Throwable $exception) {
            $connection->close();
            throw $exception;
        }

        return $connection;
    }

    /**
     * @param array<string, mixed> $params
     */
    private static function assertConnectedToTestDatabase(Connection $connection, array $params): void
    {
        $server = $connection->fetchAssociative(
            'SELECT current_database() AS dbname, host(inet_server_addr()) AS address, inet_server_port() AS port'
        );
        $expectedPort = (int) ($params['port'] ?? self::DEFAULT_PORT);

        // A NULL address and port mean a Unix socket connection, which is local too.
        $isLocalServer = $server !== false
            && ($server['address'] === null || in_array($server['address'], self::LOOPBACK_SERVER_ADDRESSES, true))
            && ($server['port'] === null || (int) $server['port'] === $expectedPort);

        if ($server === false || $server['dbname'] !== $params['dbname'] || !$isLocalServer) {
            throw new UnsafeTestDatabaseException(
                'The connection does not reach the expected local database ' . $params['dbname'] . '.'
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function testDatabaseParams(): array
    {
        $params = self::applicationDatabaseParams();
        $applicationDatabase = $params['dbname'];
        $params['dbname'] .= self::TEST_DATABASE_SUFFIX;
        $host = $params['host'] ?? null;

        if (!is_string($host) || !in_array(strtolower($host), self::LOOPBACK_HOSTS, true)) {
            throw new UnsafeTestDatabaseException('The test database host must be a loopback address.');
        }

        if ($params['dbname'] === $applicationDatabase || $params['dbname'] === self::MAINTENANCE_DATABASE) {
            throw new UnsafeTestDatabaseException('The test database must differ from the application database.');
        }

        return $params;
    }

    /**
     * @return array<string, mixed>
     */
    private static function applicationDatabaseParams(): array
    {
        $databaseUrl = $_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL'] ?? null;

        if ($databaseUrl === null) {
            $envFile = dirname(self::SCHEMA_FILE, 2) . '/.env';
            if (is_file($envFile)) {
                $_SERVER['APP_ENV'] ??= 'test';
                (new Dotenv())->bootEnv($envFile);
            }
            $databaseUrl = $_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL'] ?? null;
        }

        if (!is_string($databaseUrl)) {
            self::markTestSkipped('The test database is not available: DATABASE_URL is not set.');
        }

        $params = DriverManager::getConnection(['url' => $databaseUrl])->getParams();
        unset($params['url']);

        if (!isset($params['dbname']) || !is_string($params['dbname'])) {
            throw new UnsafeTestDatabaseException('DATABASE_URL has no database name.');
        }

        return $params;
    }
}
