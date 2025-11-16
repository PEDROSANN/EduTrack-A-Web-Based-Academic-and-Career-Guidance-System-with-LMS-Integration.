<?php
// Database connection
$host = "sql210.infinityfree.com";
$user = "if0_40265243"; // change if needed
$pass = "rjL6bzbfrgcc"; // change if needed
$dbname = "if0_40265243_school_portal";

$conn = mysqli_connect($host, $user, $pass, $dbname);

if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}
?>