<?php
declare(strict_types=1);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function clinic_db_server(): mysqli
{
    $host = getenv('NVP_DB_HOST') ?: '127.0.0.1';
    $username = getenv('NVP_DB_USER') ?: 'root';
    $password = getenv('NVP_DB_PASSWORD');
    $connection = new mysqli($host, $username, $password === false ? '' : $password);
    $connection->set_charset('utf8mb4');
    return $connection;
}

function clinic_db(): mysqli
{
    static $connection = null;

    if ($connection instanceof mysqli) {
        return $connection;
    }

    $host = getenv('NVP_DB_HOST') ?: '127.0.0.1';
    $database = getenv('NVP_DB_NAME') ?: 'nvp_clinic';
    $username = getenv('NVP_DB_USER') ?: 'root';
    $password = getenv('NVP_DB_PASSWORD');

    $connection = new mysqli(
        $host,
        $username,
        $password === false ? '' : $password,
        $database
    );
    $connection->set_charset('utf8mb4');

    return $connection;
}
