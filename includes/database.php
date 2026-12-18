
<?php

$serverName = $_SERVER['SERVER_NAME'] ?? 'localhost';

if ($serverName === 'localhost' || $serverName === '127.0.0.1') {

    // Local XAMPP Database
    $dbHost = "localhost";
    $dbUser = "root";
    $dbPassword = "";
    $dbName = "essayiq";

} else {

    // InfinityFree Database
    $dbHost = "sql204.infinityfree.com";
    $dbUser = "if0_43721557";
    $dbPassword = "Ks1wzRAmod";
    $dbName = "if0_43721557_Essayiq";

}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {

    $conn = new mysqli(
        $dbHost,
        $dbUser,
        $dbPassword,
        $dbName,
        3306
    );

    $conn->set_charset("utf8mb4");

} catch (mysqli_sql_exception $exception) {

    error_log("EssayIQ database connection failed: " . $exception->getMessage());

    http_response_code(500);
    exit("EssayIQ could not connect to the database.");

}

?>
