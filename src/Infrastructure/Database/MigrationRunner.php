<?php

declare(strict_types=1);

namespace App\Infrastructure\Database;

use PDO;
use RuntimeException;
use Throwable;

final readonly class MigrationRunner
{
    public function __construct(private PDO $db, private string $directory)
    {
    }

    /** @return list<string> */
    public function apply(): array
    {
        $driver = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $folder = match ($driver) {
            'sqlite' => $this->directory,
            'pgsql' => $this->directory . '/pgsql',
            default => throw new RuntimeException("Moteur de migration inconnu : $driver"),
        };
        $files = glob($folder . '/*.sql');
        if (!$files) {
            throw new RuntimeException("Aucune migration disponible pour $driver dans $folder");
        }
        $timestamp = $driver === 'sqlite' ? 'DATETIME' : 'TIMESTAMP';
        $this->db->exec("CREATE TABLE IF NOT EXISTS migrations (
            name VARCHAR(255) PRIMARY KEY, executed_at $timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
        )");
        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            $check = $this->db->prepare('SELECT COUNT(*) FROM migrations WHERE name = ?');
            $check->execute([$name]);
            if ((int) $check->fetchColumn() > 0) {
                continue;
            }

            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException("Migration illisible : $name");
            }
            $this->db->beginTransaction();
            try {
                $this->db->exec($sql);
                $this->db->prepare('INSERT INTO migrations (name) VALUES (?)')->execute([$name]);
                $this->db->commit();
                $applied[] = $name;
            } catch (Throwable $error) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $error;
            }
        }
        return $applied;
    }
}
