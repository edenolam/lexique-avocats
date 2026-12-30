<?php

declare(strict_types=1);

namespace Tests\Integration\Infrastructure\Database;

use App\Infrastructure\Database\ConnectionFactory;
use App\Infrastructure\Database\MigrationRunner;
use App\Infrastructure\Database\WriteTransaction;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseCompatibilityTest extends TestCase
{
    private PDO $db;

    protected function setUp(): void
    {
        $this->db = ConnectionFactory::create(['dsn' => 'sqlite::memory:', 'user' => null, 'password' => null]);
    }

    public function testOnlyRelativeSqliteFilePathsAreResolved(): void
    {
        self::assertSame('sqlite:/project/var/app.sqlite', ConnectionFactory::resolveDsn('sqlite:var/app.sqlite', '/project'));
        foreach (['sqlite::memory:', 'sqlite:', 'sqlite:/tmp/app.sqlite', 'sqlite:file:test?mode=ro', 'pgsql:host=db;dbname=app'] as $dsn) {
            self::assertSame($dsn, ConnectionFactory::resolveDsn($dsn, '/project'));
        }
    }

    public function testSqliteMigrationsAreOrderedAndRunOnlyOnce(): void
    {
        $folder = dirname(__DIR__, 4) . '/database/migrations';
        $runner = new MigrationRunner($this->db, $folder);
        self::assertSame(1, (int) $this->db->query('PRAGMA foreign_keys')->fetchColumn());
        self::assertSame(array_map('basename', glob($folder . '/*.sql')), $runner->apply());
        $this->db->exec("INSERT INTO users(email,password_hash,role) VALUES('test@example.org','test','client')");
        self::assertSame([], $runner->apply());
        self::assertSame('test@example.org', $this->db->query('SELECT email FROM users')->fetchColumn());
        self::assertSame(0, (int) $this->db->query('SELECT count(*) FROM directory_claims')->fetchColumn());
    }

    public function testFailedMigrationCanBeRetriedWithoutReapplyingPreviousFiles(): void
    {
        $folder = sys_get_temp_dir() . '/lexique-' . bin2hex(random_bytes(8));
        mkdir($folder, 0700);
        try {
            file_put_contents("$folder/001.sql", 'CREATE TABLE first_table(id INTEGER);');
            file_put_contents("$folder/002.sql", 'CREATE TABLE second_table(id INTEGER); INVALID SQL;');
            $runner = new MigrationRunner($this->db, $folder);
            try {
                $runner->apply();
                self::fail('Migration invalide acceptée');
            } catch (PDOException) {
                self::assertFalse($this->db->inTransaction());
            }
            self::assertSame(['001.sql'], $this->db->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN));
            file_put_contents("$folder/002.sql", 'CREATE TABLE second_table(id INTEGER);');
            self::assertSame(['002.sql'], $runner->apply());
        } finally {
            unlink("$folder/001.sql");
            unlink("$folder/002.sql");
            rmdir($folder);
        }
    }

    public function testPgsqlCannotRunSqliteMigrationsWhenItsFolderIsMissing(): void
    {
        $db = $this->createMock(PDO::class);
        $db->method('getAttribute')->with(PDO::ATTR_DRIVER_NAME)->willReturn('pgsql');
        $db->expects(self::never())->method('exec');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('pgsql');
        (new MigrationRunner($db, __DIR__))->apply();
    }

    public function testSqliteCommitAndRollbackOnSameConnection(): void
    {
        $this->db->exec('CREATE TABLE events(id INTEGER)');
        $transaction = new WriteTransaction($this->db);
        $transaction->begin();
        $this->db->exec('INSERT INTO events VALUES(1)');
        $transaction->commit();
        $transaction->begin();
        $this->db->exec('INSERT INTO events VALUES(2)');
        $transaction->rollback();
        self::assertSame([1], $this->db->query('SELECT id FROM events')->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testPgsqlUsesNativePdoTransactions(): void
    {
        $db = $this->createMock(PDO::class);
        $db->method('getAttribute')->willReturn('pgsql');
        $db->expects(self::never())->method('exec');
        $db->expects(self::exactly(2))->method('beginTransaction')->willReturn(true);
        $db->expects(self::once())->method('commit')->willReturn(true);
        $db->method('inTransaction')->willReturn(true);
        $db->expects(self::once())->method('rollBack')->willReturn(true);
        $transaction = new WriteTransaction($db);
        $transaction->begin();
        $transaction->commit();
        $transaction->begin();
        $transaction->rollback();
    }
}
