<?php
// delete_product.php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include 'connection.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['id'];
    $image_path = $_POST['image_path'];
    
    // Delete image file if exists
    if (file_exists($image_path)) {
        unlink($image_path);
    }
    
    // Prepare and execute delete
    $stmt = $connection->prepare("DELETE FROM products WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();
}

// Redirect back to admin panel
header("Location: admin.php");
exit;
?>