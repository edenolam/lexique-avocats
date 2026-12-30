<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use PDO;

final readonly class WriteTransaction
{
    public function __construct(private PDO $connection)
    {
    }

    public function begin(): void
    {
        if ($this->connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $this->connection->exec('BEGIN IMMEDIATE');
            return;
        }
        $this->connection->beginTransaction();
    }

    // PHP 8.3 PDO does not track SQLite transactions opened with BEGIN IMMEDIATE.
    public function commit(): void
    {
        if ($this->connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $this->connection->exec('COMMIT');
            return;
        }
        $this->connection->commit();
    }

    public function rollback(): void
    {
        if ($this->connection->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $this->connection->exec('ROLLBACK');
            return;
        }
        if ($this->connection->inTransaction()) {
            $this->connection->rollBack();
        }
    }
}
