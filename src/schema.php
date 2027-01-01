<?php
declare(strict_types=1);

/**
 * MariaDB only runs sql/schema.sql on an empty database, so an install that
 * already has players gets new tables from here. Runs once per schema change.
 */
function ensure_schema(): void
{
    $sql = (string) file_get_contents(__DIR__ . '/../sql/schema.sql');
    $version = hash('sha256', $sql);
    try {
        if (query("SELECT value FROM meta WHERE name='schema'")->fetchColumn() === $version) {
            return;
        }
    } catch (PDOException) {
        db()->exec('CREATE TABLE IF NOT EXISTS meta (name VARCHAR(32) PRIMARY KEY, value VARCHAR(80) NOT NULL) ENGINE=InnoDB');
    }
    $statements = preg_split('/;\s*\n/', (string) preg_replace('/^\s*--.*$/m', '', $sql));
    foreach ($statements as $statement) {
        if (trim($statement) !== '') {
            db()->exec($statement);
        }
    }
    query("REPLACE INTO meta(name,value) VALUES ('schema',?)", [$version]);
}
