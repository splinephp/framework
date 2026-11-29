<?php

declare(strict_types=1);

namespace Spline\Framework\Tests\Unit\Database;

use Doctrine\DBAL\Schema\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Spline\Framework\Doctrine\QueryBuilder;
use Spline\Framework\Testing\DatabaseTestingCapabilities;

#[CoversClass(QueryBuilder::class)]
class QueryBuilderTest extends TestCase
{
    use DatabaseTestingCapabilities;

    protected function setUp(): void
    {
        parent::setUp();
        // Ensure a clean state before each test
        $this->createTestSchema();

        $this->debugStack()->resetQueries();
        $this->resetTracking();
        $this->cleanupTables = ['users', 'posts'];
    }

    /**
     * Define the test schema.
     */
    public function getTestSchema(): Schema
    {
        $schema = new Schema();

        // Users table
        $users = $schema->createTable('users');
        $users->addColumn('id', 'integer', ['autoincrement' => true]);
        $users->addColumn('name', 'string', ['length' => 255]);
        $users->addColumn('email', 'string', ['length' => 255]);
        $users->addColumn('status', 'string', ['length' => 50, 'default' => 'active']);
        $users->addColumn('age', 'integer', ['notnull' => false]);
        $users->addColumn('created_at', 'datetime');
        $users->setPrimaryKey(['id']);
        $users->addUniqueIndex(['email']);

        // Posts table
        $posts = $schema->createTable('posts');
        $posts->addColumn('id', 'integer', ['autoincrement' => true]);
        $posts->addColumn('user_id', 'integer');
        $posts->addColumn('title', 'string', ['length' => 255]);
        $posts->addColumn('content', 'text');
        $posts->addColumn('views', 'integer', ['default' => 0]);
        $posts->addColumn('published', 'boolean', ['default' => false]);
        $posts->addColumn('created_at', 'datetime');
        $posts->setPrimaryKey(['id']);
        $posts->addForeignKeyConstraint('users', ['user_id'], ['id'], ['onDelete' => 'CASCADE']);

        return $schema;
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // SELECT Tests
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testSelectAll(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')->select()->get();

        // Assert
        $this->assertCount(3, $results);
        $this->assertQueryCount(1, 'SELECT');
        $this->assertTableQueried('users', 'SELECT');
    }

    public function testSelectSpecificColumns(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')->select('id', 'name', 'email')->get();

        // Assert
        $this->assertCount(3, $results);
        $this->assertArrayHasKey('name', $results[0]);
        $this->assertArrayHasKey('email', $results[0]);
        $this->assertQueryExecuted('/SELECT.*id.*name.*email.*FROM users/i');
    }

    public function testSelectWithAlias(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')->select(['name' => 'user_name'], 'email')->get();

        // Assert
        $this->assertArrayHasKey('user_name', $results[0]);
        $this->assertArrayHasKey('email', $results[0]);
    }

    public function testSelectRaw(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->selectRaw('COUNT(*) as total')
            ->get();

        // Assert
        $this->assertEquals(3, $results[0]['total']);
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // WHERE Tests
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testWhereEquals(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->where('email', '=', 'john@example.com')
            ->get();

        // Assert
        $this->assertCount(1, $results);
        $this->assertEquals('John Doe', $results[0]['name']);
    }

    public function testWhereGreaterThan(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->where('age', '>', 25)
            ->get();

        // Assert
        $this->assertCount(2, $results);
    }

    public function testOrWhere(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->where('name', '=', 'John Doe')
            ->orWhere('name', '=', 'Jane Smith')
            ->get();

        // Assert
        $this->assertCount(2, $results);
    }

    public function testWhereIn(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->whereIn('name', ['John Doe', 'Jane Smith'])
            ->get();

        // Assert
        $this->assertCount(2, $results);
    }

    public function testWhereNotIn(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->whereNotIn('name', ['John Doe'])
            ->get();

        // Assert
        $this->assertCount(2, $results);
        foreach ($results as $result) {
            $this->assertNotEquals('John Doe', $result['name']);
        }
    }

    public function testWhereNull(): void
    {
        // Arrange
        $this->seed('users', [
            ['name' => 'Test User', 'email' => 'test@example.com', 'status' => 'active', 'age' => null, 'created_at' => date('Y-m-d H:i:s')],
        ]);
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->whereNull('age')
            ->get();

        // Assert
        $this->assertCount(1, $results);
    }

    public function testWhereNotNull(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->whereNotNull('age')
            ->get();

        // Assert
        $this->assertCount(3, $results);
    }

    public function testWhereExpression(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->whereExpression(fn ($expr) => $expr->or(
                $expr->eq('name', $expr->literal('John Doe')),
                $expr->eq('name', $expr->literal('Jane Smith'))
            ))
            ->get();

        // Assert
        $this->assertCount(2, $results);
    }

    public function testWhereRaw(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->whereRaw('age > 25')
            ->get();

        // Assert
        $this->assertCount(2, $results);
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // JOIN Tests
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testInnerJoin(): void
    {
        // Arrange
        $this->seedUsersAndPosts();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users', 'u')
            ->select('u.name', 'p.title')
            ->join('posts', 'u.id', '=', 'p.user_id', 'p')
            ->get();

        // Assert
        $this->assertCount(2, $results);
        $this->assertArrayHasKey('name', $results[0]);
        $this->assertArrayHasKey('title', $results[0]);
    }

    public function testOrWhereExpression(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act — a base predicate OR'd with a parenthesised expression group.
        $results = $qb->from('users')
            ->select()
            ->where('name', '=', 'John Doe')
            ->orWhereExpression(fn ($expr) => $expr->eq('name', $expr->literal('Jane Smith')))
            ->get();

        // Assert
        $this->assertCount(2, $results);
    }

    public function testLeftJoin(): void
    {
        // Arrange
        $this->seedUsersAndPosts();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users', 'u')
            ->select('u.name', 'p.title')
            ->leftJoin('posts', 'u.id', '=', 'p.user_id', 'p')
            ->get();

        // Assert
        $this->assertGreaterThanOrEqual(3, count($results)); // At least all users
    }

    public function testWhereRawBindsPositionalPlaceholders(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act — the caller writes ?; the builder owns the parameter names.
        $results = $qb->from('users')
            ->select()
            ->whereRaw('age > ?', [25])
            ->get();

        // Assert
        $this->assertCount(2, $results);
    }

    public function testRawBindingsComposeWithNamedParameters(): void
    {
        // Arrange — where() binds a named parameter first, so the raw
        // placeholders must not collide with it however many exist.
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->selectRaw('age + ? AS age_plus', [1])
            ->where('status', '=', 'active')
            ->whereRaw('name = ?', ['John Doe'])
            ->get();

        // Assert
        $this->assertCount(1, $results);
        $this->assertArrayHasKey('age_plus', $results[0]);
    }

    public function testWhereRawWithMoreBindingsThanPlaceholdersThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('fewer ? placeholders than bindings');

        (new QueryBuilder($this->connection()))
            ->from('users')
            ->whereRaw('age > ?', [25, 30]);
    }

    public function testJoinBeforeFromThrows(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Call from() before adding a join.');

        (new QueryBuilder($this->connection()))->join('posts', 'u.id', '=', 'p.user_id', 'p');
    }

    public function testRightJoin(): void
    {
        // Arrange — RIGHT JOIN needs SQLite >= 3.39 (bundled since PHP 8.2 CI images).
        $this->seedUsersAndPosts();
        $qb = new QueryBuilder($this->connection());

        // Act — every post is kept even when its author row would not match.
        $results = $qb->from('users', 'u')
            ->select('u.name', 'p.title')
            ->rightJoin('posts', 'u.id', '=', 'p.user_id', 'p')
            ->get();

        // Assert
        $this->assertNotEmpty($results);
        $this->assertArrayHasKey('title', $results[0]);
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // ORDER BY, GROUP BY, LIMIT Tests
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testOrderBy(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select('name')
            ->orderBy('name', 'ASC')
            ->get();

        // Assert
        $this->assertEquals('Bob Wilson', $results[0]['name']);
        $this->assertEquals('John Doe', $results[2]['name']);
    }

    public function testOrderByDesc(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select('name')
            ->orderBy('name', 'DESC')
            ->get();

        // Assert
        $this->assertEquals('John Doe', $results[0]['name']);
    }

    public function testLimit(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->limit(2)
            ->get();

        // Assert
        $this->assertCount(2, $results);
    }

    public function testOffset(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->orderBy('id', 'ASC')
            ->offset(1)
            ->limit(2)
            ->get();

        // Assert
        $this->assertCount(2, $results);
    }

    public function testGroupBy(): void
    {
        // Arrange
        $this->seedUsersAndPosts();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('posts', 'p')
            ->selectRaw('user_id, COUNT(*) as post_count')
            ->groupBy('user_id')
            ->get();

        // Assert
        $this->assertGreaterThan(0, count($results));
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // INSERT Tests
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testInsert(): void
    {
        // Arrange
        $qb = new QueryBuilder($this->connection());

        // Act
        $affectedRows = $qb->from('users')->insert([
            'name' => 'New User',
            'email' => 'newuser@example.com',
            'status' => 'active',
            'age' => 25,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // Assert
        $this->assertEquals(1, $affectedRows);
        $this->assertDatabaseHas('users', ['email' => 'newuser@example.com']);
        $this->assertQueryCount(1, 'INSERT');
    }

    public function testMultipleInserts(): void
    {
        // Arrange
        $qb1 = new QueryBuilder($this->connection());
        $qb2 = new QueryBuilder($this->connection());

        // Act
        $qb1->from('users')->insert([
            'name' => 'User 1',
            'email' => 'user1@example.com',
            'status' => 'active',
            'age' => 25,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $qb2->from('users')->insert([
            'name' => 'User 2',
            'email' => 'user2@example.com',
            'status' => 'active',
            'age' => 30,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        // Assert
        $this->assertDatabaseCount('users', 2);
        $this->assertQueryCount(2, 'INSERT');
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // UPDATE Tests
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testUpdate(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $affectedRows = $qb->from('users')
            ->where('email', '=', 'john@example.com')
            ->update(['status' => 'inactive']);

        // Assert
        $this->assertEquals(1, $affectedRows);
        $this->assertDatabaseHas('users', [
            'email' => 'john@example.com',
            'status' => 'inactive',
        ]);
        $this->assertQueryCount(1, 'UPDATE');
    }

    public function testUpdateMultipleRows(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $affectedRows = $qb->from('users')
            ->where('age', '>', 25)
            ->update(['status' => 'senior']);

        // Assert
        $this->assertEquals(2, $affectedRows);
        $this->assertQueryCount(1, 'UPDATE');
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // DELETE Tests
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testDelete(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $affectedRows = $qb->from('users')
            ->where('email', '=', 'john@example.com')
            ->delete();

        // Assert
        $this->assertEquals(1, $affectedRows);
        $this->assertDatabaseMissing('users', ['email' => 'john@example.com']);
        $this->assertDatabaseCount('users', 2);
        $this->assertQueryCount(1, 'DELETE');
    }

    public function testDeleteMultipleRows(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $affectedRows = $qb->from('users')
            ->where('age', '>', 25)
            ->delete();

        // Assert
        $this->assertEquals(2, $affectedRows);
        $this->assertDatabaseCount('users', 1);
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // Fetching Methods Tests
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testGet(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')->select()->get();

        // Assert
        $this->assertCount(3, $results);
    }

    public function testFirst(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $result = $qb->from('users')
            ->select()
            ->where('email', '=', 'john@example.com')
            ->first();

        // Assert
        $this->assertIsArray($result);
        $this->assertEquals('John Doe', $result['name']);
    }

    public function testFirstReturnsNullWhenNoResults(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $result = $qb->from('users')
            ->select()
            ->where('email', '=', 'nonexistent@example.com')
            ->first();

        // Assert
        $this->assertNull($result);
    }

    public function testCount(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $count = $qb->from('users')->count();

        // Assert
        $this->assertEquals(3, $count);
    }

    public function testCountGuardsAgainstAMissingSelectClause(): void
    {
        // from() sets no SELECT expressions, so getSQL() inside count() throws
        // Doctrine's QueryException. count() catches it as DbalException and
        // falls back to select('*') — this test pins that the DBAL exception
        // hierarchy still satisfies the catch. If it ever fails after a DBAL
        // upgrade, the narrowed `catch (DbalException)` in count() no longer
        // matches what getSQL() throws.
        $this->seedUsers();

        $count = (new QueryBuilder($this->connection()))->from('users')->count();

        $this->assertEquals(3, $count);
    }

    public function testCountKeepsAnExplicitSelect(): void
    {
        // The missing-SELECT fallback must not fire when a select was set:
        // the wrapped subquery keeps the caller's projection.
        $this->seedUsers();

        $count = (new QueryBuilder($this->connection()))
            ->from('users')
            ->select('id')
            ->count();

        $this->assertEquals(3, $count);
    }

    public function testCountWithWhere(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $count = $qb->from('users')
            ->where('age', '>', 25)
            ->count();

        // Assert
        $this->assertEquals(2, $count);
    }

    public function testFetchColumn(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $emails = $qb->from('users')
            ->select('email')
            ->orderBy('email', 'ASC')
            ->fetchColumn('email');

        // Assert
        $this->assertCount(3, $emails);
        $this->assertContains('john@example.com', $emails);
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // Complex Query Tests
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testComplexQueryWithMultipleConditions(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select('name', 'email', 'age')
            ->where('status', '=', 'active')
            ->where('age', '>=', 25)
            ->orderBy('age', 'DESC')
            ->limit(2)
            ->get();

        // Assert
        $this->assertCount(2, $results);
        $this->assertGreaterThanOrEqual(25, $results[0]['age']);
    }

    public function testChainedMethodCalls(): void
    {
        // Arrange
        $this->seedUsersAndPosts();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users', 'u')
            ->select('u.name', 'p.title', 'p.views')
            ->join('posts', 'u.id', '=', 'p.user_id', 'p')
            ->where('p.published', '=', true)
            ->orderBy('p.views', 'DESC')
            ->limit(5)
            ->get();

        // Assert — pdo_sqlsrv stringifies every scalar it fetches; normalise
        // the one integer column so the comparison stays strict everywhere else.
        $results = array_map(static function (array $row): array {
            $row['views'] = (int) $row['views'];

            return $row;
        }, $results);

        $this->assertSame([
            ['name' => 'John Doe', 'title' => 'First Post', 'views' => 100],
            ['name' => 'Jane Smith', 'title' => 'Second Post', 'views' => 50],
        ], $results);
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // Utility Methods Tests
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testToSql(): void
    {
        // Arrange
        $qb = new QueryBuilder($this->connection());

        // Act
        $sql = $qb->from('users')
            ->select('name', 'email')
            ->where('status', '=', 'active')
            ->toSql();

        // Assert
        $this->assertStringContainsString('SELECT', $sql);
        $this->assertStringContainsString('FROM users', $sql);
        $this->assertStringContainsString('WHERE', $sql);
    }

    public function testGetQueryBuilder(): void
    {
        // Arrange
        $qb = new QueryBuilder($this->connection());

        // Act
        $dbalQb = $qb->getQueryBuilder();

        // Assert
        $this->assertInstanceOf(\Doctrine\DBAL\Query\QueryBuilder::class, $dbalQb);
    }

    public function testExpr(): void
    {
        // Arrange
        $qb = new QueryBuilder($this->connection());

        // Act
        $expr = $qb->expr();

        // Assert
        $this->assertInstanceOf(\Doctrine\DBAL\Query\Expression\ExpressionBuilder::class, $expr);
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // Performance Tests
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testQueryPerformance(): void
    {
        // Arrange
        $this->seedUsers();
        $this->setSlowQueryThreshold(0.1); // 100ms threshold
        $qb = new QueryBuilder($this->connection());

        // Act
        $qb->from('users')->select()->get();

        // Assert
        $this->assertNoSlowQueries();
    }

    public function testPerformanceReport(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $qb->from('users')->select()->get();
        $qb->from('users')->where('age', '>', 25)->count();

        // Assert
        $report = $this->getPerformanceReport();
        $this->assertArrayHasKey('total_queries', $report);
        $this->assertArrayHasKey('total_time', $report);
        $this->assertArrayHasKey('queries_by_type', $report);
        $this->assertGreaterThan(0, $report['total_queries']);
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // Edge Cases and Error Handling
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testInvalidOrderDirection(): void
    {
        // Arrange
        $qb = new QueryBuilder($this->connection());

        // Assert
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid order direction: INVALID');

        // Act
        $qb->from('users')->orderBy('name', 'INVALID');
    }

    public function testEmptyWhereIn(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->whereIn('name', [])
            ->get();

        // Assert - an empty IN() list matches nothing
        $this->assertCount(0, $results);
    }

    public function testEmptyWhereNotIn(): void
    {
        // Arrange
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        // Act
        $results = $qb->from('users')
            ->select()
            ->whereNotIn('name', [])
            ->get();

        // Assert - excluding nothing keeps every row
        $this->assertCount(3, $results);
    }

    // ═══════════════════════════════════════════════════════════════════════════════
    // Helper Methods
    // ═══════════════════════════════════════════════════════════════════════════════

    // ═══════════════════════════════════════════════════════════════════════════════
    // Identifier validation
    // ═══════════════════════════════════════════════════════════════════════════════

    public function testOrderByRejectsAnythingThatIsNotAnIdentifier(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid column identifier');
        $qb->from('users')->orderBy('name; DROP TABLE users; --');
    }

    public function testOrderByAcceptsQualifiedColumns(): void
    {
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        $results = $qb->from('users', 'u')->select('u.name')->orderBy('u.name', 'desc')->get();

        $this->assertSame(['John Doe', 'Jane Smith', 'Bob Wilson'], array_column($results, 'name'));
    }

    public function testOrderByAllowedMapsPublicKeysToColumns(): void
    {
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        $results = $qb->from('users')
            ->select('name')
            ->orderByAllowed('name', 'DESC', ['name' => 'name', 'joined' => 'created_at'])
            ->get();

        $this->assertSame('John Doe', $results[0]['name']);
    }

    public function testOrderByAllowedAcceptsAPlainList(): void
    {
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        $results = $qb->from('users')->select('name')->orderByAllowed('name', 'asc', ['name', 'email'])->get();

        $this->assertSame('Bob Wilson', $results[0]['name']);
    }

    public function testOrderByAllowedRejectsAColumnOutsideTheAllowlist(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Cannot sort by "password"');
        $qb->from('users')->orderByAllowed('password', 'asc', ['name', 'email']);
    }

    public function testOrderByAllowedRejectsABadDirection(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid order direction');
        $qb->from('users')->orderByAllowed('name', 'sideways', ['name']);
    }

    public function testSelectRejectsExpressions(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $qb->from('users')->select('COUNT(*)');
    }

    public function testSelectAcceptsWildcardAndAliasForms(): void
    {
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        $results = $qb->from('users', 'u')->select('u.*', ['u.name' => 'label'])->limit(1)->get();

        $this->assertArrayHasKey('email', $results[0]);
        $this->assertArrayHasKey('label', $results[0]);
    }

    public function testSelectRejectsAnInvalidAlias(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid alias identifier');
        $qb->from('users')->select(['name' => 'n FROM users; --']);
    }

    public function testWhereRejectsAnInvalidColumn(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid column identifier');
        $qb->from('users')->where('1=1 OR name', '=', 'x');
    }

    public function testWhereRejectsAnUnknownOperator(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid comparison operator');
        $qb->from('users')->where('name', '= "x" OR 1=1 OR name =', 'x');
    }

    public function testWhereNormalisesOperatorCaseAndSpacing(): void
    {
        $this->seedUsers();
        $qb = new QueryBuilder($this->connection());

        $results = $qb->from('users')->select('name')->where('name', ' not   like ', 'J%')->get();

        $this->assertSame(['Bob Wilson'], array_column($results, 'name'));
    }

    public function testGroupByRejectsExpressions(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $qb->from('users')->groupBy('name, (SELECT 1)');
    }

    public function testFromRejectsAnInvalidTable(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid table identifier');
        $qb->from('users; DROP TABLE users');
    }

    public function testJoinRejectsAnInvalidCondition(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $qb->from('users', 'u')->join('posts', 'u.id', '=', 'p.user_id OR 1=1', 'p');
    }

    public function testInsertRejectsAnInvalidColumnName(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid column identifier');
        $qb->from('users')->insert(['name) VALUES (1); --' => 'x']);
    }

    public function testUpdateRejectsAnInvalidColumnName(): void
    {
        $qb = new QueryBuilder($this->connection());

        $this->expectException(\InvalidArgumentException::class);
        $qb->from('users')->update(['name = "x", password' => 'y']);
    }

    private function seedUsers(): void
    {
        $this->seed('users', [
            [
                'name' => 'John Doe',
                'email' => 'john@example.com',
                'status' => 'active',
                'age' => 30,
                'created_at' => date('Y-m-d H:i:s'),
            ],
            [
                'name' => 'Jane Smith',
                'email' => 'jane@example.com',
                'status' => 'active',
                'age' => 28,
                'created_at' => date('Y-m-d H:i:s'),
            ],
            [
                'name' => 'Bob Wilson',
                'email' => 'bob@example.com',
                'status' => 'active',
                'age' => 22,
                'created_at' => date('Y-m-d H:i:s'),
            ],
        ]);
    }

    private function seedUsersAndPosts(): void
    {
        $this->seedUsers();

        // Get user IDs
        $users = $this->connection()->createQueryBuilder()
            ->select('id', 'email')
            ->from('users')
            ->executeQuery()
            ->fetchAllAssociative();

        $userIdByEmail = array_column($users, 'id', 'email');

        $this->seed('posts', [
            [
                'user_id' => $userIdByEmail['john@example.com'],
                'title' => 'First Post',
                'content' => 'This is my first post',
                'views' => 100,
                'published' => true,
                'created_at' => date('Y-m-d H:i:s'),
            ],
            [
                'user_id' => $userIdByEmail['jane@example.com'],
                'title' => 'Second Post',
                'content' => 'This is another post',
                'views' => 50,
                'published' => true,
                'created_at' => date('Y-m-d H:i:s'),
            ],
        ]);
    }
}
