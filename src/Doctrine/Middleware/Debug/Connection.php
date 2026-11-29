<?php

declare(strict_types=1);

namespace Spline\Framework\Doctrine\Middleware\Debug;

use Doctrine\DBAL\Driver\Connection as ConnectionInterface;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;

/**
 * @author    Filippo Tessarotto <zoeslam@gmail.com>
 *
 * @see       https://github.com/Slamdunk/dbal-debugstack-middleware
 *
 * @copyright Filippo Tessarotto
 * @license   https://opensource.org/licenses/MIT
 */
final class Connection extends AbstractConnectionMiddleware
{
    public function __construct(
        ConnectionInterface $connection,
        private readonly DebugStack $debugStack,
    ) {
        parent::__construct($connection);
    }

    public function prepare(string $sql): Statement
    {
        return new Statement(
            parent::prepare($sql),
            $this->debugStack,
            $sql,
        );
    }

    public function query(string $sql): Result
    {
        $start = Query::start();
        $result = parent::query($sql);
        $elapsed = Query::end($start);

        $this->debugStack->append(new Query($sql, [], [], $elapsed));

        return $result;
    }

    public function exec(string $sql): int|string
    {
        $start = Query::start();
        $result = parent::exec($sql);
        $elapsed = Query::end($start);

        $this->debugStack->append(new Query($sql, [], [], $elapsed));

        return $result;
    }

    public function beginTransaction(): void
    {
        $start = Query::start();
        parent::beginTransaction();
        $elapsed = Query::end($start);

        $this->debugStack->append(new Query('BEGINNING TRANSACTION', [], [], $elapsed));
    }

    public function commit(): void
    {
        $start = Query::start();
        parent::commit();
        $elapsed = Query::end($start);

        $this->debugStack->append(new Query('COMMITTING TRANSACTION', [], [], $elapsed));
    }

    public function rollBack(): void
    {
        $start = Query::start();
        parent::rollBack();
        $elapsed = Query::end($start);

        $this->debugStack->append(new Query('ROLLING BACK TRANSACTION', [], [], $elapsed));
    }
}
