<?php
// Badilisha kulingana na details zako halisi
$servername = "localhost"; // host ya database (pata cPanel)
$username   = "root";           // db username
$password   = "1234";        // password ya db
$dbname     = "blacklady";    // db name

$connection = mysqli_connect($servername, $username, $password, $dbname);

// Check connection
if (!$connection) {
    die("Connection failed: " . mysqli_connect_error());
}
?>