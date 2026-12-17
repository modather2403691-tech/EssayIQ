<?php
/** Shared EssayIQ MySQL connection. */
$dbHost = getenv('ESSAYIQ_DB_HOST') ?: 'localhost';
$dbName = getenv('ESSAYIQ_DB_NAME') ?: 'essayiq';
$dbUser = getenv('ESSAYIQ_DB_USER') ?: 'root';
$dbPassword = getenv('ESSAYIQ_DB_PASSWORD') ?: '';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($dbHost, $dbUser, $dbPassword, $dbName);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $exception) {
    error_log('EssayIQ database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('EssayIQ could not connect to the database. Check the local database setup.');
}
