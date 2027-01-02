<?php
/**
 * Database Configuration
 * 
 * This file contains the database connection settings for the application.
 */

require_once __DIR__.'/../helpers/database_connection.php';
require_once __DIR__ . '/timezone.php';
initialize_app_timezone();

$conn = app_database_connection();

initialize_app_timezone($conn);

// Return the connection object
return $conn;
