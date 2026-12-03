<?php
define('DB_SERVER', 'localhost');
define('DB_USERNAME', 'root');  //default username is root for XAMPP
define('DB_PASSWORD', '');// i didn't set password for my XAMPP
define('DB_NAME', 'demo');  //my database name

$conn = mysqli_connect(DB_SERVER, DB_USERNAME, DB_PASSWORD, DB_NAME);  //database connection

if ($conn === false) {  //if database connection fails display error message
    die("ERROR: Could not connect to database. " . mysqli_connect_error());
}
?>
