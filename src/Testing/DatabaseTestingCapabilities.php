<?php

declare(strict_types=1);

namespace Spline\Framework\Testing;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\AbstractSQLiteDriver\Middleware\EnableForeignKeys;
use Doctrine\DBAL\Driver\OCI8\Middleware\InitializeSession;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\DefaultSchemaManagerFactory;
use Doctrine\DBAL\Schema\Schema;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use Spline\Framework\Doctrine\Middleware\Debug\DebugMiddleware;
use Spline\Framework\Doctrine\Middleware\Debug\DebugStack;
use Spline\Framework\Doctrine\Middleware\Debug\Query;

/**
 * Ultimate DatabaseCase for comprehensive database testing with DBAL and PHPUnit.
 *
 * Features:
 * - Query tracking and analysis
 * - Transaction management
 * - Performance monitoring
 * - Test data fixtures
 * - Query assertions
 * - Database state snapshots
 */
trait DatabaseTestingCapabilities
{
    private static ?Connection $sharedConnection = null;
    private static ?DebugStack $sharedDebugStack = null;

    /** @var string|null Hash of the DDL the live test tables were created from */
    private static ?string $schemaFingerprint = null;

    protected ?Connection $connection = null;

    /**
     * Whether the shared connection could be reused by subsequent tests.
     */
    private bool $isConnectionReusable = true;

    // Query counters
    protected int $deleteCounter = 0;
    protected int $insertCounter = 0;
    protected int $updateCounter = 0;
    protected int $selectCounter = 0;
    protected int $totalQueries = 0;

    // Query tracking
    /** @var array<int, array{sql: string, params: ?array, type: string, duration: float, timestamp: float}> */
    /** @var list<array<string, mixed>> */
    protected array $queryLog = [];

    /** @var array<string, int> */
    protected array $tableOperations = [];

    // Performance tracking
    protected float $totalQueryTime = 0.0;
    /** @var list<array<string, mixed>> */
    protected array $slowQueries = [];
    protected float $slowQueryThreshold = 1.0; // seconds

    // Transaction tracking
    protected int $transactionLevel = 0;
    protected bool $inTransaction = false;
    /** @var list<array<string, mixed>> */
    protected array $transactionLog = [];

    // Test data fixtures
    /** @var array<string, mixed> */
    protected array $fixtures = [];
    /** @var list<string> */
    protected array $cleanupTables = [];

    // Database state
    /** @var array<string, list<array<string, mixed>>>|null table => its rows */
    protected ?array $databaseSnapshot = null;
    protected bool $autoSnapshot = false;

    /** Set once setUpDatabase() has run, which PHPUnit does before setUp(). */
    private bool $databaseReady = false;

    public ?DebugStack $debugStack = null;

    /**
     * Set up the test case with enhanced features.
     *
     * @throws DbalException
     */
    #[Before]
    protected function setUpDatabase(): void
    {
        $this->connection = $this->getConnection();

        // The connection (and its debug stack) is shared across tests; start
        // each test with a clean slate so counters only reflect this test.
        $this->debugStack?->resetQueries();

        $this->resetTracking();
        $this->fixtures = [];
        if ($this->autoSnapshot) {
            $this->createDatabaseSnapshot();
        }

        $this->loadFixtures();
        $this->syncQueryTracking();
        $this->databaseReady = true;
    }

    /**
     * Tear down with cleanup and assertions.
     *
     * @throws DbalException
     */
    #[After]
    protected function tearDownDatabase(): void
    {
        // The tables the test loaded are emptied even when the restore fails,
        // so one failure cannot leave rows behind for the next test.
        try {
            if ($this->autoSnapshot) {
                $this->restoreDatabaseSnapshot();
            }
        } finally {
            $this->truncateTables();
        }
    }

    /**
     * @throws DbalException
     */
    #[After]
    final protected function disconnect(): void
    {
        while ($this->connection()->isTransactionActive()) {
            $this->connection()->rollBack();
        }

        if ($this->isConnectionReusable) {
            return;
        }

        if (null !== self::$sharedConnection) {
            self::$sharedConnection->close();
            self::$sharedConnection = null;
        }

        // A new connection means a new database for in-memory SQLite: the
        // tables the fingerprint vouches for no longer exist.
        self::$schemaFingerprint = null;

        $this->connection()->close();
        unset($this->connection); // @phpstan-ignore unset.possiblyHookedProperty

        $this->isConnectionReusable = true;
    }

    /** Whether the database schema is initialized. */
    private static bool $initialized = false;

    /**
     * Where the suite runs: SQLite in memory by default, so a checkout tests
     * with no setup at all. Set DB_DRIVER to run the same suite against a
     * real engine — the point being the places they disagree: booleans, NULL
     * ordering, identifier quoting, empty IN () lists.
     *
     *   DB_DRIVER=pdo_mysql DB_PORT=3308 DB_USER=root DB_PASSWORD=secret vendor/bin/phpunit
     *
     * Override to source parameters differently (a config file, a DSN).
     *
     * @return array<string, mixed>
     */
    protected function connectionParams(): array
    {
        $driver = getenv('DB_DRIVER') ?: 'pdo_sqlite';

        if ('pdo_sqlite' === $driver) {
            return ['driver' => 'pdo_sqlite', 'memory' => true];
        }

        $params = [
            'driver' => $driver,
            'host' => getenv('DB_HOST') ?: '127.0.0.1',
            'dbname' => getenv('DB_NAME') ?: 'spline_test',
            'user' => getenv('DB_USER') ?: 'root',
            'password' => getenv('DB_PASSWORD') ?: '',
        ];

        if (false !== getenv('DB_PORT') && '' !== getenv('DB_PORT')) {
            $params['port'] = (int) getenv('DB_PORT');
        }

        // ODBC driver 18 encrypts by default and rejects the self-signed
        // certificate a containerised SQL Server presents. String-keyed
        // driverOptions are appended to the DSN verbatim, hence '1'.
        if (str_contains($driver, 'sqlsrv')) {
            $params['driverOptions']['TrustServerCertificate'] = '1';
        }

        return $params;
    }

    public function getConnection(): Connection
    {
        if (null !== self::$sharedConnection) {
            // Reattach the shared connection's debug stack for this test.
            $this->debugStack = self::$sharedDebugStack;

            return self::$sharedConnection;
        }

        $params = $this->connectionParams();

        self::$sharedConnection = DriverManager::getConnection(
            $params,
            $this->createConfiguration($params['driver']),
        );
        self::$sharedDebugStack = $this->debugStack;

        return self::$sharedConnection;
    }

    private function createConfiguration(string $driver): Configuration
    {
        $configuration = new Configuration();

        $this->debugStack = new DebugStack();

        $middlewares = match ($driver) {
            'pdo_oci', 'oci8' => [new InitializeSession(), new DebugMiddleware($this->debugStack)],
            'pdo_sqlite', 'sqlite3' => [new EnableForeignKeys(), new DebugMiddleware($this->debugStack)],
            default => [new DebugMiddleware($this->debugStack)],
        };

        $configuration->setMiddlewares($middlewares);
        $configuration->setSchemaManagerFactory(new DefaultSchemaManagerFactory());

        return $configuration;
    }

    /**
     * The driver the suite is currently running against (DB_DRIVER, SQLite by
     * default). For tests that must assert or skip something engine-specific.
     */
    protected static function driver(): string
    {
        return getenv('DB_DRIVER') ?: 'pdo_sqlite';
    }

    /**
     * DBAL-style platform guard: `if (self::isDriverOneOf('pdo_sqlsrv')) {
     * self::markTestSkipped(...); }`.
     */
    protected static function isDriverOneOf(string ...$names): bool
    {
        return \in_array(self::driver(), $names, true);
    }

    /**
     * Generates a query that will return the given rows without the need to create a temporary table.
     *
     * @param list<string>      $columnNames The names of the result columns. Must be non-empty.
     * @param list<list<mixed>> $rows        The rows of the result. Each row must have the same number of columns
     *                                       as the number of column names.
     */
    public static function generateResultSetQuery(array $columnNames, array $rows, AbstractPlatform $platform): string
    {
        return \implode(' UNION ALL ', \array_map(static function (array $row) use ($columnNames, $platform): string {
            return $platform->getDummySelectSQL(
                \implode(', ', \array_map(static function (string $column, $value) use ($platform): string {
                    if (\is_string($value)) {
                        $value = $platform->quoteStringLiteral($value);
                    }

                    return $value.' '.$platform->quoteSingleIdentifier($column);
                }, $columnNames, $row)),
            );
        }, $rows));
    }

    /**
     * Sync tracking from debugStack queries.
     */
    protected function syncQueryTracking(): void
    {
        if (null === $this->debugStack) {
            return;
        }

        $this->resetTracking();

        // Process all queries from debug stack
        foreach ($this->debugStack()->getQueries() as $query) {
            $this->processQuery($query);
        }
    }

    /**
     * Process a single query for tracking.
     */
    protected function processQuery(Query $query): void
    {
        $sql = $query->sql;
        $params = $query->params;
        $executionTime = $query->executionMs;

        // Skip CONNECT queries
        if ('CONNECT' === $sql) {
            return;
        }

        // Transaction markers emitted by the debug middleware feed the
        // transaction log instead of the query counters.
        $transactionAction = match ($sql) {
            'BEGINNING TRANSACTION' => 'begin',
            'COMMITTING TRANSACTION' => 'commit',
            'ROLLING BACK TRANSACTION' => 'rollback',
            default => null,
        };

        if (null !== $transactionAction) {
            $this->transactionLog[] = ['action' => $transactionAction, 'timestamp' => microtime(true)];
            $this->transactionLevel = max(0, $this->transactionLevel + ('begin' === $transactionAction ? 1 : -1));
            $this->inTransaction = $this->transactionLevel > 0;

            return;
        }

        $normalizedSql = strtoupper(trim($sql));
        $type = $this->determineQueryType($normalizedSql);

        // Update counters
        ++$this->totalQueries;
        $this->totalQueryTime += $executionTime;

        switch ($type) {
            case 'SELECT': ++$this->selectCounter;
                break;
            case 'INSERT': ++$this->insertCounter;
                break;
            case 'UPDATE': ++$this->updateCounter;
                break;
            case 'DELETE': ++$this->deleteCounter;
                break;
        }

        // Track slow queries
        if ($executionTime > $this->slowQueryThreshold) {
            $this->slowQueries[] = [
                'sql' => $sql,
                'params' => $params,
                'duration' => $executionTime,
                'type' => $type,
            ];
        }

        // Add to query log
        $this->queryLog[] = [
            'sql' => $sql,
            'params' => $params,
            'type' => $type,
            'duration' => $executionTime,
            'timestamp' => microtime(true),
        ];

        // Track table operations
        $this->trackTableOperation($sql, $type);
    }

    /**
     * Track operations per table.
     */
    protected function trackTableOperation(string $sql, string $operation): void
    {
        $tables = $this->extractTableNames($sql);
        foreach ($tables as $table) {
            $key = "{$table}.{$operation}";
            $this->tableOperations[$key] = ($this->tableOperations[$key] ?? 0) + 1;
        }
    }

    /**
     * Extract table names from SQL.
     *
     * @return list<string>
     */
    protected function extractTableNames(string $sql): array
    {
        $tables = [];
        $patterns = [
            '/FROM\s+`?(\w+)`?/i',
            '/INTO\s+`?(\w+)`?/i',
            '/UPDATE\s+`?(\w+)`?/i',
            '/DELETE\s+FROM\s+`?(\w+)`?/i',
            '/JOIN\s+`?(\w+)`?/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $sql, $matches)) {
                $tables = array_merge($tables, $matches[1]);
            }
        }

        return array_values(array_unique($tables));
    }

    /**
     * Fixture management.
     *
     * @throws DbalException
     */
    protected function loadFixtures(): void
    {
        foreach ($this->fixtures as $table => $data) {
            $this->loadFixtureData($table, $data);
        }
    }

    /**
     * @param array<string, mixed> $data
     *
     * @throws DbalException
     */
    protected function loadFixtureData(string $table, array $data): void
    {
        foreach ($data as $row) {
            $this->connection()->insert($table, $row);
        }

        $this->cleanupTables[] = $table;
    }

    /**
     * @throws DbalException
     */
    protected function truncateTables(): void
    {
        $platform = $this->connection()->getDatabasePlatform();

        if ($platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform) {
            // TRUNCATE enforces foreign keys regardless of the replica role;
            // truncating all tables in one statement with CASCADE is the
            // PostgreSQL way.
            if ([] !== $this->cleanupTables) {
                $this->connection()->executeStatement(
                    'TRUNCATE '.implode(', ', $this->cleanupTables).' RESTART IDENTITY CASCADE'
                );
            }
        } elseif ($platform instanceof \Doctrine\DBAL\Platforms\SQLServerPlatform) {
            // TRUNCATE fails on any FK-referenced table and there is no
            // session toggle; DELETE in reverse declaration order instead.
            foreach (array_reverse($this->cleanupTables) as $table) {
                $this->connection()->executeStatement('DELETE FROM '.$table);
            }
        } else {
            $this->withForeignKeysDisabled(function () use ($platform): void {
                foreach (array_reverse($this->cleanupTables) as $table) {
                    $this->connection()->executeStatement($platform->getTruncateTableSQL($table));
                }
            });
        }

        $this->cleanupTables = [];
    }

    /**
     * Run $callback with foreign key enforcement disabled, using the
     * platform-appropriate statements, and re-enable afterwards.
     *
     * @throws DbalException
     */
    private function withForeignKeysDisabled(callable $callback): void
    {
        $platform = $this->connection()->getDatabasePlatform();

        // PostgreSQL's replica role suppresses the FK triggers; SQL Server
        // has no session-level toggle at all — callers cope with ordering
        // there (multi-pass drops, DELETE instead of TRUNCATE).
        $toggle = match (true) {
            $platform instanceof \Doctrine\DBAL\Platforms\SQLitePlatform => ['PRAGMA foreign_keys = OFF', 'PRAGMA foreign_keys = ON'],
            $platform instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform => ['SET FOREIGN_KEY_CHECKS = 0', 'SET FOREIGN_KEY_CHECKS = 1'],
            $platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform => ['SET session_replication_role = replica', 'SET session_replication_role = origin'],
            default => null,
        };

        if (null !== $toggle) {
            $this->connection()->executeStatement($toggle[0]);
        }

        try {
            $callback();
        } finally {
            if (null !== $toggle) {
                $this->connection()->executeStatement($toggle[1]);
            }
        }
    }

    /**
     * Database snapshot functionality.
     *
     * @throws DbalException
     */
    protected function createDatabaseSnapshot(): void
    {
        $this->databaseSnapshot = [];
        $platform = $this->connection()->getDatabasePlatform();

        foreach ($this->connection()->createSchemaManager()->introspectTableNames() as $name) {
            // Two renderings of the same name: the key is the plain value,
            // since restoreDatabaseSnapshot() hands it to getTruncateTableSQL()
            // and insert(), which quote it themselves; the SELECT is SQL and
            // takes the platform's own quoting.
            $this->databaseSnapshot[$name->getUnqualifiedName()->getValue()] = $this->connection()
                ->executeQuery('SELECT * FROM '.$name->toSQL($platform))
                ->fetchAllAssociative();
        }
    }

    /**
     * @throws DbalException
     */
    protected function restoreDatabaseSnapshot(): void
    {
        if (!$this->databaseSnapshot) {
            return;
        }

        $platform = $this->connection()->getDatabasePlatform();
        $snapshot = $this->databaseSnapshot;

        // Emptying a table another table references is the hard part, and the
        // engines disagree on it — the same split truncateTables() makes.
        if ($platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform) {
            // TRUNCATE refuses a referenced table on its own; every snapshot
            // table in one statement, with CASCADE, is the PostgreSQL way.
            // Sequences are left as they are: the restored rows keep their
            // ids, and a restarted sequence would hand those ids out again.
            $this->connection()->executeStatement('TRUNCATE '.implode(', ', array_map(
                $platform->quoteSingleIdentifier(...),
                array_keys($snapshot),
            )).' CASCADE');

            $this->withForeignKeysDisabled(fn () => $this->insertSnapshotRows($snapshot));

            return;
        }

        if ($platform instanceof \Doctrine\DBAL\Platforms\SQLServerPlatform) {
            $this->restoreSqlServerSnapshot($snapshot, $platform);

            return;
        }

        $this->withForeignKeysDisabled(function () use ($platform, $snapshot): void {
            foreach (array_keys($snapshot) as $table) {
                $this->connection()->executeStatement($platform->getTruncateTableSQL($table));
            }

            $this->insertSnapshotRows($snapshot);
        });
    }

    /**
     * @param array<string, list<array<string, mixed>>> $snapshot
     *
     * @throws DbalException
     */
    private function insertSnapshotRows(array $snapshot): void
    {
        foreach ($snapshot as $table => $rows) {
            foreach ($rows as $row) {
                $this->connection()->insert($table, $row);
            }
        }
    }

    /**
     * SQL Server has neither a session switch for foreign keys nor a TRUNCATE
     * that a referenced table accepts. Each table's constraints are disabled
     * for the restore and re-checked after it; rows are put back with their
     * original ids, which an identity column only accepts with IDENTITY_INSERT
     * on — one table at a time.
     *
     * @param array<string, list<array<string, mixed>>> $snapshot
     *
     * @throws DbalException
     */
    private function restoreSqlServerSnapshot(array $snapshot, \Doctrine\DBAL\Platforms\SQLServerPlatform $platform): void
    {
        $quoted = array_map($platform->quoteSingleIdentifier(...), array_combine(array_keys($snapshot), array_keys($snapshot)));

        foreach ($quoted as $table) {
            $this->connection()->executeStatement('ALTER TABLE '.$table.' NOCHECK CONSTRAINT ALL');
        }

        try {
            foreach ($quoted as $table) {
                $this->connection()->executeStatement('DELETE FROM '.$table);
            }

            foreach ($snapshot as $name => $rows) {
                if ([] === $rows) {
                    continue;
                }

                $identity = 1 === (int) $this->connection()->fetchOne(
                    "SELECT OBJECTPROPERTY(OBJECT_ID(?), 'TableHasIdentity')",
                    [$name],
                );

                if ($identity) {
                    $this->connection()->executeStatement('SET IDENTITY_INSERT '.$quoted[$name].' ON');
                }

                try {
                    foreach ($rows as $row) {
                        $this->connection()->insert($name, $row);
                    }
                } finally {
                    if ($identity) {
                        $this->connection()->executeStatement('SET IDENTITY_INSERT '.$quoted[$name].' OFF');
                    }
                }
            }
        } finally {
            foreach ($quoted as $table) {
                $this->connection()->executeStatement('ALTER TABLE '.$table.' WITH CHECK CHECK CONSTRAINT ALL');
            }
        }
    }

    /**
     * Get all queries from debug stack.
     *
     * @return Query[]
     */
    public function getDebugQueries(): array
    {
        return $this->debugStack?->getQueries() ?? [];
    }

    /**
     * Get query count directly from debug stack (excluding CONNECT).
     */
    public function getDebugQueryCount(): int
    {
        $queries = $this->getDebugQueries();

        return count(array_filter($queries, fn (Query $q) => 'CONNECT' !== $q->sql));
    }

    /**
     * Get total execution time from debug stack.
     */
    public function getDebugTotalExecutionTime(): float
    {
        $queries = $this->getDebugQueries();
        $total = 0.0;
        foreach ($queries as $query) {
            if ('CONNECT' !== $query->sql) {
                $total += $query->executionMs;
            }
        }

        return $total;
    }

    /**
     * Find queries matching a pattern.
     *
     * @return Query[]
     */
    public function findDebugQueries(string $pattern): array
    {
        $queries = $this->getDebugQueries();

        return array_filter($queries, fn (Query $q) => 1 === preg_match($pattern, $q->sql));
    }

    /**
     * Get the last executed query.
     */
    public function getLastDebugQuery(): ?Query
    {
        $queries = $this->getDebugQueries();
        if (empty($queries)) {
            return null;
        }

        return $queries[array_key_last($queries)];
    }

    /**
     * Assertion helpers.
     */
    public function assertQueryCount(int $expected, ?string $type = null): void
    {
        // Sync before asserting
        $this->syncQueryTracking();

        $actual = $type ? $this->getQueryCountByType($type) : $this->totalQueries;
        $typeLabel = $type ? " {$type}" : '';

        $this->assertEquals(
            $expected,
            $actual,
            "Expected {$expected}{$typeLabel} queries but {$actual} were executed"
        );
    }

    public function assertNoSlowQueries(): void
    {
        $this->syncQueryTracking();

        $this->assertEmpty(
            $this->slowQueries,
            sprintf(
                'Found %d slow queries (threshold: %fs): %s',
                count($this->slowQueries),
                $this->slowQueryThreshold,
                json_encode($this->slowQueries, JSON_PRETTY_PRINT)
            )
        );
    }

    public function assertTableNotQueried(string $table): void
    {
        $this->syncQueryTracking();

        foreach ($this->queryLog as $query) {
            $tables = $this->extractTableNames($query['sql']);
            $this->assertNotContains(
                $table,
                $tables,
                "Table '{$table}' was unexpectedly queried: {$query['sql']}"
            );
        }
    }

    /**
     * Assert that a specific table WAS queried.
     */
    public function assertTableQueried(string $table, ?string $operation = null): void
    {
        $this->syncQueryTracking();

        $found = false;
        foreach ($this->queryLog as $query) {
            $tables = $this->extractTableNames($query['sql']);
            if (\in_array($table, $tables)) {
                if (null === $operation || $query['type'] === strtoupper($operation)) {
                    $found = true;
                    break;
                }
            }
        }

        $operationMsg = $operation ? " with {$operation} operation" : '';
        $this->assertTrue(
            $found,
            "Table '{$table}'{$operationMsg} was not queried"
        );
    }

    /**
     * Assert that a specific query pattern was executed.
     */
    public function assertQueryExecuted(string $pattern, ?int $times = null): void
    {
        $this->syncQueryTracking();

        $matchingQueries = array_filter(
            $this->queryLog,
            fn (array $query) => 1 === preg_match($pattern, (string) $query['sql'])
        );

        if (null !== $times) {
            $this->assertCount(
                $times,
                $matchingQueries,
                sprintf(
                    "Expected query pattern '%s' to be executed %d times, but it was executed %d times",
                    $pattern,
                    $times,
                    count($matchingQueries)
                )
            );
        } else {
            $this->assertNotEmpty(
                $matchingQueries,
                sprintf("Expected query pattern '%s' to be executed at least once", $pattern)
            );
        }
    }

    /**
     * Assert that a specific query pattern was NOT executed.
     */
    public function assertQueryNotExecuted(string $pattern): void
    {
        $this->syncQueryTracking();

        $matchingQueries = array_filter(
            $this->queryLog,
            fn (array $query) => 1 === preg_match($pattern, (string) $query['sql'])
        );

        $this->assertEmpty(
            $matchingQueries,
            sprintf(
                "Expected query pattern '%s' to NOT be executed, but found %d occurrences",
                $pattern,
                count($matchingQueries)
            )
        );
    }

    /**
     * Assert query execution time is below threshold.
     */
    public function assertQueryPerformance(string $pattern, float $maxSeconds): void
    {
        $this->syncQueryTracking();

        $matchingQueries = array_filter(
            $this->queryLog,
            fn (array $query) => 1 === preg_match($pattern, (string) $query['sql'])
        );

        foreach ($matchingQueries as $query) {
            $this->assertLessThanOrEqual(
                $maxSeconds,
                $query['duration'],
                sprintf(
                    "Query '%s' took %.4fs, which exceeds the maximum of %.4fs",
                    $query['sql'],
                    $query['duration'],
                    $maxSeconds
                )
            );
        }
    }

    public function assertTransactionCommitted(): void
    {
        $this->assertFalse(
            $this->inTransaction,
            'Transaction was not properly committed'
        );

        $commits = array_filter($this->transactionLog, fn ($log) => 'commit' === $log['action']);
        $this->assertNotEmpty($commits, 'No commit found in transaction log');
    }

    public function assertTransactionRolledBack(): void
    {
        $this->assertFalse(
            $this->inTransaction,
            'Transaction was not properly rolled back'
        );

        $rollbacks = array_filter($this->transactionLog, fn ($log) => 'rollback' === $log['action']);
        $this->assertNotEmpty($rollbacks, 'No rollback found in transaction log');
    }

    /**
     * Utility methods.
     */
    protected function resetTracking(): void
    {
        $this->deleteCounter = 0;
        $this->insertCounter = 0;
        $this->updateCounter = 0;
        $this->selectCounter = 0;
        $this->totalQueries = 0;
        $this->queryLog = [];
        $this->tableOperations = [];
        $this->totalQueryTime = 0.0;
        $this->slowQueries = [];
        $this->transactionLevel = 0;
        $this->inTransaction = false;
        $this->transactionLog = [];
    }

    protected function determineQueryType(string $normalizedSql): string
    {
        $types = ['SELECT', 'INSERT', 'UPDATE', 'DELETE', 'CREATE', 'ALTER', 'DROP', 'TRUNCATE'];
        foreach ($types as $type) {
            if (\str_starts_with($normalizedSql, $type)) {
                return $type;
            }
        }

        return 'OTHER';
    }

    protected function getQueryCountByType(string $type): int
    {
        return match (strtoupper($type)) {
            'SELECT' => $this->selectCounter,
            'INSERT' => $this->insertCounter,
            'UPDATE' => $this->updateCounter,
            'DELETE' => $this->deleteCounter,
            default => 0,
        };
    }

    /**
     * Performance analysis.
     *
     * @return array<string, mixed>
     */
    public function getPerformanceReport(): array
    {
        $this->syncQueryTracking();

        return [
            'total_queries' => $this->totalQueries,
            'total_time' => $this->totalQueryTime,
            'average_time' => $this->totalQueries > 0 ? $this->totalQueryTime / $this->totalQueries : 0,
            'slow_queries' => count($this->slowQueries),
            'queries_by_type' => [
                'SELECT' => $this->selectCounter,
                'INSERT' => $this->insertCounter,
                'UPDATE' => $this->updateCounter,
                'DELETE' => $this->deleteCounter,
            ],
            'table_operations' => $this->tableOperations,
        ];
    }

    /**
     * Get query log with optional filtering.
     *
     * @return list<array<string, mixed>>
     */
    public function getQueryLog(?string $type = null, ?string $table = null): array
    {
        $this->syncQueryTracking();

        $log = $this->queryLog;

        if ($type) {
            $log = array_filter($log, fn ($entry) => $entry['type'] === strtoupper($type));
        }

        if ($table) {
            $log = array_filter($log, function ($entry) use ($table) {
                $tables = $this->extractTableNames($entry['sql']);

                return \in_array($table, $tables);
            });
        }

        return array_values($log);
    }

    public function dumpQueryLog(): void
    {
        $this->syncQueryTracking();
        echo json_encode($this->queryLog, JSON_PRETTY_PRINT)."\n";
    }

    /**
     * Set test fixtures.
     *
     * @param array<string, mixed> $fixtures
     */
    public function withFixtures(array $fixtures): self
    {
        $this->fixtures = $fixtures;

        // Called from setUp() or a test, after setUpDatabase() already ran:
        // load them now, and keep the query counters for the test itself.
        if ($this->databaseReady) {
            $this->loadFixtures();
            $this->debugStack?->resetQueries();
            $this->resetTracking();
        }

        return $this;
    }

    /**
     * Enable automatic snapshots.
     */
    public function withAutoSnapshot(): self
    {
        $this->autoSnapshot = true;

        // Called from setUp() or a test, after setUpDatabase() already ran:
        // take the snapshot now, so tearDownDatabase() has one to restore.
        if ($this->databaseReady && null === $this->databaseSnapshot) {
            $this->createDatabaseSnapshot();
        }

        return $this;
    }

    /**
     * Set slow query threshold.
     */
    public function setSlowQueryThreshold(float $seconds): self
    {
        $this->slowQueryThreshold = $seconds;

        return $this;
    }

    /**
     * Create test database schema.
     *
     * @throws DbalException
     */
    protected function createTestSchema(): void
    {
        $schema = $this->getTestSchema();
        $platform = $this->connection()->getDatabasePlatform();
        $queries = $schema->toSql($platform);

        // SQLite in memory dies with the process, but a real engine keeps
        // tables across test classes and across runs — and different classes
        // declare different shapes for the same table names. The live tables
        // are reused only when they were created from this exact schema;
        // anything else (another class's shape, a previous crashed run) is
        // dropped and rebuilt.
        // The existence probe covers the other direction: an AppTestCase-based
        // test refreshing the ORM schema drops these tables while the
        // fingerprint still vouches for them.
        $fingerprint = md5(implode(';', $queries));
        if (self::$schemaFingerprint === $fingerprint
            && $this->connection()->createSchemaManager()->tablesExist([$schema->getTables()[0]->getName()])
        ) {
            return;
        }

        $this->dropTestSchema();

        foreach ($queries as $query) {
            $this->connection()->executeStatement($query);
        }

        self::$schemaFingerprint = $fingerprint;
    }

    abstract public function getTestSchema(): Schema;

    /**
     * Assert database state matches expected data.
     *
     * @param array<string, mixed> $criteria
     *
     * @throws DbalException
     */
    protected function assertDatabaseHas(string $table, array $criteria): void
    {
        $qb = $this->connection()->createQueryBuilder();
        $qb->select('COUNT(*)')
            ->from($table);

        foreach ($criteria as $column => $value) {
            $qb->andWhere("{$column} = :{$column}")
                ->setParameter($column, $value);
        }

        $count = (int) $qb->executeQuery()->fetchOne();

        $this->assertGreaterThan(
            0,
            $count,
            sprintf(
                'Failed asserting that table [%s] has row matching: %s',
                $table,
                json_encode($criteria)
            )
        );
    }

    /**
     * Assert database state does not match criteria.
     *
     * @param array<string, mixed> $criteria
     *
     * @throws DbalException
     */
    protected function assertDatabaseMissing(string $table, array $criteria): void
    {
        $qb = $this->connection()->createQueryBuilder();
        $qb->select('COUNT(*)')
            ->from($table);

        foreach ($criteria as $column => $value) {
            $qb->andWhere("{$column} = :{$column}")
                ->setParameter($column, $value);
        }

        $count = (int) $qb->executeQuery()->fetchOne();

        $this->assertEquals(
            0,
            $count,
            sprintf(
                'Failed asserting that table [%s] does not have row matching: %s',
                $table,
                json_encode($criteria)
            )
        );
    }

    /**
     * Assert exact row count in table.
     *
     * @param array<string, mixed> $criteria
     */
    protected function assertDatabaseCount(string $table, int $expected, ?array $criteria = null): void
    {
        $qb = $this->connection()->createQueryBuilder();
        $qb->select('COUNT(*)')
            ->from($table);

        if ($criteria) {
            foreach ($criteria as $column => $value) {
                $qb->andWhere("{$column} = :{$column}")
                    ->setParameter($column, $value);
            }
        }

        $count = (int) $qb->executeQuery()->fetchOne();

        $this->assertEquals(
            $expected,
            $count,
            sprintf(
                'Failed asserting that table [%s] has %d rows%s. Found: %d',
                $table,
                $expected,
                $criteria ? ' matching criteria: '.json_encode($criteria) : '',
                $count
            )
        );
    }

    /**
     * Seed database with custom data.
     *
     * @param list<array<string, mixed>> $data
     *
     * @throws DbalException
     */
    protected function seed(string $table, array $data): void
    {
        foreach ($data as $row) {
            $this->connection()->insert($table, $row);
        }
    }

    /**
     * Truncate specific tables.
     *
     * @throws DbalException
     */
    protected function truncate(string ...$tables): void
    {
        $platform = $this->connection()->getDatabasePlatform();

        $this->withForeignKeysDisabled(function () use ($platform, $tables): void {
            foreach ($tables as $table) {
                $this->connection()->executeStatement($platform->getTruncateTableSQL($table));
            }
        });
    }

    /**
     * Execute raw SQL for testing.
     *
     * @param array<string, mixed> $params
     *
     * @throws DbalException
     */
    protected function executeSql(string $sql, array $params = []): void
    {
        $this->connection()->executeStatement($sql, $params);
    }

    /**
     * Fetch data for assertions.
     *
     * @param array<string, mixed> $criteria
     *
     * @return array<string, mixed>
     *
     * @throws DbalException
     */
    protected function fetchFromDatabase(string $table, array $criteria = []): ?array
    {
        $qb = $this->connection()->createQueryBuilder();
        $qb->select('*')
            ->from($table);

        foreach ($criteria as $column => $value) {
            $qb->andWhere("{$column} = :{$column}")
                ->setParameter($column, $value);
        }

        return $qb->executeQuery()->fetchAssociative() ?: null;
    }

    /**
     * Drop test database schema.
     *
     * @throws DbalException
     */
    protected function dropTestSchema(): void
    {
        $schemaManager = $this->connection()->createSchemaManager();
        $schema = $schemaManager->introspectSchema();

        // Suspended referential checks where the platform has a toggle,
        // CASCADE on PostgreSQL, and multiple passes for engines with
        // neither (SQL Server): introspection order is not FK-sorted.
        $platform = $this->connection()->getDatabasePlatform();
        $cascade = $platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform ? ' CASCADE' : '';

        $this->withForeignKeysDisabled(function () use ($schema, $cascade): void {
            $remaining = array_reverse($schema->getTables());
            do {
                $failed = [];
                foreach ($remaining as $table) {
                    try {
                        $this->connection()->executeStatement("DROP TABLE IF EXISTS {$table->getObjectName()->toString()}{$cascade}");
                    } catch (DbalException) {
                        $failed[] = $table;
                    }
                }
                $progress = \count($failed) < \count($remaining);
                $remaining = $failed;
            } while ([] !== $remaining && $progress);
        });

        self::$schemaFingerprint = null;
    }

    /**
     * The DBAL connection, which exists once the database test harness has booted.
     */
    protected function connection(): Connection
    {
        if (null === $this->connection) {
            throw new \LogicException('The database connection is not available; did setUp() run?');
        }

        return $this->connection;
    }

    /**
     * The query debug stack, which exists once the database test harness has booted.
     */
    protected function debugStack(): DebugStack
    {
        if (null === $this->debugStack) {
            throw new \LogicException('The debug stack is not available; did setUp() run?');
        }

        return $this->debugStack;
    }
}
