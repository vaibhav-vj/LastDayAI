<?php

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_USER = 'root';
const DB_PASS = '';
const DB_NAME = 'lastday_ai';

function getDatabaseConnection(bool $ensureSchema = true): mysqli
{
    mysqli_report(MYSQLI_REPORT_OFF);

    $serverConnection = @new mysqli(DB_HOST, DB_USER, DB_PASS, '', DB_PORT);
    if ($serverConnection->connect_errno) {
        throw new RuntimeException('Database connection failed: ' . $serverConnection->connect_error);
    }

    $serverConnection->set_charset('utf8mb4');

    if ($ensureSchema) {
        $dbName = str_replace('`', '``', DB_NAME);
        if (!$serverConnection->query("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
            $error = $serverConnection->error;
            $serverConnection->close();
            throw new RuntimeException('Could not create database: ' . $error);
        }
    }

    $serverConnection->close();

    $connection = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    if ($connection->connect_errno) {
        throw new RuntimeException('Database selection failed: ' . $connection->connect_error);
    }

    $connection->set_charset('utf8mb4');

    if ($ensureSchema) {
        ensureHistoryTable($connection);
    }

    return $connection;
}

function ensureHistoryTable(mysqli $connection): void
{
    $sql = <<<SQL
CREATE TABLE IF NOT EXISTS analysis_history (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    file_names_json JSON NOT NULL,
    file_count INT UNSIGNED NOT NULL,
    top_topic VARCHAR(255) NOT NULL DEFAULT 'No data',
    used_backup TINYINT(1) NOT NULL DEFAULT 0,
    notice_text TEXT NULL,
    analysis_json LONGTEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL;

    if (!$connection->query($sql)) {
        throw new RuntimeException('Could not create history table: ' . $connection->error);
    }
}
