<?php
session_start();
if (!isset($_SESSION['is_login']) || $_SESSION['is_login'] !== true || $_SESSION['user_role'] !== 'admin') {
    header('Location: login.php');
    exit();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);
include 'connection.php';

// Cleanup expired pre-order products
$cleanupQuery = "DELETE FROM products WHERE stock_status = 'pre_order' AND pre_order_end_time <= NOW()";
$connection->query($cleanupQuery);

// Fetch categories for dropdown
$categoriesQuery = $connection->query("SELECT id, name FROM category ORDER BY name ASC");
$categoriesList = [];
if ($categoriesQuery->num_rows > 0) {
    while ($catRow = $categoriesQuery->fetch_assoc()) {
        $categoriesList[] = $catRow;
    }
}

// Handle form submission for multiple products and user/category management
$statusMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle user approval
    if (isset($_POST['approve_user_id'])) {
        $userId = $_POST['approve_user_id'];
        $stmt = $connection->prepare("UPDATE users SET status = 'active' WHERE id = ?");
        $stmt->bind_param("i", $userId);
        if ($stmt->execute()) {
            $statusMsg = "User approved successfully.";
        } else {
            $statusMsg = "Error approving user: " . $connection->error;
        }
        $stmt->close();
    }
    // Handle user update
    elseif (isset($_POST['update_user_id'])) {
        $userId = $_POST['update_user_id'];
        $name = trim($_POST['user_name']);
        $email = trim($_POST['user_email']);
        $role = $_POST['user_role'];

        $stmt = $connection->prepare("UPDATE users SET name = ?, email = ?, role = ? WHERE id = ?");
        $stmt->bind_param("sssi", $name, $email, $role, $userId);
        if ($stmt->execute()) {
            $statusMsg = "User updated successfully.";
        } else {
            $statusMsg = "Error updating user: " . $connection->error;
        }
        $stmt->close();
    }
    // Handle user deletion
    elseif (isset($_POST['delete_user_id'])) {
        $userId = $_POST['delete_user_id'];
        $stmt = $connection->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        if ($stmt->execute()) {
            $statusMsg = "User deleted successfully.";
        } else {
            $statusMsg = "Error deleting user: " . $connection->error;
        }
        $stmt->close();
    }
    // Handle category creation
    elseif (isset($_POST['new_category_name'])) {
        $name = trim($_POST['new_category_name']);
        $description = trim($_POST['new_category_description']);

        $stmt = $connection->prepare("INSERT INTO category (name, description) VALUES (?, ?)");
        $stmt->bind_param("ss", $name, $description);
        if ($stmt->execute()) {
            $statusMsg = "Category added successfully.";
        } else {
            $statusMsg = "Error adding category: " . $connection->error;
        }
        $stmt->close();
    }
    // Handle category update
    elseif (isset($_POST['update_category_id'])) {
        $categoryId = $_POST['update_category_id'];
        $name = trim($_POST['category_name']);
        $description = trim($_POST['category_description']);

        $stmt = $connection->prepare("UPDATE category SET name = ?, description = ? WHERE id = ?");
        $stmt->bind_param("ssi", $name, $description, $categoryId);
        if ($stmt->execute()) {
            $statusMsg = "Category updated successfully.";
        } else {
            $statusMsg = "Error updating category: " . $connection->error;
        }
        $stmt->close();
    }
    // Handle category deletion
    elseif (isset($_POST['delete_category_id'])) {
        $categoryId = $_POST['delete_category_id'];
        $stmt = $connection->prepare("DELETE FROM category WHERE id = ?");
        $stmt->bind_param("i", $categoryId);
        if ($stmt->execute()) {
            $statusMsg = "Category deleted successfully.";
        } else {
            $statusMsg = "Error deleting category: " . $connection->error;
        }
        $stmt->close();
    }
    // Check if it's a delete request
    elseif (isset($_POST['delete_id'])) {
        $deleteId = $_POST['delete_id'];
        
        // Get all image paths before deletion
        $imageQuery = $connection->prepare("
            SELECT image_path FROM product_images WHERE product_id = ? 
            UNION 
            SELECT image_path FROM products WHERE id = ? AND image_path IS NOT NULL AND image_path != ''
        ");
        $imageQuery->bind_param("ii", $deleteId, $deleteId);
        $imageQuery->execute();
        $imageResult = $imageQuery->get_result();
        
        // Delete image files
        while ($imageRow = $imageResult->fetch_assoc()) {
            if (!empty($imageRow['image_path']) && file_exists($imageRow['image_path'])) {
                unlink($imageRow['image_path']);
            }
        }
        $imageQuery->close();
        
        // Delete from database
        $deleteStmt = $connection->prepare("DELETE FROM products WHERE id = ?");
        $deleteStmt->bind_param("i", $deleteId);

        if ($deleteStmt->execute()) {
            $statusMsg = "Product and all associated images deleted successfully.";
        } else {
            $statusMsg = "Error deleting product: " . $connection->error;
        }
        $deleteStmt->close();
    }
    // Check if it's an update request
    else if (isset($_POST['update_id'])) {
        $updateId = $_POST['update_id'];
        $name = $_POST['name'];
        $category = $_POST['category'];
        $price = !empty($_POST['price']) ? (float)$_POST['price'] : 0;
        $stockStatus = $_POST['stock_status'];
        $preOrderEndTime = null;
        
        // Handle pre-order end time
        if ($stockStatus === 'pre_order' && !empty($_POST['pre_order_end_time'])) {
            $preOrderEndTime = date('Y-m-d H:i:s', strtotime($_POST['pre_order_end_time']));
        }

        // Handle image update if new images were uploaded
        if (!empty($_FILES['images']['name'][0])) {
            $targetDir = "uploads/";
            if (!file_exists($targetDir)) {
                mkdir($targetDir, 0777, true);
            }

            $uploadedImages = [];
            $allowTypes = array('jpg', 'png', 'jpeg', 'gif', 'webp');

            foreach ($_FILES['images']['name'] as $key => $val) {
                if (!empty($_FILES['images']['name'][$key])) {
                    $fileName = time() . '_' . $key . '_' . basename($_FILES["images"]["name"][$key]);
                    $targetFilePath = $targetDir . $fileName;
                    $fileType = pathinfo($targetFilePath, PATHINFO_EXTENSION);

                    if (in_array(strtolower($fileType), $allowTypes)) {
                        if (move_uploaded_file($_FILES["images"]["tmp_name"][$key], $targetFilePath)) {
                            $uploadedImages[] = $targetFilePath;
                        }
                    }
                }
            }

            // If images were uploaded, update the first one as main image and store others in product_images
            if (!empty($uploadedImages)) {
                $mainImage = $uploadedImages[0];

                // Delete existing additional images before adding new ones
                $deleteImagesStmt = $connection->prepare("DELETE FROM product_images WHERE product_id = ?");
                $deleteImagesStmt->bind_param("i", $updateId);
                $deleteImagesStmt->execute();
                $deleteImagesStmt->close();

                // Update product with new main image
                $updateStmt = $connection->prepare("UPDATE products SET name=?, category_id=?, price=?, stock_status=?, pre_order_end_time=?, image_path=? WHERE id=?");
                $updateStmt->bind_param("sidsssi", $name, $category, $price, $stockStatus, $preOrderEndTime, $mainImage, $updateId);

                if ($updateStmt->execute()) {
                    // Store additional images in product_images table
                    if (count($uploadedImages) > 1) {
                        $imageStmt = $connection->prepare("INSERT INTO product_images (product_id, image_path, is_primary) VALUES (?, ?, ?)");
                        for ($i = 1; $i < count($uploadedImages); $i++) {
                            $isPrimary = ($i === 1) ? 1 : 0; // First additional image as primary backup
                            $imageStmt->bind_param("isi", $updateId, $uploadedImages[$i], $isPrimary);
                            $imageStmt->execute();
                        }
                        $imageStmt->close();
                    }
                    $statusMsg = "Product updated successfully with " . count($uploadedImages) . " images.";
                } else {
                    $statusMsg = "Error updating product: " . $connection->error;
                }
                $updateStmt->close();
            }
        } else {
            // Update without changing images
            $updateStmt = $connection->prepare("UPDATE products SET name=?, category_id=?, price=?, stock_status=?, pre_order_end_time=? WHERE id=?");
            $updateStmt->bind_param("sidssi", $name, $category, $price, $stockStatus, $preOrderEndTime, $updateId);

            if ($updateStmt->execute()) {
                $statusMsg = "Product updated successfully.";
            } else {
                $statusMsg = "Error updating product: " . $connection->error;
            }
            $updateStmt->close();
        }
    }
    // Handle new product creation with multiple images
    else if (isset($_POST['name']) && is_array($_POST['name'])) {
        $names = $_POST['name'];
        $categories = $_POST['category'];
        $prices = $_POST['price'];
        $stockStatuses = $_POST['stock_status'];
        $preOrderEndTimes = $_POST['pre_order_end_time'] ?? [];
        $files = $_FILES['images'];

        $targetDir = "uploads/";
        if (!file_exists($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        $allowTypes = array('jpg', 'png', 'jpeg', 'gif', 'webp');
        $uploadedCount = 0;
        $errorCount = 0;

        // Prepare statements
        $productStmt = $connection->prepare("INSERT INTO products (name, category_id, price, stock_status, pre_order_end_time, image_path) VALUES (?, ?, ?, ?, ?, ?)");
        $imageStmt = $connection->prepare("INSERT INTO product_images (product_id, image_path, is_primary) VALUES (?, ?, ?)");

        for ($i = 0; $i < count($names); $i++) {
            if (!empty(trim($names[$i])) && trim($names[$i]) !== '0' && !empty($categories[$i]) && !empty($stockStatuses[$i])) {

                // Handle price - convert empty to 0
                $priceValue = !empty($prices[$i]) ? (float)$prices[$i] : 0;

                $uploadedImages = [];

                // Upload all images for this product if provided
                if (!empty($files['name'][$i][0])) {
                    foreach ($files['name'][$i] as $key => $val) {
                        if (!empty($files['name'][$i][$key])) {
                            $fileName = time() . '_' . $i . '_' . $key . '_' . basename($files["name"][$i][$key]);
                            $targetFilePath = $targetDir . $fileName;
                            $fileType = pathinfo($targetFilePath, PATHINFO_EXTENSION);

                            if (in_array(strtolower($fileType), $allowTypes)) {
                                if (move_uploaded_file($files["tmp_name"][$i][$key], $targetFilePath)) {
                                    $uploadedImages[] = $targetFilePath;
                                }
                            }
                        }
                    }
                }

                // Handle pre_order_end_time
                $preOrderEndTime = null;
                if ($stockStatuses[$i] === 'pre_order' && !empty($preOrderEndTimes[$i])) {
                    $preOrderEndTime = date('Y-m-d H:i:s', strtotime($preOrderEndTimes[$i]));
                }

                // Use first image as main image, or empty if no images
                $mainImage = !empty($uploadedImages) ? $uploadedImages[0] : '';

                // Insert product
                $productStmt->bind_param("sidsss", $names[$i], $categories[$i], $priceValue, $stockStatuses[$i], $preOrderEndTime, $mainImage);
                if ($productStmt->execute()) {
                    $productId = $connection->insert_id;
                    
                    // Insert additional images
                    if (!empty($uploadedImages) && count($uploadedImages) > 1) {
                        for ($j = 1; $j < count($uploadedImages); $j++) {
                            $isPrimary = ($j === 1) ? 1 : 0; // Mark first additional as primary backup
                            $imageStmt->bind_param("isi", $productId, $uploadedImages[$j], $isPrimary);
                            $imageStmt->execute();
                        }
                    }
                    $uploadedCount++;
                } else {
                    $errorCount++;
                }
            }
        }

        $productStmt->close();
        if (isset($imageStmt)) {
            $imageStmt->close();
        }

        if ($uploadedCount > 0) {
            $statusMsg = "$uploadedCount product(s) uploaded successfully.";
        }
        if ($errorCount > 0) {
            $statusMsg .= " $errorCount product(s) failed to upload.";
        }
        if ($uploadedCount === 0 && $errorCount === 0) {
            $statusMsg = "No products were uploaded. Please check your form data.";
        }
    }
}

// Fetch existing products with their images properly
$productsQuery = $connection->query("
    SELECT
        p.id,
        CASE WHEN p.name = '0' THEN SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(p.image_path, '/', -1), '_', -1), '.', 1) ELSE p.name END AS name,
        p.category_id,
        p.price,
        p.stock_status,
        p.pre_order_end_time,
        p.image_path as main_image_path,
        p.created_at,
        c.name AS category_name
    FROM products p
    LEFT JOIN category c ON p.category_id = c.id
    ORDER BY p.created_at DESC, CASE WHEN p.name = '0' THEN SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(p.image_path, '/', -1), '_', -1), '.', 1) ELSE p.name END ASC
");

// Group products by name and category
$groupedProducts = [];

if ($productsQuery->num_rows > 0) {
    while ($product = $productsQuery->fetch_assoc()) {
        // Fetch all images for this product
        $imageQuery = $connection->prepare("
            SELECT image_path 
            FROM product_images 
            WHERE product_id = ?
            ORDER BY is_primary DESC, id ASC
        ");
        $imageQuery->bind_param("i", $product['id']);
        $imageQuery->execute();
        $imageResult = $imageQuery->get_result();
        
        $allImages = [];
        while ($imageRow = $imageResult->fetch_assoc()) {
            if (!empty($imageRow['image_path'])) {
                $allImages[] = $imageRow['image_path'];
            }
        }
        $imageQuery->close();
        
        // Include main image from products table if it exists
        if (!empty($product['main_image_path'])) {
            array_unshift($allImages, $product['main_image_path']);
        }
        
        // Remove duplicates and ensure we have unique images
        $allImages = array_unique($allImages);
        $product['all_images'] = $allImages;
        
        $category = $product['category_name'] ?? 'Uncategorized';
        $productName = $product['name'];
        
        if (!isset($groupedProducts[$category])) {
            $groupedProducts[$category] = [];
        }
        
        if (!isset($groupedProducts[$category][$productName])) {
            $groupedProducts[$category][$productName] = [];
        }
        
        $groupedProducts[$category][$productName][] = $product;
    }
}

// Fetch pre-orders with countdown information
$preOrdersQuery = $connection->query("
    SELECT po.*, CASE WHEN p.name = '0' THEN SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(p.image_path, '/', -1), '_', -1), '.', 1) ELSE p.name END as product_name,
           COALESCE(p.image_path, pi.image_path) as image_path,
           p.pre_order_end_time,
           TIMESTAMPDIFF(SECOND, NOW(), p.pre_order_end_time) as seconds_remaining
    FROM pre_orders po
    LEFT JOIN products p ON po.product_id = p.id
    LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.is_primary = 1
    WHERE po.status = 'pending' AND p.pre_order_end_time > NOW()
    ORDER BY po.order_date DESC
");

$preOrders = [];
if ($preOrdersQuery->num_rows > 0) {
    while ($row = $preOrdersQuery->fetch_assoc()) {
        $preOrders[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel - Black Lady</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #e91e63;
            --secondary-color: #9c27b0;
            --dark-color: #2c3e50;
            --light-color: #ecf0f1;
            --background-color: #f8f9fa;
            --card-color: #ffffff;
            --success-color: #27ae60;
            --error-color: #e74c3c;
            --warning-color: #f39c12;
            --text-color: #34495e;
            --border-color: #ddd;
            --shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            --hover-shadow: 0 8px 15px rgba(0, 0, 0, 0.1);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: var(--text-color);
            line-height: 1.6;
        }

        .admin-container {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 280px;
            background: rgba(44, 62, 80, 0.95);
            color: white;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
            transition: all 0.3s ease;
            z-index: 1000;
            backdrop-filter: blur(10px);
            border-right: 1px solid rgba(255, 255, 255, 0.1);
        }

        .sidebar-header {
            padding: 25px 20px;
            background: rgba(0, 0, 0, 0.2);
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            text-align: center;
        }

        .sidebar-header h2 {
            color: white;
            font-size: 1.4rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .sidebar-header h2 i {
            color: var(--primary-color);
        }

        .sidebar-menu {
            padding: 20px 0;
        }

        .menu-item {
            padding: 15px 25px;
            display: flex;
            align-items: center;
            color: #bdc3c7;
            text-decoration: none;
            transition: all 0.3s;
            border-left: 4px solid transparent;
            margin: 5px 0;
        }

        .menu-item:hover,
        .menu-item.active {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            border-left-color: var(--primary-color);
            transform: translateX(5px);
        }

        .menu-item i {
            margin-right: 15px;
            font-size: 20px;
            width: 24px;
            text-align: center;
        }

        /* Main Content Styles */
        .main-content {
            flex: 1;
            margin-left: 280px;
            padding: 30px;
            background: var(--background-color);
            min-height: 100vh;
        }

        .header {
            background: white;
            padding: 25px 30px;
            border-radius: 15px;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            color: var(--dark-color);
            font-size: 2rem;
            font-weight: 600;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
            background: var(--light-color);
            padding: 10px 20px;
            border-radius: 50px;
        }

        .user-info img {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid var(--primary-color);
        }

        /* Card Styles */
        .card {
            background: white;
            border-radius: 15px;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
            overflow: hidden;
            transition: transform 0.3s, box-shadow 0.3s;
            border: none;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: var(--hover-shadow);
        }

        .card-header {
            padding: 20px 25px;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .card-header h3 {
            font-size: 1.3rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-body {
            padding: 25px;
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark-color);
            font-size: 14px;
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 15px;
            transition: all 0.3s;
            background: white;
        }

        .form-control:focus {
            border-color: var(--primary-color);
            outline: none;
            box-shadow: 0 0 0 3px rgba(233, 30, 99, 0.1);
            transform: translateY(-2px);
        }

        /* Button Styles */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), #ad1457);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(233, 30, 99, 0.4);
        }

        .btn-secondary {
            background: linear-gradient(135deg, var(--secondary-color), #6a1b9a);
            color: white;
        }

        .btn-secondary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(156, 39, 176, 0.4);
        }

        .btn-success {
            background: linear-gradient(135deg, var(--success-color), #1e8449);
            color: white;
        }

        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(39, 174, 96, 0.4);
        }

        .btn-danger {
            background: linear-gradient(135deg, var(--error-color), #c0392b);
            color: white;
        }

        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.4);
        }

        .btn-sm {
            padding: 8px 15px;
            font-size: 14px;
        }

        /* Alert Styles */
        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 15px;
            border-left: 5px solid;
        }

        .alert-success {
            background: #d5f4e6;
            color: #155724;
            border-left-color: var(--success-color);
        }

        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border-left-color: var(--error-color);
        }

        /* Product Grid */
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 25px;
            margin-top: 20px;
        }

        .product-card {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: var(--shadow);
            transition: all 0.3s;
            position: relative;
            border: 1px solid #eee;
        }

        .product-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--hover-shadow);
        }

        .product-badge {
            position: absolute;
            top: 15px;
            left: 15px;
            background: linear-gradient(135deg, var(--primary-color), #ad1457);
            color: white;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            z-index: 10;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }

        .variant-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: linear-gradient(135deg, var(--secondary-color), #6a1b9a);
            color: white;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            z-index: 10;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.2);
        }

        .product-image {
            height: 220px;
            overflow: hidden;
            position: relative;
            background: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .product-image img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
            transition: transform 0.5s;
            cursor: pointer;
        }

        .product-card:hover .product-image img {
            transform: scale(1.1);
        }

        .all-images {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 15px 0;
            justify-content: center;
            padding: 0 10px;
        }

        .image-thumb {
            width: 80px;
            height: 80px;
            border-radius: 8px;
            overflow: hidden;
            border: 2px solid #eee;
            cursor: pointer;
            transition: all 0.3s;
            background: #f8f9fa;
        }

        .image-thumb:hover {
            transform: scale(1.1);
            border-color: var(--primary-color);
        }

        .image-thumb img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .image-thumb.active {
            border-color: var(--primary-color);
            box-shadow: 0 2px 8px rgba(233, 30, 99, 0.3);
        }

        .product-info {
            padding: 20px;
        }

        .product-title {
            font-weight: 700;
            margin-bottom: 8px;
            color: var(--dark-color);
            font-size: 16px;
            line-height: 1.4;
        }

        .product-category {
            font-size: 14px;
            color: #7f8c8d;
            margin-bottom: 10px;
            font-weight: 500;
        }

        .product-price {
            font-weight: 700;
            color: var(--primary-color);
            font-size: 20px;
            margin: 15px 0;
        }

        .product-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #eee;
            font-size: 13px;
            color: #95a5a6;
        }

        .product-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }

        .view-more-btn {
            background: linear-gradient(135deg, var(--secondary-color), #6a1b9a);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
            margin-top: 10px;
            width: 100%;
        }

        .view-more-btn:hover {
            background: linear-gradient(135deg, #8e24aa, #5e35b1);
        }

        /* Image Gallery Modal */
        .image-gallery-modal {
            display: none;
            position: fixed;
            z-index: 1050;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.9);
            backdrop-filter: blur(5px);
        }

        .image-gallery-content {
            position: relative;
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .gallery-main-image {
            max-width: 90%;
            max-height: 70vh;
            object-fit: contain;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
        }

        .gallery-nav {
            position: absolute;
            top: 50%;
            width: 100%;
            display: flex;
            justify-content: space-between;
            padding: 0 20px;
            transform: translateY(-50%);
            z-index: 10;
        }

        .gallery-nav-btn {
            background: rgba(0, 0, 0, 0.7);
            color: white;
            border: none;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            font-size: 20px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        }

        .gallery-nav-btn:hover {
            background: rgba(0, 0, 0, 0.9);
            transform: scale(1.1);
        }

        .gallery-thumbnails {
            display: flex;
            gap: 10px;
            margin-top: 20px;
            max-width: 90%;
            overflow-x: auto;
            padding: 10px;
        }

        .gallery-thumb {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 5px;
            cursor: pointer;
            border: 2px solid transparent;
            transition: all 0.3s;
        }

        .gallery-thumb.active {
            border-color: var(--primary-color);
            transform: scale(1.1);
        }

        .gallery-counter {
            color: white;
            font-size: 18px;
            margin-top: 15px;
            background: rgba(0, 0, 0, 0.7);
            padding: 10px 20px;
            border-radius: 20px;
        }

        .gallery-product-info {
            padding: 1.5rem;
            border-top: 1px solid #eee;
            background: #f8f9fa;
            border-radius: 0 0 var(--border-radius) var(--border-radius);
        }

        .gallery-product-info h3 {
            margin-bottom: 0.5rem;
            font-size: 1.5rem;
        }

        .gallery-product-actions {
            display: flex;
            gap: 1rem;
            margin-top: 1rem;
            flex-wrap: wrap;
        }

        .gallery-product-actions .action-btn {
            flex: 1;
            min-width: 120px;
        }

        /* Form Entry Styles */
        .product-entry {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 10px;
            margin-bottom: 25px;
            border: 2px dashed #ddd;
            position: relative;
            transition: all 0.3s;
        }

        .product-entry:hover {
            border-color: var(--primary-color);
            background: #f0f3ff;
        }

        .remove-entry {
            position: absolute;
            top: 15px;
            right: 15px;
            background: var(--error-color);
            color: white;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 16px;
            transition: all 0.3s;
        }

        .remove-entry:hover {
            transform: scale(1.1);
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.4);
        }

        /* Multiple Image Upload Styles */
        .image-upload-container {
            border: 2px dashed #ccc;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            background: #fafafa;
            transition: all 0.3s;
        }

        .image-upload-container:hover {
            border-color: var(--primary-color);
            background: #f0f3ff;
        }

        .image-preview {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 15px;
        }

        .image-preview-item {
            position: relative;
            width: 80px;
            height: 80px;
            border-radius: 8px;
            overflow: hidden;
            border: 2px solid #eee;
        }

        .image-preview-item img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .image-preview-remove {
            position: absolute;
            top: 2px;
            right: 2px;
            background: var(--error-color);
            color: white;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            cursor: pointer;
        }

        /* Tabs */
        .tabs {
            display: flex;
            background: white;
            border-radius: 10px;
            padding: 5px;
            margin-bottom: 30px;
            box-shadow: var(--shadow);
        }

        .tab {
            padding: 15px 30px;
            cursor: pointer;
            font-weight: 600;
            color: #7f8c8d;
            border-radius: 8px;
            transition: all 0.3s;
            text-align: center;
            flex: 1;
        }

        .tab.active {
            background: linear-gradient(135deg, var(--primary-color), #ad1457);
            color: white;
            box-shadow: 0 5px 15px rgba(233, 30, 99, 0.3);
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
            animation: fadeIn 0.5s;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            transition: all 0.3s;
            border-left: 5px solid var(--primary-color);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--hover-shadow);
        }

        .stat-icon {
            width: 70px;
            height: 70px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 28px;
            margin-right: 20px;
            background: linear-gradient(135deg, var(--primary-color), #ad1457);
            color: white;
        }

        .stat-info h3 {
            font-size: 28px;
            margin-bottom: 5px;
            color: var(--dark-color);
        }

        .stat-info p {
            color: #7f8c8d;
            font-size: 14px;
            font-weight: 500;
        }

        /* Responsive Styles */
        @media (max-width: 1200px) {
            .sidebar {
                width: 250px;
            }
            .main-content {
                margin-left: 250px;
            }
        }

        @media (max-width: 992px) {
            .sidebar {
                width: 80px;
            }
            .sidebar .menu-text {
                display: none;
            }
            .main-content {
                margin-left: 80px;
            }
            .product-grid {
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            }
        }

        @media (max-width: 768px) {
            .sidebar {
                width: 0;
                transform: translateX(-100%);
            }
            .sidebar.active {
                width: 280px;
                max-width: 85%;
                transform: translateX(0);
            }
            .main-content {
                padding: 20px;
                margin-left: 0 !important;
                padding-top: 80px;
            }
            .header {
                flex-direction: column;
                gap: 20px;
                text-align: center;
                padding-top: 60px;
            }
            .tabs {
                flex-direction: column;
            }
            .stats-grid {
                grid-template-columns: 1fr;
            }
            .gallery-nav {
                padding: 0 10px;
            }
            .gallery-nav-btn {
                width: 40px;
                height: 40px;
                font-size: 16px;
            }
            .sidebar.active {
                width: 100%;
                max-width: 320px;
            }
        }

        @media (max-width: 480px) {
            .main-content {
                padding: 20px;
                margin-left: 0 !important;
                padding-top: 80px;
            }
            .sidebar {
                width: 0;
                transform: translateX(-100%);
            }
            .sidebar.active {
                width: 280px;
                max-width: 85%;
                transform: translateX(0);
            }
            .product-grid {
                grid-template-columns: 1fr;
            }
            .header {
                flex-direction: column;
                gap: 20px;
                text-align: center;
                padding-top: 60px;
            }
            .tabs {
                flex-direction: column;
            }
            .stats-grid {
                grid-template-columns: 1fr;
            }
            .gallery-nav {
                padding: 0 10px;
            }
            .gallery-nav-btn {
                width: 40px;
                height: 40px;
                font-size: 16px;
            }
        }

        @media (max-width: 480px) {
            .main-content {
                padding: 15px;
            }
            .card-body {
                padding: 20px;
            }
            .product-actions {
                flex-direction: column;
            }
            .gallery-thumb {
                width: 80px;
                height: 80px;
            }
        }

        /* Mobile Menu Toggle */
        .menu-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1100;
            background: linear-gradient(135deg, var(--primary-color), #ad1457);
            color: white;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            cursor: pointer;
            box-shadow: 0 4px 15px rgba(233, 30, 99, 0.4);
            transition: all 0.3s;
        }

        .menu-toggle:hover {
            transform: scale(1.1);
            box-shadow: 0 6px 20px rgba(233, 30, 99, 0.5);
        }

        .menu-toggle.active {
            background: linear-gradient(135deg, #c2185b, #880e4f);
        }

        /* Sidebar Overlay */
        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1050;
            opacity: 0;
            transition: opacity 0.3s ease;
            backdrop-filter: blur(3px);
        }

        .sidebar-overlay.active {
            display: block;
            opacity: 1;
        }

        /* Mobile sidebar open state */
        @media (max-width: 992px) {
            .sidebar.active {
                transform: translateX(0);
                box-shadow: 5px 0 25px rgba(0, 0, 0, 0.3);
            }
        }
    </style>
</head>
<body>
    

        <!-- Main Content -->
        <div class="main-content">
            <div class="header">
                <h1>Product Management Dashboard</h1>
                <div class="user-info">
                    <img src="https://ui-avatars.com/api/?name=Admin+User&background=667eea&color=fff" alt="Admin User">
                    <span>Welcome, Admin</span>
                    <a href="login.php"> Logout</a>
                </div>
            </div>

            <!-- Stats Overview -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-box"></i>
                    </div>
                    <div class="stat-info">
                        <?php
                        $totalProductsQuery = $connection->query("SELECT COUNT(*) as total FROM products");
                        $totalProducts = $totalProductsQuery->fetch_assoc()['total'];
                        ?>
                        <h3><?php echo $totalProducts; ?></h3>
                        <p>Total Products</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-layer-group"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo count($categoriesList); ?></h3>
                        <p>Categories</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">
                        <i class="fas fa-shopping-cart"></i>
                    </div>
                    <div class="stat-info">
                        <h3><?php echo count($preOrders); ?></h3>
                        <p>Active Pre-Orders</p>
                    </div>
                </div>
            </div>

            <?php if (!empty($statusMsg)): ?>
                <div class="alert <?php echo strpos($statusMsg, 'failed') !== false || strpos($statusMsg, 'error') !== false ? 'alert-error' : 'alert-success'; ?>">
                    <i class="fas <?php echo strpos($statusMsg, 'failed') !== false || strpos($statusMsg, 'error') !== false ? 'fa-exclamation-circle' : 'fa-check-circle'; ?>"></i>
                    <?php echo $statusMsg; ?>
                </div>
            <?php endif; ?>

            <!-- Tabs -->
            <div class="tabs">
                <div class="tab active" data-tab="add-product">Add Product</div>
                <div class="tab" data-tab="products">Manage Products</div>
                <div class="tab" data-tab="pre-orders">Pre-Orders (<?php echo count($preOrders); ?>)</div>
                <div class="tab" data-tab="users">User Management</div>
                <div class="tab" data-tab="categories">Category Management</div>
            </div>

            <!-- Add Product Tab -->
            <div class="tab-content active" id="add-product">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-plus-circle"></i> Add New Products</h3>
                    </div>
                    <div class="card-body">
                        <form action="" method="post" enctype="multipart/form-data" id="product-form">
                            <div id="product-entries">
                                <div class="product-entry">
                                    <span class="remove-entry" onclick="removeEntry(this)"><i class="fas fa-times"></i></span>

                                    <div class="form-group">
                                        <label>Product Name</label>
                                        <input type="text" class="form-control" name="name[]" required placeholder="Enter product name">
                                    </div>

                                    <div class="form-group">
                                        <label>Category</label>
                                        <select class="form-control" name="category[]" required>
                                            <option value="">-- Select Category --</option>
                                            <?php foreach ($categoriesList as $cat): ?>
                                                <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label>Price (Tsh) <small style="color: #666;">(optional)</small></label>
                                        <input type="number" class="form-control" name="price[]" min="0" step="0.01" placeholder="0.00">
                                    </div>

                                    <div class="form-group">
                                        <label>Stock Status</label>
                                        <select class="form-control" name="stock_status[]" required onchange="togglePreOrderEndTime(this)">
                                            <option value="in_stock">In Stock</option>
                                            <option value="pre_order">Pre-Order</option>
                                        </select>
                                    </div>

                                    <div class="form-group pre-order-end-time" style="display: none;">
                                        <label>Pre-Order End Time</label>
                                        <input type="datetime-local" class="form-control" name="pre_order_end_time[]">
                                        <small style="color: #666; font-size: 12px;">Set when the pre-order period should end</small>
                                    </div>

                                    <div class="form-group">
                                        <label>Product Images (Multiple images allowed)</label>
                                        <div class="image-upload-container">
                                            <input type="file" class="form-control" name="images[0][]" accept="image/*" multiple required 
                                                   onchange="previewImages(this)" data-index="0">
                                            <small style="color: #666; display: block; margin-top: 10px;">
                                                Select multiple images by holding Ctrl or dragging multiple files
                                            </small>
                                            <div class="image-preview" id="image-preview-0"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div style="display: flex; gap: 15px; margin-top: 30px;">
                                <button type="button" class="btn btn-secondary" onclick="addProductEntry()">
                                    <i class="fas fa-plus"></i> Add Another Product
                                </button>

                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-cloud-upload-alt"></i> Upload Products
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Manage Products Tab -->
            <div class="tab-content" id="products">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-box-open"></i> Existing Products</h3>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($groupedProducts)): ?>
                            <?php foreach ($groupedProducts as $category => $productsByName): ?>
                                <h3 style="margin: 30px 0 20px; padding-bottom: 10px; border-bottom: 2px solid #eee; color: var(--dark-color);">
                                    <?php echo htmlspecialchars($category); ?> 
                                    <span style="background: #eee; padding: 2px 10px; border-radius: 20px; font-size: 14px;">
                                        <?php echo count($productsByName); ?> products
                                    </span>
                                </h3>
                                
                                <div class="product-grid">
                                    <?php foreach ($productsByName as $productName => $products): ?>
                                        <?php 
                                        // Get the first product as the main display
                                        $mainProduct = $products[0];
                                        $stockBadge = ($mainProduct['stock_status'] == 'pre_order') ? 
                                            '<span class="product-badge">Pre-Order</span>' : 
                                            '<span class="product-badge" style="background: var(--success-color);">In Stock</span>';
                                        $variantCount = count($products);
                                        $variantBadge = $variantCount > 1 ? 
                                            '<span class="variant-badge">' . $variantCount . ' variants</span>' : '';

                                        // Get all unique images from all variants
                                        $allProductImages = [];
                                        foreach ($products as $product) {
                                            if (!empty($product['all_images']) && is_array($product['all_images'])) {
                                                $allProductImages = array_merge($allProductImages, $product['all_images']);
                                            }
                                        }
                                        $allProductImages = array_unique(array_filter($allProductImages));
                                        $mainImage = !empty($allProductImages) ? $allProductImages[0] : 'https://via.placeholder.com/300x200?text=No+Image';
                                        ?>

                                        <div class="product-card">
                                            <?php echo $stockBadge; ?>
                                            <?php echo $variantBadge; ?>
                                            
                                            <div class="product-image">
                                                <img src="<?php echo $mainImage; ?>" 
                                                     alt="<?php echo htmlspecialchars($mainProduct['name']); ?>" 
                                                     onerror="this.src='https://via.placeholder.com/300x200?text=No+Image'"
                                                     onclick="openImageGallery('<?php echo htmlspecialchars($productName); ?>')">
                                            </div>
                                            
                                            <?php if (!empty($allProductImages) && count($allProductImages) > 1): ?>
                                                <div class="all-images">
                                                    <?php 
                                                    $displayCount = min(4, count($allProductImages));
                                                    for ($i = 0; $i < $displayCount; $i++): 
                                                        if (isset($allProductImages[$i])): ?>
                                                            <div class="image-thumb <?php echo $i === 0 ? 'active' : ''; ?>" 
                                                                 onclick="changeProductImage(this, '<?php echo htmlspecialchars($productName); ?>', <?php echo $i; ?>)">
                                                                <img src="<?php echo $allProductImages[$i]; ?>" 
                                                                     alt="Image <?php echo $i + 1; ?>" 
                                                                     onerror="this.style.display='none'">
                                                            </div>
                                                        <?php endif;
                                                    endfor; 
                                                    
                                                    if (count($allProductImages) > 4): ?>
                                                        <div class="image-thumb" style="background: #f0f0f0; display: flex; align-items: center; justify-content: center; font-weight: bold; color: #666;">
                                                            +<?php echo count($allProductImages) - 4; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endif; ?>
                                            
                                            <div class="product-info">
                                                <div class="product-title"><?php echo htmlspecialchars($mainProduct['name']); ?></div>
                                                <div class="product-category"><?php echo htmlspecialchars($category); ?></div>
                                                <div class="product-price"><?php echo $mainProduct['price'] > 0 ? 'Tsh ' . number_format($mainProduct['price']) : 'Price on request'; ?></div>
                                                
                                                <?php if ($mainProduct['stock_status'] === 'pre_order' && $mainProduct['pre_order_end_time']): ?>
                                                    <div style="margin: 10px 0; padding: 10px; background: #f8f9fa; border-radius: 5px; text-align: center;">
                                                        <small style="color: #e91e63; font-weight: 600;">
                                                            Pre-order ends: <?php echo date('M d, Y H:i', strtotime($mainProduct['pre_order_end_time'])); ?>
                                                        </small>
                                                    </div>
                                                <?php endif; ?>
                                                
                                                <div class="product-meta">
                                                    <span><i class="far fa-calendar"></i> <?php echo date('M d, Y', strtotime($mainProduct['created_at'])); ?></span>
                                                    <span><i class="fas fa-tag"></i> #<?php echo $mainProduct['id']; ?></span>
                                                </div>
                                                
                                                <?php if ($variantCount > 1): ?>
                                                    <button class="view-more-btn" onclick="showVariants('<?php echo htmlspecialchars($productName); ?>')">
                                                        <i class="fas fa-eye"></i> View All Variants (<?php echo $variantCount; ?>)
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <div class="product-actions">
                                                    <button class="btn btn-success btn-sm" 
                                                            onclick="openEditModal(<?php echo $mainProduct['id']; ?>, 
                                                            '<?php echo addslashes($mainProduct['name']); ?>', 
                                                            <?php echo $mainProduct['category_id']; ?>, 
                                                            <?php echo $mainProduct['price']; ?>, 
                                                            '<?php echo $mainProduct['stock_status']; ?>', 
                                                            '<?php echo $mainProduct['pre_order_end_time'] ?? ''; ?>')">
                                                        <i class="fas fa-edit"></i> Edit
                                                    </button>
                                                    <form action="" method="post" onsubmit="return confirm('Are you sure you want to delete this product and all its images?')" style="margin: 0;">
                                                        <input type="hidden" name="delete_id" value="<?php echo $mainProduct['id']; ?>">
                                                        <button type="submit" class="btn btn-danger btn-sm">
                                                            <i class="fas fa-trash"></i> Delete
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div style="text-align: center; padding: 60px 20px; color: #7f8c8d;">
                                <i class="fas fa-box-open" style="font-size: 80px; margin-bottom: 20px; opacity: 0.3;"></i>
                                <h3>No Products Found</h3>
                                <p>Get started by adding your first product using the "Add Product" tab</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Pre-Orders Tab -->
            <div class="tab-content" id="pre-orders">
                <div class="card">
                    <div class="card-header">
                        <h3><i class="fas fa-clock"></i> Active Pre-Orders</h3>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($preOrders)): ?>
                            <?php foreach ($preOrders as $preOrder): ?>
                                <div class="pre-order-card" style="background: white; border-radius: 15px; padding: 20px; margin-bottom: 25px; box-shadow: var(--shadow);">
                                    <div style="display: flex; justify-content: between; align-items: center; margin-bottom: 20px;">
                                        <h4 style="color: var(--dark-color);">Pre-Order #<?php echo $preOrder['id']; ?></h4>
                                        <span style="background: linear-gradient(135deg, var(--primary-color), #ad1457); color: white; padding: 5px 15px; border-radius: 20px; font-size: 12px; font-weight: 600;">
                                            <?php echo ucfirst($preOrder['payment_option']); ?> Payment
                                        </span>
                                    </div>
                                    
                                    <div style="display: grid; grid-template-columns: 120px 1fr; gap: 20px; align-items: start;">
                                        <div style="width: 120px; height: 120px; border-radius: 10px; overflow: hidden;">
                                            <img src="<?php echo $preOrder['image_path']; ?>" alt="<?php echo $preOrder['product_name']; ?>" style="width: 100%; height: 100%; object-fit: cover;" onerror="this.src='https://via.placeholder.com/120x120?text=No+Image'">
                                        </div>
                                        <div>
                                            <h4 style="color: var(--dark-color); margin-bottom: 15px;"><?php echo $preOrder['product_name']; ?></h4>
                                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 20px;">
                                                <div><strong>Customer:</strong> <?php echo $preOrder['customer_name']; ?></div>
                                                <div><strong>Phone:</strong> <?php echo $preOrder['customer_phone']; ?></div>
                                                <div><strong>Location:</strong> <?php echo $preOrder['customer_location']; ?></div>
                                                <div><strong>Amount Paid:</strong> Tsh <?php echo number_format($preOrder['amount']); ?></div>
                                            </div>

                                            <div class="countdown-container" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 15px; padding: 25px; margin: 25px 0; box-shadow: var(--shadow); color: white;">
                                                <div class="countdown-header">
                                                    <h3><i class="fas fa-clock"></i> Pre-Order Countdown</h3>
                                                    <p>Time remaining until this pre-order expires</p>
                                                </div>
                                                <div class="countdown-timer" id="countdown-<?php echo $preOrder['id']; ?>">
                                                    <div class="countdown-item">
                                                        <div class="countdown-number" id="days-<?php echo $preOrder['id']; ?>">00</div>
                                                        <div class="countdown-label">Days</div>
                                                    </div>
                                                    <div class="countdown-item">
                                                        <div class="countdown-number" id="hours-<?php echo $preOrder['id']; ?>">00</div>
                                                        <div class="countdown-label">Hours</div>
                                                    </div>
                                                    <div class="countdown-item">
                                                        <div class="countdown-number" id="minutes-<?php echo $preOrder['id']; ?>">00</div>
                                                        <div class="countdown-label">Minutes</div>
                                                    </div>
                                                    <div class="countdown-item">
                                                        <div class="countdown-number" id="seconds-<?php echo $preOrder['id']; ?>">00</div>
                                                        <div class="countdown-label">Seconds</div>
                                                    </div>
                                                </div>
                                                <div style="text-align: center; margin-top: 20px; padding: 15px; background: rgba(255, 255, 255, 0.2); border-radius: 10px;">
                                                    <p style="margin: 0; font-weight: 600;" id="status-<?php echo $preOrder['id']; ?>">Pre-order is active</p>
                                                </div>
                                            </div>

                                            <div style="display: flex; justify-content: space-between; margin-top: 20px; padding-top: 15px; border-top: 1px solid rgba(255, 255, 255, 0.3); font-size: 13px;">
                                                <span><i class="far fa-calendar"></i> Ordered: <?php echo date('M d, Y H:i', strtotime($preOrder['order_date'])); ?></span>
                                                <span><i class="far fa-clock"></i> Expires: <?php echo date('M d, Y H:i', strtotime($preOrder['pre_order_end_time'])); ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div style="text-align: center; padding: 60px 20px; color: #7f8c8d;">
                                <i class="fas fa-clock" style="font-size: 80px; margin-bottom: 20px; opacity: 0.3;"></i>
                                <h3>No Active Pre-Orders</h3>
                                <p>When customers place pre-orders, they will appear here with countdown timers</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Image Gallery Modal -->
    <div id="imageGalleryModal" class="image-gallery-modal">
        <div class="image-gallery-content">
            <span class="close" style="position: absolute; top: 20px; right: 30px; color: white; font-size: 35px; z-index: 1001; cursor: pointer;" onclick="closeImageGallery()">&times;</span>
            
            <div class="gallery-nav">
                <button class="gallery-nav-btn" onclick="changeGalleryImage(-1)">
                    <i class="fas fa-chevron-left"></i>
                </button>
                <button class="gallery-nav-btn" onclick="changeGalleryImage(1)">
                    <i class="fas fa-chevron-right"></i>
                </button>
            </div>
            
            <img id="galleryMainImg" src="" alt="" class="gallery-main-image">
            <div id="galleryCounter" class="gallery-counter"></div>

            <div class="gallery-product-info" id="galleryProductInfo" style="display: none;">
                <h3 id="galleryProductName"></h3>
                <p id="galleryProductCategory" class="product-category"></p>
                <p id="galleryProductPrice" class="product-price"></p>
                <div class="quantity-selector" style="display: flex; align-items: center; gap: 0.5rem; margin: 1rem 0;">
                    <label for="galleryQuantity" style="font-size: 0.9rem; font-weight: 500;">Qty:</label>
                    <input type="number" id="galleryQuantity" min="1" value="1" style="width: 60px; padding: 0.5rem; border: 1px solid #ddd; border-radius: 4px; text-align: center;">
                </div>
                <div class="gallery-product-actions" id="galleryProductActions">
                    <!-- Actions will be dynamically inserted here -->
                </div>
            </div>

            <div id="galleryThumbnails" class="gallery-thumbnails"></div>
        </div>
    </div>

    <!-- Edit Product Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeEditModal()">&times;</span>
            <h2 style="margin-bottom: 25px; color: var(--dark-color);"><i class="fas fa-edit"></i> Edit Product</h2>
            <form action="" method="post" enctype="multipart/form-data">
                <input type="hidden" name="update_id" id="edit_id">

                <div class="form-group">
                    <label>Product Name</label>
                    <input type="text" class="form-control" name="name" id="edit_name" required>
                </div>

                <div class="form-group">
                    <label>Category</label>
                    <select class="form-control" name="category" id="edit_category" required>
                        <option value="">-- Select Category --</option>
                        <?php foreach ($categoriesList as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label>Price (Tsh) <small style="color: #666;">(optional)</small></label>
                    <input type="number" class="form-control" name="price" id="edit_price" min="0" step="0.01">
                </div>

                <div class="form-group">
                    <label>Stock Status</label>
                    <select class="form-control" name="stock_status" id="edit_stock_status" required onchange="toggleEditPreOrderEndTime()">
                        <option value="in_stock">In Stock</option>
                        <option value="pre_order">Pre-Order</option>
                    </select>
                </div>

                <div class="form-group" id="edit_pre_order_time" style="display: none;">
                    <label>Pre-Order End Time</label>
                    <input type="datetime-local" class="form-control" name="pre_order_end_time" id="edit_pre_order_end_time">
                </div>

                <div class="form-group">
                    <label>Upload New Images (Multiple images allowed - will replace current images)</label>
                    <div class="image-upload-container">
                        <input type="file" class="form-control" name="images[]" accept="image/*" multiple>
                        <small style="color: #666; display: block; margin-top: 10px;">
                            Select multiple images to replace current images
                        </small>
                    </div>
                </div>

                <div style="display: flex; gap: 15px; margin-top: 30px;">
                    <button type="button" class="btn" style="background: #95a5a6; color: white; flex: 1;" onclick="closeEditModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" style="flex: 1;">
                        <i class="fas fa-save"></i> Update Product
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div id="editUserModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeEditUserModal()">&times;</span>
            <h2 style="margin-bottom: 25px; color: var(--dark-color);"><i class="fas fa-user-edit"></i> Edit User</h2>
            <form action="" method="post">
                <input type="hidden" name="update_user_id" id="edit_user_id">

                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" class="form-control" name="user_name" id="edit_user_name" required>
                </div>

                <div class="form-group">
                    <label>Email</label>
                    <input type="email" class="form-control" name="user_email" id="edit_user_email" required>
                </div>

                <div class="form-group">
                    <label>Role</label>
                    <select class="form-control" name="user_role" id="edit_user_role" required>
                        <option value="user">User</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>

                <div style="display: flex; gap: 15px; margin-top: 30px;">
                    <button type="button" class="btn" style="background: #95a5a6; color: white; flex: 1;" onclick="closeEditUserModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" style="flex: 1;">
                        <i class="fas fa-save"></i> Update User
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Category Modal -->
    <div id="editCategoryModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeEditCategoryModal()">&times;</span>
            <h2 style="margin-bottom: 25px; color: var(--dark-color);"><i class="fas fa-edit"></i> Edit Category</h2>
            <form action="" method="post">
                <input type="hidden" name="update_category_id" id="edit_category_id">

                <div class="form-group">
                    <label>Category Name</label>
                    <input type="text" class="form-control" name="category_name" id="edit_category_name" required>
                </div>

                <div class="form-group">
                    <label>Category Description</label>
                    <textarea class="form-control" name="category_description" id="edit_category_description" rows="3"></textarea>
                </div>

                <div style="display: flex; gap: 15px; margin-top: 30px;">
                    <button type="button" class="btn" style="background: #95a5a6; color: white; flex: 1;" onclick="closeEditCategoryModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-primary" style="flex: 1;">
                        <i class="fas fa-save"></i> Update Category
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- User Management Tab -->
    <div class="tab-content" id="users">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-users"></i> User Management</h3>
            </div>
            <div class="card-body">
                <?php
                $usersQuery = $connection->query("SELECT * FROM users ORDER BY created_at DESC");
                $users = [];
                if ($usersQuery->num_rows > 0) {
                    while ($user = $usersQuery->fetch_assoc()) {
                        $users[] = $user;
                    }
                }
                ?>

                <div class="product-grid" style="grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));">
                    <?php foreach ($users as $user): ?>
                        <div class="product-card" style="padding: 20px;">
                            <div class="product-info">
                                <div class="product-title"><?php echo htmlspecialchars($user['name']); ?></div>
                                <div class="product-category"><?php echo htmlspecialchars($user['email']); ?></div>
                                <div class="product-price">
                                    Role: <?php echo ucfirst($user['role']); ?> |
                                    Status: <span style="color: <?php echo $user['status'] === 'active' ? '#28a745' : '#ffc107'; ?>">
                                        <?php echo ucfirst($user['status']); ?>
                                    </span>
                                </div>
                                <div class="product-meta">
                                    <span><i class="far fa-calendar"></i> <?php echo date('M d, Y', strtotime($user['created_at'])); ?></span>
                                </div>

                                <div class="product-actions" style="margin-top: 20px;">
                                    <?php if ($user['status'] === 'pending'): ?>
                                        <form action="" method="post" style="margin: 0;">
                                            <input type="hidden" name="approve_user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" class="btn btn-success btn-sm">
                                                <i class="fas fa-check"></i> Approve
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <button class="btn btn-primary btn-sm"
                                            onclick="openEditUserModal(<?php echo $user['id']; ?>, '<?php echo addslashes($user['name']); ?>', '<?php echo addslashes($user['email']); ?>', '<?php echo $user['role']; ?>')">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>

                                    <?php if ($user['id'] !== $_SESSION['user_id']): ?>
                                        <form action="" method="post" onsubmit="return confirm('Are you sure you want to delete this user?')" style="margin: 0;">
                                            <input type="hidden" name="delete_user_id" value="<?php echo $user['id']; ?>">
                                            <button type="submit" class="btn btn-danger btn-sm">
                                                <i class="fas fa-trash"></i> Delete
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if (empty($users)): ?>
                    <div style="text-align: center; padding: 60px 20px; color: #7f8c8d;">
                        <i class="fas fa-users" style="font-size: 80px; margin-bottom: 20px; opacity: 0.3;"></i>
                        <h3>No Users Found</h3>
                        <p>Users will appear here once they register</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Category Management Tab -->
    <div class="tab-content" id="categories">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-layer-group"></i> Category Management</h3>
            </div>
            <div class="card-body">
                <!-- Add New Category Form -->
                <div class="card" style="margin-bottom: 30px;">
                    <div class="card-header">
                        <h3><i class="fas fa-plus-circle"></i> Add New Category</h3>
                    </div>
                    <div class="card-body">
                        <form action="" method="post">
                            <div class="form-group">
                                <label>Category Name</label>
                                <input type="text" class="form-control" name="new_category_name" required placeholder="Enter category name">
                            </div>

                            <div class="form-group">
                                <label>Category Description</label>
                                <textarea class="form-control" name="new_category_description" rows="3" placeholder="Enter category description"></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Add Category
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Existing Categories -->
                <div class="product-grid" style="grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));">
                    <?php foreach ($categoriesList as $category): ?>
                        <div class="product-card" style="padding: 20px;">
                            <div class="product-info">
                                <div class="product-title"><?php echo htmlspecialchars($category['name']); ?></div>
                                <div class="product-category"><?php echo htmlspecialchars($category['description'] ?? 'No description'); ?></div>

                                <?php
                                // Count products in this category
                                $countQuery = $connection->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ?");
                                $countQuery->bind_param("i", $category['id']);
                                $countQuery->execute();
                                $countResult = $countQuery->get_result();
                                $productCount = $countResult->fetch_assoc()['count'];
                                $countQuery->close();
                                ?>

                                <div class="product-price">
                                    Products: <?php echo $productCount; ?>
                                </div>

                                <div class="product-actions" style="margin-top: 20px;">
                                    <button class="btn btn-primary btn-sm"
                                            onclick="openEditCategoryModal(<?php echo $category['id']; ?>, '<?php echo addslashes($category['name']); ?>', '<?php echo addslashes($category['description'] ?? ''); ?>')">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>

                                    <form action="" method="post" onsubmit="return confirm('Are you sure you want to delete this category? All products in this category will be affected.')" style="margin: 0;">
                                        <input type="hidden" name="delete_category_id" value="<?php echo $category['id']; ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if (empty($categoriesList)): ?>
                    <div style="text-align: center; padding: 60px 20px; color: #7f8c8d;">
                        <i class="fas fa-layer-group" style="font-size: 80px; margin-bottom: 20px; opacity: 0.3;"></i>
                        <h3>No Categories Found</h3>
                        <p>Add your first category using the form above</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        // Image handling utility functions
        function handleImageError(img, context) {
            console.warn(`Image failed to load in ${context}:`, img.src);
            img.src = 'https://via.placeholder.com/300x200?text=No+Image';
            img.onerror = null; // Prevent infinite loop
        }

        function preloadImages(urls) {
            urls.forEach(url => {
                const img = new Image();
                img.src = url;
            });
        }

        // Global variable to store product data
        const productData = <?php echo json_encode($groupedProducts); ?>;

        // Global variables for image gallery
        let currentGalleryImages = [];
        let currentGalleryIndex = 0;
        let currentProductId = 0;
        let currentStockStatus = '';

        // Function to change product image when thumbnail is clicked
        function changeProductImage(thumb, productName, imageIndex) {
            const productCard = thumb.closest('.product-card');
            const mainImage = productCard.querySelector('.product-image img');
            const allThumbs = productCard.querySelectorAll('.image-thumb');
            
            // Remove active class from all thumbs
            allThumbs.forEach(t => t.classList.remove('active'));
            // Add active class to clicked thumb
            thumb.classList.add('active');
            
            // Get the image source from the thumbnail
            const newSrc = thumb.querySelector('img').src;
            mainImage.src = newSrc;
        }

        // Function to open image gallery
        function openImageGallery(productName) {
            if (!productData) {
                console.warn('Product data not available');
                return;
            }

            // Find the product in our data
            let productImages = [];
            let firstVariant = null;
            for (const category in productData) {
                if (productData[category][productName]) {
                    const variants = productData[category][productName];
                    firstVariant = variants[0];
                    variants.forEach(variant => {
                        if (variant.all_images && Array.isArray(variant.all_images)) {
                            productImages = productImages.concat(variant.all_images);
                        }
                    });
                    break;
                }
            }

            // Remove duplicates and empty values
            currentGalleryImages = [...new Set(productImages)].filter(img => img && img.trim());

            if (currentGalleryImages.length === 0) {
                console.warn('No images found for product:', productName);
                return;
            }

            currentGalleryIndex = 0;
            currentProductId = firstVariant ? firstVariant.id : 0;
            currentStockStatus = firstVariant ? firstVariant.stock_status : '';

            // Populate main image
            document.getElementById('galleryMainImg').src = currentGalleryImages[0];
            document.getElementById('galleryMainImg').alt = productName;

            // Populate thumbnails
            const thumbnailsContainer = document.getElementById('galleryThumbnails');
            thumbnailsContainer.innerHTML = '';
            currentGalleryImages.forEach((img, index) => {
                const thumb = document.createElement('img');
                thumb.src = img;
                thumb.alt = `${productName} - Image ${index + 1}`;
                thumb.className = 'gallery-thumb';
                thumb.onclick = () => selectGalleryImage(index);
                thumb.onerror = () => handleImageError(thumb, 'Gallery Thumbnail');
                if (index === 0) thumb.classList.add('active');
                thumbnailsContainer.appendChild(thumb);
            });

            // Update counter
            updateGalleryCounter();

            // Populate product info
            if (firstVariant) {
                document.getElementById('galleryProductName').textContent = productName;
                document.getElementById('galleryProductCategory').textContent = firstVariant.category_name || 'Uncategorized';
                const price = parseFloat(firstVariant.price);
                document.getElementById('galleryProductPrice').innerHTML = price > 0 ? `Tsh ${price.toLocaleString()}` : 'Price on request';
                document.getElementById('galleryQuantity').value = 1;

                // Show stock status info
                const actionsContainer = document.getElementById('galleryProductActions');
                actionsContainer.innerHTML = '';

                const statusBadge = document.createElement('div');
                statusBadge.style.cssText = 'padding: 8px 16px; border-radius: 20px; font-size: 14px; font-weight: 600; text-align: center; margin-top: 10px;';
                if (currentStockStatus === 'pre_order') {
                    statusBadge.innerHTML = '<i class="fas fa-clock"></i> Pre-Order Available';
                    statusBadge.style.background = 'linear-gradient(135deg, #ff9800, #f57c00)';
                    statusBadge.style.color = 'white';
                } else {
                    statusBadge.innerHTML = '<i class="fas fa-check-circle"></i> In Stock';
                    statusBadge.style.background = 'linear-gradient(135deg, #4caf50, #388e3c)';
                    statusBadge.style.color = 'white';
                }
                actionsContainer.appendChild(statusBadge);

                // Show product info
                document.getElementById('galleryProductInfo').style.display = 'block';
            }

            // Open modal
            document.getElementById('imageGalleryModal').style.display = 'block';
        }

        function selectGalleryImage(index) {
            currentGalleryIndex = index;
            document.getElementById('galleryMainImg').src = currentGalleryImages[index];
            document.getElementById('galleryMainImg').alt = `Product Image ${index + 1}`;

            // Update active thumbnail
            document.querySelectorAll('.gallery-thumb').forEach((thumb, i) => {
                thumb.classList.toggle('active', i === index);
            });

            updateGalleryCounter();
        }

        function changeGalleryImage(direction) {
            const newIndex = (currentGalleryIndex + direction + currentGalleryImages.length) % currentGalleryImages.length;
            selectGalleryImage(newIndex);
        }

        function setGalleryImage(index) {
            if (index < 0 || index >= currentGalleryImages.length) return;
            selectGalleryImage(index);
        }

        function updateGalleryImage() {
            const mainImg = document.getElementById('galleryMainImg');
            if (mainImg && currentGalleryImages.length > 0) {
                mainImg.src = currentGalleryImages[currentGalleryIndex];
                mainImg.alt = `Image ${currentGalleryIndex + 1}`;
            }
        }

        function updateGalleryThumbnails() {
            const thumbnailsContainer = document.getElementById('galleryThumbnails');
            if (!thumbnailsContainer) return;

            thumbnailsContainer.innerHTML = currentGalleryImages.map((img, index) => `
                <img src="${img}"
                     alt="Thumbnail ${index + 1}"
                     class="gallery-thumb ${index === currentGalleryIndex ? 'active' : ''}"
                     onclick="setGalleryImage(${index})"
                     onerror="this.style.display='none'; this.onerror=null;">
            `).join('');
        }

        function updateGalleryCounter() {
            const counter = document.getElementById('galleryCounter');
            if (counter && currentGalleryImages.length > 0) {
                counter.textContent = `${currentGalleryIndex + 1} / ${currentGalleryImages.length}`;
            }
        }

        function closeImageGalleryModal() {
            document.getElementById('imageGalleryModal').style.display = 'none';
            document.getElementById('galleryProductInfo').style.display = 'none';
            currentGalleryImages = [];
            currentGalleryIndex = 0;
            currentProductId = 0;
            currentStockStatus = '';
        }

        function closeImageGallery() {
            closeImageGalleryModal();
        }

        // Function to show product variants
        function showVariants(productName) {
            alert('Showing variants for: ' + productName + '\nThis would open a modal with all color variants.');
            // You can implement a modal to show all variants similar to the image gallery
        }

        // Function to add more product entry fields
        function addProductEntry() {
            const entries = document.getElementById('product-entries');
            const newEntry = entries.firstElementChild.cloneNode(true);
            const newIndex = entries.children.length;
            
            // Clear input values
            newEntry.querySelector('input[name="name[]"]').value = '';
            newEntry.querySelector('select[name="category[]"]').value = '';
            newEntry.querySelector('input[name="price[]"]').value = '';
            newEntry.querySelector('input[name="pre_order_end_time[]"]').value = '';
            newEntry.querySelector('.pre-order-end-time').style.display = 'none';
            
            // Update file input name and data-index
            const fileInput = newEntry.querySelector('input[type="file"]');
            fileInput.name = 'images[' + newIndex + '][]';
            fileInput.setAttribute('data-index', newIndex);
            fileInput.value = '';
            
            // Clear image preview
            const previewContainer = newEntry.querySelector('.image-preview');
            previewContainer.innerHTML = '';
            previewContainer.id = 'image-preview-' + newIndex;
            
            entries.appendChild(newEntry);
        }

        // Function to preview images before upload
        function previewImages(input) {
            const index = input.getAttribute('data-index');
            const previewContainer = document.getElementById('image-preview-' + index);
            previewContainer.innerHTML = '';
            
            if (input.files) {
                Array.from(input.files).forEach((file, i) => {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        const previewItem = document.createElement('div');
                        previewItem.className = 'image-preview-item';
                        previewItem.innerHTML = `
                            <img src="${e.target.result}" alt="Preview">
                            <div class="image-preview-remove" onclick="removeImagePreview(this, ${index}, ${i})">
                                <i class="fas fa-times"></i>
                            </div>
                        `;
                        previewContainer.appendChild(previewItem);
                    }
                    reader.readAsDataURL(file);
                });
            }
        }

        // Function to remove image preview
        function removeImagePreview(element, entryIndex, fileIndex) {
            const input = document.querySelector(`input[data-index="${entryIndex}"]`);
            const dt = new DataTransfer();
            const files = Array.from(input.files);
            
            files.splice(fileIndex, 1);
            files.forEach(file => dt.items.add(file));
            input.files = dt.files;
            
            element.parentElement.remove();
        }

        // Function to toggle pre-order end time field
        function togglePreOrderEndTime(selectElement) {
            const entry = selectElement.closest('.product-entry');
            const preOrderEndTimeField = entry.querySelector('.pre-order-end-time');

            if (selectElement.value === 'pre_order') {
                preOrderEndTimeField.style.display = 'block';
                // Set default end time to 7 days from now
                const defaultDate = new Date();
                defaultDate.setDate(defaultDate.getDate() + 7);
                const formattedDate = defaultDate.toISOString().slice(0, 16);
                entry.querySelector('input[name="pre_order_end_time[]"]').value = formattedDate;
            } else {
                preOrderEndTimeField.style.display = 'none';
                entry.querySelector('input[name="pre_order_end_time[]"]').value = '';
            }
        }

        // Function to remove a product entry
        function removeEntry(element) {
            const entries = document.getElementById('product-entries');
            if (entries.children.length > 1) {
                element.parentElement.remove();
            } else {
                alert("You need at least one product entry.");
            }
        }

        // Function to open edit modal
        function openEditModal(id, name, categoryId, price, stockStatus, preOrderEndTime) {
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_name').value = name;
            document.getElementById('edit_category').value = categoryId;
            document.getElementById('edit_price').value = price;
            document.getElementById('edit_stock_status').value = stockStatus;
            
            // Handle pre-order end time
            if (preOrderEndTime) {
                const date = new Date(preOrderEndTime);
                const formattedDate = date.toISOString().slice(0, 16);
                document.getElementById('edit_pre_order_end_time').value = formattedDate;
            }
            
            toggleEditPreOrderEndTime();
            
            document.getElementById('editModal').style.display = 'block';
        }

        // Function to toggle pre-order end time in edit modal
        function toggleEditPreOrderEndTime() {
            const stockStatus = document.getElementById('edit_stock_status').value;
            const preOrderTimeField = document.getElementById('edit_pre_order_time');
            
            if (stockStatus === 'pre_order') {
                preOrderTimeField.style.display = 'block';
            } else {
                preOrderTimeField.style.display = 'none';
            }
        }

        // Function to close edit modal
        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
        }

        // Function to open edit user modal
        function openEditUserModal(id, name, email, role) {
            document.getElementById('edit_user_id').value = id;
            document.getElementById('edit_user_name').value = name;
            document.getElementById('edit_user_email').value = email;
            document.getElementById('edit_user_role').value = role;
            document.getElementById('editUserModal').style.display = 'block';
        }

        // Function to close edit user modal
        function closeEditUserModal() {
            document.getElementById('editUserModal').style.display = 'none';
        }

        // Function to open edit category modal
        function openEditCategoryModal(id, name, description) {
            document.getElementById('edit_category_id').value = id;
            document.getElementById('edit_category_name').value = name;
            document.getElementById('edit_category_description').value = description;
            document.getElementById('editCategoryModal').style.display = 'block';
        }

        // Function to close edit category modal
        function closeEditCategoryModal() {
            document.getElementById('editCategoryModal').style.display = 'none';
        }

        // Tab functionality
        document.querySelectorAll('.tab').forEach(tab => {
            tab.addEventListener('click', function() {
                // Remove active class from all tabs
                document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
                // Add active class to clicked tab
                this.classList.add('active');

                // Hide all tab content
                document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
                // Show the corresponding tab content
                document.getElementById(this.getAttribute('data-tab')).classList.add('active');
            });
        });

        // Countdown timer function for pre-orders
        function initializeCountdown(orderId, secondsRemaining) {
            const daysElement = document.getElementById('days-' + orderId);
            const hoursElement = document.getElementById('hours-' + orderId);
            const minutesElement = document.getElementById('minutes-' + orderId);
            const secondsElement = document.getElementById('seconds-' + orderId);
            const statusElement = document.getElementById('status-' + orderId);

            function updateCountdown() {
                const days = Math.floor(secondsRemaining / (3600 * 24));
                const hours = Math.floor((secondsRemaining % (3600 * 24)) / 3600);
                const minutes = Math.floor((secondsRemaining % 3600) / 60);
                const seconds = secondsRemaining % 60;

                if (daysElement) daysElement.textContent = days.toString().padStart(2, '0');
                if (hoursElement) hoursElement.textContent = hours.toString().padStart(2, '0');
                if (minutesElement) minutesElement.textContent = minutes.toString().padStart(2, '0');
                if (secondsElement) secondsElement.textContent = seconds.toString().padStart(2, '0');

                if (secondsRemaining <= 0) {
                    clearInterval(countdownInterval);
                    if (statusElement) {
                        statusElement.innerHTML = '<p><i class="fas fa-exclamation-triangle"></i> Pre-order has expired</p>';
                        statusElement.style.background = 'rgba(231, 76, 60, 0.8)';
                    }
                }

                secondsRemaining--;
            }

            // Initial update
            updateCountdown();

            // Update every second
            const countdownInterval = setInterval(updateCountdown, 1000);
        }

        // Preload product images on load
        document.addEventListener('DOMContentLoaded', function() {
            // Preload admin product images
            const allImages = [];
            if (productData) {
                Object.values(productData).flat(2).forEach(product => {
                    if (product.main_image_path) allImages.push(product.main_image_path);
                    if (product.all_images) product.all_images.forEach(img => { if (img) allImages.push(img); });
                });
            }
            // Dedupe and preload unique
            const uniqueImages = [...new Set(allImages.filter(img => img && img.trim() !== ''))];
            preloadImages(uniqueImages.slice(0, 15)); // Limit for performance

            // Mobile menu toggle
            const menuToggle = document.querySelector('.menu-toggle');
            const sidebar = document.querySelector('.sidebar');
            const overlay = document.querySelector('.sidebar-overlay');

            menuToggle.addEventListener('click', function() {
                sidebar.classList.toggle('active');
                overlay.classList.toggle('active');
                menuToggle.classList.toggle('active');
            });

            // Close sidebar when clicking overlay
            overlay.addEventListener('click', function() {
                sidebar.classList.remove('active');
                overlay.classList.remove('active');
                menuToggle.classList.remove('active');
            });

            // Initialize countdown timers for pre-orders
            <?php foreach ($preOrders as $preOrder): ?>
                initializeCountdown(<?php echo $preOrder['id']; ?>, <?php echo $preOrder['seconds_remaining']; ?>);
            <?php endforeach; ?>

            // Keyboard navigation for gallery
            document.addEventListener('keydown', function(event) {
                if (document.getElementById('imageGalleryModal').style.display === 'block') {
                    if (event.key === 'ArrowLeft') {
                        changeGalleryImage(-1);
                    } else if (event.key === 'ArrowRight') {
                        changeGalleryImage(1);
                    } else if (event.key === 'Escape') {
                        closeImageGallery();
                    }
                }
            });

            // Gallery quantity listener
            document.addEventListener('change', function(e) {
                if (e.target.id === 'galleryQuantity') {
                    // Re-populate actions with new quantity if needed, but since onclick uses current value, no need
                }
            });

            // Close modals when clicking outside
            window.addEventListener('click', function(event) {
                if (event.target.classList.contains('modal')) {
                    event.target.style.display = 'none';
                }
                if (event.target.id === 'imageGalleryModal') {
                    closeImageGalleryModal();
                }
                if (event.target.id === 'editUserModal') {
                    closeEditUserModal();
                }
                if (event.target.id === 'editCategoryModal') {
                    closeEditCategoryModal();
                }
            });
        });
    </script>
</body>
</html>