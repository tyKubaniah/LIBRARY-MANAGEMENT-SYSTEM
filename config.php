<?php
// config.php
// Central database connection file for the Library Management System

$DB_HOST     = 'localhost';
$DB_NAME     = 'library_management_system_db'; // make sure this database exists
$DB_USER     = 'root'; // default MySQL user in XAMPP
$DB_PASSWORD = '';     // default password is empty
$DB_CHARSET  = 'utf8mb4';

// Data Source Name (DSN)
$dsn = "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=$DB_CHARSET";

// PDO options
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, // show errors
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, // fetch associative arrays
    PDO::ATTR_EMULATE_PREPARES => false, // use real prepared statements
];

try {
    // Create PDO connection
    $pdo = new PDO($dsn, $DB_USER, $DB_PASSWORD, $options);
} catch (PDOException $e) {
    // Stop execution if connection fails
    die("Database connection failed: " . $e->getMessage());
}
?>