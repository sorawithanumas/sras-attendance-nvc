<?php
/**
 * Database Configuration (Example)
 * rename this file to database.php and update credentials
 */

define('DB_HOST', 'localhost');
define('DB_NAME', 'your_database_name');  // Replace with DB name
define('DB_USER', 'your_database_user');  // Replace with DB user
define('DB_PASS', 'your_database_password'); // Replace with DB password
define('DB_CHARSET', 'utf8mb4');

define('BASE_URL', '/');  // Subdirectory path if any

function getDB(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            $pdo->exec("SET NAMES utf8mb4");
        } catch (PDOException $e) {
            die('Database Connection Failed: ' . $e->getMessage());
        }
    }
    return $pdo;
}
