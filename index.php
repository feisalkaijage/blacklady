<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include 'connection.php';

// Cleanup expired pre-order products
$cleanupQuery = "DELETE FROM products WHERE stock_status = 'pre_order' AND pre_order_end_time <= NOW()";
$connection->query($cleanupQuery);

// Check if we need to handle a pre-order form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pre_order_submit'])) {
    $product_id = $_POST['product_id'];
    $customer_name = $_POST['customer_name'];
    $customer_phone = $_POST['customer_phone'];
    $customer_location = $_POST['customer_location'];
    $payment_option = $_POST['payment_option'];
    
    // Get product details
$product_query = $connection->prepare("SELECT CASE WHEN p.name = '0' THEN SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(p.image_path, '/', -1), '_', -1), '.', 1) ELSE p.name END AS name, p.price, COALESCE(p.image_path, (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id AND pi.is_primary = 1 LIMIT 1)) AS image_path FROM products p WHERE p.id = ?");
    $product_query->bind_param("i", $product_id);
    $product_query->execute();
    $product_result = $product_query->get_result();
    $product = $product_result->fetch_assoc();
    
    if ($product) {
        // Calculate amount based on payment option
        $amount = ($payment_option == 'half') ? $product['price'] * 0.5 : $product['price'];
        
        // Insert pre-order into database
        $insert_stmt = $connection->prepare("INSERT INTO pre_orders (product_id, customer_name, customer_phone, customer_location, payment_option, amount) VALUES (?, ?, ?, ?, ?, ?)");
        $insert_stmt->bind_param("issssd", $product_id, $customer_name, $customer_phone, $customer_location, $payment_option, $amount);
        
        if ($insert_stmt->execute()) {
            // Get the full URL for the product image
            $base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://$_SERVER[HTTP_HOST]/blacky";
            $product_image_url = $base_url . "/" . $product['image_path'];

            // Format WhatsApp message with product image
            $payment_text = ($payment_option == 'half') ? "50% advance payment" : "Full payment";
            $whatsapp_message = "🛍️ *BLACK LADY LUXURY HANDBAGS* 🛍️\n\n";
            $whatsapp_message .= "Hello! I would like to pre-order:\n\n";
            $whatsapp_message .= "📦 *Product:* " . $product['name'] . "\n";
            $whatsapp_message .= "💰 *Price:* Tsh " . number_format($product['price']) . "\n";
            $whatsapp_message .= "💳 *Payment Option:* " . $payment_text . "\n";
            $whatsapp_message .= "💵 *Amount to Pay:* Tsh " . number_format($amount) . "\n\n";
            $whatsapp_message .= "👤 *Customer Details:*\n";
            $whatsapp_message .= "Name: " . $customer_name . "\n";
            $whatsapp_message .= "Phone: " . $customer_phone . "\n";
            $whatsapp_message .= "Location: " . $customer_location . "\n\n";
            $whatsapp_message .= "🖼️ *Product Image:* " . $product_image_url . "\n\n";
            $whatsapp_message .= "Please confirm my order and provide payment instructions. Thank you! 🙏";

            $encoded_message = urlencode($whatsapp_message);
            $whatsapp_url = "https://wa.me/255624875832?text=" . $encoded_message;

            // Redirect to WhatsApp
            header("Location: " . $whatsapp_url);
            exit();
        } else {
            $error_message = "There was an error processing your pre-order. Please try again.";
        }
    }
}

/* Fetch products with all their images, grouped by name */
$query = "
    SELECT
        p.id,
        CASE WHEN p.name = '0' THEN SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(p.image_path, '/', -1), '_', -1), '.', 1) ELSE p.name END AS name,
        p.category_id,
        p.price,
        p.description,
        p.stock_status,
        p.pre_order_end_time,
        p.created_at,
        c.name AS category_name,
        c.description AS category_description,
        COALESCE(
            (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id AND pi.is_primary = 1 AND pi.image_path IS NOT NULL AND pi.image_path != '' LIMIT 1),
            p.image_path
        ) AS primary_image_path,
        GROUP_CONCAT(
            IF(pi.image_path IS NOT NULL AND pi.image_path != '', pi.image_path, NULL)
            ORDER BY pi.is_primary DESC, pi.id ASC SEPARATOR '|'
        ) AS all_images,
        GROUP_CONCAT(
            IF(pi.image_path IS NOT NULL AND pi.image_path != '', pi.is_primary, NULL)
            ORDER BY pi.is_primary DESC, pi.id ASC SEPARATOR '|'
        ) AS image_priorities
    FROM products p
    LEFT JOIN category c ON p.category_id = c.id
    LEFT JOIN product_images pi_main ON p.id = pi_main.product_id AND pi_main.is_primary = 1 AND pi_main.image_path IS NOT NULL AND pi_main.image_path != ''
    LEFT JOIN product_images pi ON p.id = pi.product_id AND pi.image_path IS NOT NULL AND pi.image_path != ''
    GROUP BY p.id, CASE WHEN p.name = '0' THEN SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(p.image_path, '/', -1), '_', -1), '.', 1) ELSE p.name END, p.category_id, p.price, p.description, p.stock_status, p.pre_order_end_time, p.created_at, c.name, c.description, p.image_path
    ORDER BY p.created_at DESC, CASE WHEN p.name = '0' THEN SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(p.image_path, '/', -1), '_', -1), '.', 1) ELSE p.name END ASC, p.id ASC
";
$result = mysqli_query($connection, $query);

$grouped_products = [];
$in_stock_products = [];
$pre_order_products = [];
$unique_products = [];

if (mysqli_num_rows($result) > 0) {
    while ($row = mysqli_fetch_assoc($result)) {
        $product_name = $row['name'];
        $cat = $row['category_name'] ?? 'Uncategorized';

    // Split images and priorities, filter empties
        $images = array_filter(explode('|', $row['all_images'] ?? ''), function($img) { return !empty(trim($img)); });
        $priorities = array_filter(explode('|', $row['image_priorities'] ?? ''), function($p) { return $p !== null && $p !== ''; });

        // Include p.image_path if it's not empty and not already in images
        if (!empty($row['image_path']) && !in_array($row['image_path'], $images)) {
            $images[] = $row['image_path'];
        }

        // Get primary image with validation
        $primary_image = !empty($row['primary_image_path']) ? $row['primary_image_path'] : (!empty($images) ? $images[0] : '');

        // Store product with all its data
        $product_data = [
            'id' => $row['id'],
            'name' => $product_name,
            'category_id' => $row['category_id'],
            'category_name' => $cat,
            'price' => $row['price'],
            'description' => $row['description'],
            'stock_status' => $row['stock_status'],
            'pre_order_end_time' => $row['pre_order_end_time'],
            'created_at' => $row['created_at'],
            'primary_image' => $primary_image,
            'all_images' => $images,
            'image_priorities' => $priorities
        ];

        // Group by category
        if (!isset($grouped_products[$cat])) {
            $grouped_products[$cat] = [];
        }
        $grouped_products[$cat][] = $product_data;

        // Group by product name for variants
        if (!isset($unique_products[$product_name])) {
            $unique_products[$product_name] = [];
        }
        $unique_products[$product_name][] = $product_data;

        // Separate by stock status
        if (isset($row['stock_status']) && $row['stock_status'] === 'pre_order') {
            $pre_order_products[] = $product_data;
        } else {
            $in_stock_products[] = $product_data;
        }
    }
}

/* Fetch pre-order products for hero slideshow */
$hero_slideshow_query = "
    SELECT CASE WHEN p.name = '0' THEN SUBSTRING_INDEX(SUBSTRING_INDEX(SUBSTRING_INDEX(p.image_path, '/', -1), '_', -1), '.', 1) ELSE p.name END AS name, p.*, c.name AS category_name,
    COALESCE(
        (SELECT pi.image_path FROM product_images pi WHERE pi.product_id = p.id AND pi.is_primary = 1 AND pi.image_path IS NOT NULL AND pi.image_path != '' LIMIT 1),
        p.image_path
    ) AS image_path
    FROM products p
    LEFT JOIN category c ON p.category_id = c.id
    LEFT JOIN product_images pi_main ON p.id = pi_main.product_id AND pi_main.is_primary = 1 AND pi_main.image_path IS NOT NULL AND pi_main.image_path != ''
    WHERE p.stock_status = 'pre_order' AND p.pre_order_end_time > NOW()
    AND (p.image_path IS NOT NULL AND p.image_path != '' OR EXISTS(SELECT 1 FROM product_images pi WHERE pi.product_id = p.id AND pi.image_path IS NOT NULL AND pi.image_path != ''))
    ORDER BY p.created_at DESC
    LIMIT 5
";
$hero_slideshow_result = mysqli_query($connection, $hero_slideshow_query);
$hero_slideshow_products = [];

if (mysqli_num_rows($hero_slideshow_result) > 0) {
    while ($row = mysqli_fetch_assoc($hero_slideshow_result)) {
        $hero_slideshow_products[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Black Lady - Luxury Handbags</title>
    <link rel="icon"
        href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>👜</text></svg>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link
        href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&family=Montserrat:wght@300;400;500;600;700&display=swap"
        rel="stylesheet">
    <?php
    // Preload primary images
    if (!empty($unique_products)) {
        foreach (array_slice(array_values($unique_products), 0, 5) as $name => $variants) { // Preload first 5 unique
            $main = $variants[0];
            if (!empty($main['primary_image'])) {
                $img_path = '/' . ltrim($main['primary_image'], '/');
                echo "<link rel='preload' href='{$img_path}' as='image'>";
            }
        }
    }
    if (!empty($hero_slideshow_products)) {
        foreach (array_slice($hero_slideshow_products, 0, 3) as $product) {
            if (!empty($product['image_path'])) {
                $img_path = '/' . ltrim($product['image_path'], '/');
                echo "<link rel='preload' href='{$img_path}' as='image'>";
            }
        }
    }
    ?>
    <style>
:root {
        --primary-color: #000000;
        --accent-color: #D4AF37;
        --secondary-color: #FFFFFF;
        --text-dark: #1A1A1A;
        --text-light: #666666;
        --bg-light: #F8F9FA;
        --success-color: #28a745;
        --error-color: #dc3545;
        --border-radius: 12px;
        --box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
        --transition: all 0.3s ease;

    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    body {
        font-family: 'Montserrat', sans-serif;
        color: var(--text-dark);
        line-height: 1.6;
        background-color: var(--secondary-color);
        overflow-x: hidden;
    }

    h1,
    h2,
    h3,
    h4,
    h5 {
        font-family: 'Playfair Display', serif;
        font-weight: 700;
        margin-bottom: 1rem;
    }

    .container {
        max-width: 1280px;
        margin: 0 auto;
        padding: 0 2rem;
    }

    /* Header Styles */
    header {
        background-color: rgba(0, 0, 0, 0.95);
        backdrop-filter: blur(10px);
        color: var(--secondary-color);
        padding: 1.5rem 0;
        position: sticky;
        top: 0;
        z-index: 1000;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
        border-bottom: 1px solid rgba(212, 175, 55, 0.2);
    }

    .header-content {
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .logo {
        display: flex;
        align-items: center;
        gap: 1rem;
        font-size: 2.5rem;
        font-weight: 700;
        letter-spacing: 1px;
        text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
    }

    .logo i {
        color: var(--accent-color);
        font-size: 3rem;
        filter: drop-shadow(0 2px 4px rgba(212, 175, 55, 0.3));
    }

    .logo-text {
        display: flex;
        flex-direction: column;
        align-items: flex-start;
    }

    .logo-main {
        font-size: 1.5rem;
        margin-bottom: 0.2rem;
    }

    .logo-tagline {
        font-size: 0.8rem;
        color: var(--accent-color);
        font-weight: 500;
        letter-spacing: 0.5px;
    }

    .nav-links {
        display: flex;
        gap: 3rem;
        align-items: center;
    }

    .nav-links a {
        color: var(--secondary-color);
        text-decoration: none;
        font-weight: 500;
        font-size: 1rem;
        letter-spacing: 0.5px;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        position: relative;
        padding: 0.5rem 0;
    }

    .nav-links a::before {
        content: '';
        position: absolute;
        bottom: 0;
        left: 0;
        width: 0;
        height: 2px;
        background: linear-gradient(90deg, var(--accent-color), #FFD700);
        transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .nav-links a:hover::before {
        width: 100%;
    }

    .nav-links a:hover {
        color: var(--accent-color);
        transform: translateY(-2px);
        text-shadow: 0 2px 8px rgba(212, 175, 55, 0.4);
    }

    .header-actions {
        display: flex;
        align-items: center;
        gap: 2rem;
    }

    .cart-icon {
        position: relative;
        cursor: pointer;
        font-size: 1.6rem;
        padding: 0.5rem;
        border-radius: 50%;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        background: rgba(255, 255, 255, 0.05);
    }

    .cart-icon i {
        font-size: 1.6rem;
        color: var(--secondary-color);
    }

    .cart-icon:hover {
        background: rgba(212, 175, 55, 0.1);
        transform: scale(1.1);
    }

    .cart-count {
        position: absolute;
        top: -5px;
        right: -5px;
        background: linear-gradient(135deg, var(--accent-color), #FFD700);
        color: var(--primary-color);
        border-radius: 50%;
        width: 22px;
        height: 22px;
        display: none;
        /* Hidden by default, shown when items are added */
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
        font-weight: 700;
        box-shadow: 0 2px 8px rgba(212, 175, 55, 0.3);
        border: 2px solid rgba(0, 0, 0, 0.8);
    }

    .mobile-menu-btn {
        display: none;
        background: rgba(255, 255, 255, 0.05);
        border: 1px solid rgba(212, 175, 55, 0.3);
        color: var(--secondary-color);
        font-size: 1.2rem;
        cursor: pointer;
        padding: 0.5rem;
        border-radius: 8px;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .mobile-menu {
        display: none;
    }

    .mobile-menu-btn:hover {
        background: rgba(212, 175, 55, 0.1);
        border-color: var(--accent-color);
        transform: scale(1.05);
    }

    /* Hero Section */
    .hero {
        position: relative;
        height: 90vh;
        overflow: hidden;
        color: var(--secondary-color);
        display: flex;
        align-items: center;
        text-align: center;
    }

    .hero-slideshow {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        overflow: hidden;
        z-index: -1;
    }

    .hero-slide {
        position: absolute;
        width: 100%;
        height: 100%;
        opacity: 0;
        transition: opacity 1.5s ease-in-out;
        background-size: cover;
        background-position: center;
        background-repeat: no-repeat;
    }

    .hero-slide.active {
        opacity: 1;
        z-index: 1;
    }

    .hero-slide-overlay {
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: linear-gradient(135deg, rgba(0, 0, 0, 0.6), rgba(0, 0, 0, 0.4));
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 2;
    }

    .hero-slide-content {
        text-align: center;
        max-width: 500px;
        padding: 1rem;
        animation: slideContentFade 1s ease-in-out;
        background: transparent;
        border-radius: 12px;
    }

    @keyframes slideContentFade {
        from {
            opacity: 0;
            transform: translateY(30px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .hero-slide-badge {
        display: inline-block;
        background: linear-gradient(135deg, var(--accent-color), #FFD700);
        color: var(--primary-color);
        padding: 0.3rem 1rem;
        border-radius: 20px;
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-bottom: 0.5rem;
        box-shadow: 0 2px 10px rgba(212, 175, 55, 0.3);
        animation: badgePulse 2s ease-in-out infinite;
    }

    @keyframes badgePulse {

        0%,
        100% {
            transform: scale(1);
        }

        50% {
            transform: scale(1.05);
        }
    }

    .hero-slide-title {
        font-size: 1.5rem;
        margin-bottom: 0.3rem;
        line-height: 1.2;
        text-shadow: 0 2px 4px rgba(0, 0, 0, 0.5);
    }

    .hero-slide-category {
        font-size: 0.8rem;
        color: rgba(255, 255, 255, 0.8);
        margin-bottom: 0.5rem;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .hero-slide-price {
        font-size: 1.1rem;
        font-weight: 700;
        color: var(--accent-color);
        margin-bottom: 1rem;
        text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
    }

    /* Hero Countdown Timer Styles */
    .hero-countdown-container {
        background: rgba(255, 255, 255, 0.95);
        border-radius: 15px;
        padding: 1.5rem;
        margin: 2rem 0;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.2);
        backdrop-filter: blur(10px);
        border: 2px solid rgba(212, 175, 55, 0.3);
    }

    .hero-countdown-header h3 {
        color: var(--primary-color);
        font-size: 1.2rem;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
    }

    .hero-countdown-timer {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 0.5rem;
        margin: 1rem 0;
        flex-wrap: wrap;
    }

    .hero-countdown-item {
        display: flex;
        flex-direction: row;
        align-items: center;
        justify-content: center;
        min-width: 40px;
        padding: 0.4rem 0.6rem;
        background: linear-gradient(135deg, var(--primary-color), #333);
        border-radius: 8px;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        position: relative;
        overflow: hidden;
    }

    .hero-countdown-item::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1), transparent);
        transition: left 0.5s ease;
    }

    .hero-countdown-item:hover::before {
        left: 100%;
    }

    .hero-countdown-number {
        font-size: 1.2rem;
        font-weight: 700;
        color: var(--secondary-color);
        line-height: 1;
        margin: 0 0.3rem 0 0;
        text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
        z-index: 1;
        position: relative;
    }

    .hero-countdown-label {
        font-size: 0.5rem;
        font-weight: 600;
        color: rgba(255, 255, 255, 0.9);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        z-index: 1;
        position: relative;
        margin-left: 2px;
    }

    .hero-countdown-separator {
        font-size: 1.5rem;
        font-weight: 700;
        color: var(--accent-color);
        margin: 0 0.25rem;
        text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
    }

    .hero-countdown-status {
        text-align: center;
        margin-top: 1rem;
        padding: 0.5rem;
        background: linear-gradient(135deg, var(--accent-color), #FFD700);
        border-radius: 8px;
        color: var(--primary-color);
        font-weight: 600;
        font-size: 0.9rem;
        box-shadow: 0 2px 8px rgba(212, 175, 55, 0.3);
    }

    .hero-countdown-status.expired {
        background: linear-gradient(135deg, #dc3545, #c82333);
        color: white;
        animation: statusAlert 1s ease-in-out infinite;
    }

    .hero-slide-actions {
        display: flex;
        gap: 1rem;
        justify-content: center;
        flex-wrap: wrap;
        margin-top: 2rem;
    }

    .hero-slide-actions .btn {
        padding: 0.8rem 1.5rem;
        font-size: 0.9rem;
        border-radius: 25px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        font-weight: 600;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        border: 2px solid transparent;
    }

    .hero-slide-actions .btn-primary {
        background: var(--accent-color);
        color: var(--primary-color);
        box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
    }

    .hero-slide-actions .btn-primary:hover {
        transform: translateY(-2px) scale(1.05);
        box-shadow: 0 8px 20px rgba(212, 175, 55, 0.4);
        background: #FFD700;
    }

    .hero-slide-actions .btn-secondary {
        background: var(--primary-color);
        color: var(--accent-color);
        backdrop-filter: blur(10px);
        border: 2px solid var(--accent-color);
    }

    .hero-slide-actions .btn-secondary:hover {
        background: var(--primary-color);
        transform: translateY(-2px) scale(1.05);
        border-color: var(--accent-color);
        color: #FFD700;
    }

    .hero-content {
        max-width: 800px;
        margin: 0 auto;
        padding: 2rem;
        position: relative;
        z-index: 3;
    }

    /* Image Gallery Modal Styles */
    .gallery-modal-content {
        max-width: 90%;
        max-height: 90%;
        width: 900px;
        margin: 2% auto;
    }

    .gallery-container {
        position: relative;
        display: flex;
        align-items: center;
        justify-content: center;
        height: 70vh;
        margin-bottom: 1rem;
    }

    .gallery-main-image {
        text-align: center;
    }

    .gallery-main-image img {
        max-width: 100%;
        max-height: 100%;
        object-fit: contain;
        border-radius: var(--border-radius);
        box-shadow: var(--box-shadow);
        cursor: pointer;
        transition: var(--transition);
        loading: lazy;
    }

    .gallery-main-image img:hover {
        transform: scale(1.02);
    }

    .gallery-nav {
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
        background: rgba(0, 0, 0, 0.6);
        color: var(--secondary-color);
        border: none;
        width: 50px;
        height: 50px;
        border-radius: 50%;
        cursor: pointer;
        font-size: 1.2rem;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: var(--transition);
        z-index: 10;
    }

    .gallery-nav:hover {
        background: rgba(0, 0, 0, 0.8);
        transform: translateY(-50%) scale(1.1);
        color: var(--accent-color);
    }

    .gallery-prev {
        left: 10px;
    }

    .gallery-next {
        right: 10px;
    }

    .gallery-thumbnails {
        display: flex;
        justify-content: center;
        gap: 0.5rem;
        margin-top: 1rem;
        flex-wrap: wrap;
        max-width: 100%;
        overflow-x: auto;
        padding: 0.5rem;
    }

    .gallery-thumb {
        width: 80px;
        height: 80px;
        object-fit: cover;
        border-radius: 8px;
        cursor: pointer;
        border: 3px solid transparent;
        transition: all 0.3s ease;
        flex-shrink: 0;
        loading: lazy;
    }

    .gallery-thumb:hover,
    .gallery-thumb.active {
        border-color: var(--accent-color);
        box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
        transform: scale(1.05);
    }

    .gallery-counter {
        text-align: center;
        margin-top: 1rem;
        color: var(--text-light);
        font-size: 1rem;
        font-weight: 500;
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

    /* Responsive Gallery */
    @media (max-width: 768px) {
        .gallery-modal-content {
            width: 95%;
            margin: 1% auto;
        }

        .gallery-container {
            height: 50vh;
        }

        .gallery-nav {
            width: 40px;
            height: 40px;
            font-size: 1rem;
        }

        .gallery-thumb {
            width: 60px;
            height: 60px;
        }

        .gallery-thumbnails {
            gap: 0.3rem;
        }
    }

    .hero h1 {
        font-size: 3.5rem;
        margin-bottom: 1.5rem;
        line-height: 1.2;
        text-shadow: 0 2px 4px rgba(0, 0, 0, 0.5);
    }

    .hero p {
        font-size: 1.2rem;
        margin-bottom: 2rem;
        opacity: 0.9;
        text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
    }

    .btn {
        display: inline-block;
        background: var(--accent-color);
        color: var(--primary-color);
        padding: 1.2rem 3rem;
        border-radius: 50px;
        text-decoration: none;
        font-weight: 700;
        font-size: 1.1rem;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        border: 2px solid transparent;
        cursor: pointer;
        position: relative;
        overflow: hidden;
        box-shadow: 0 8px 25px rgba(212, 175, 55, 0.3);
        backdrop-filter: blur(10px);
    }

    .btn::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
        transition: left 0.6s ease;
    }

    .btn:hover::before {
        left: 100%;
    }

    .btn:hover {
        transform: translateY(-4px) scale(1.05);
        box-shadow: 0 15px 35px rgba(212, 175, 55, 0.4);
        background: #FFD700;
        border-color: rgba(212, 175, 55, 0.5);
    }

    .btn:active {
        transform: translateY(-2px) scale(1.02);
        box-shadow: 0 8px 20px rgba(212, 175, 55, 0.3);
    }

    .btn.loading {
        pointer-events: none;
        position: relative;
        color: transparent;
    }

    .btn.loading::after {
        content: '';
        position: absolute;
        top: 50%;
        left: 50%;
        width: 20px;
        height: 20px;
        margin: -10px 0 0 -10px;
        border: 2px solid rgba(255, 255, 255, 0.3);
        border-top: 2px solid var(--primary-color);
        border-radius: 50%;
        animation: spin 1s linear infinite;
    }

    @keyframes spin {
        0% {
            transform: rotate(0deg);
        }

        100% {
            transform: rotate(360deg);
        }
    }

    .btn:focus {
        outline: none;
        box-shadow: 0 8px 25px rgba(212, 175, 55, 0.3), 0 0 0 3px rgba(212, 175, 55, 0.2);
    }

    /* Categories Section */
    .section-title {
        text-align: center;
        margin: 4rem 0 2rem;
        position: relative;
    }

    .section-title:after {
        content: '';
        position: absolute;
        bottom: -10px;
        left: 50%;
        transform: translateX(-50%);
        width: 60px;
        height: 3px;
        background-color: var(--accent-color);
    }

    .categories-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
        gap: 2rem;
        margin: 3rem 0;
    }

    .category-card {
        position: relative;
        height: 350px;
        border-radius: var(--border-radius);
        overflow: hidden;
        box-shadow: var(--box-shadow);
        transition: var(--transition);
    }

    .category-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
    }

    .category-img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        transition: var(--transition);
    }

    .category-card:hover .category-img {
        transform: scale(1.05);
    }

    .category-overlay {
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        padding: 1.5rem;
        background: linear-gradient(transparent, rgba(0, 0, 0, 0.8));
        color: var(--secondary-color);
        display: flex;
        flex-direction: column;
        justify-content: flex-end;
        height: 100%;
    }

    .category-name {
        font-size: 1.5rem;
        margin-bottom: 0.5rem;
    }

    .category-description {
        font-size: 0.9rem;
        margin-bottom: 1rem;
        line-height: 1.4;
        opacity: 0.9;
    }

    .category-link {
        display: inline-block;
        background: var(--accent-color);
        color: var(--primary-color);
        padding: 0.8rem 1.5rem;
        border-radius: 25px;
        text-decoration: none;
        font-weight: 600;
        font-size: 0.9rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        align-self: flex-start;
        position: relative;
        overflow: hidden;
        box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
        border: 2px solid transparent;
    }

    .category-link::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
        transition: left 0.5s ease;
    }

    .category-link:hover::before {
        left: 100%;
    }

    .category-link:hover {
        transform: translateY(-3px) scale(1.05);
        box-shadow: 0 8px 20px rgba(212, 175, 55, 0.4);
        background: #FFD700;
        border-color: rgba(212, 175, 55, 0.5);
    }

    .category-link:active {
        transform: translateY(-1px) scale(1.02);
    }

    .category-link:focus {
        outline: none;
        box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3), 0 0 0 3px rgba(212, 175, 55, 0.2);
    }

    /* Products Section */
    .products-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
        gap: 2rem;
        margin: 3rem 0;
    }

    .product-card {
        background: var(--secondary-color);
        border-radius: var(--border-radius);
        overflow: hidden;
        box-shadow: var(--box-shadow);
        transition: var(--transition);
        position: relative;
    }

    .product-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
    }

    .product-badge {
        position: absolute;
        top: 1rem;
        right: 1rem;
        background: var(--accent-color);
        color: var(--primary-color);
        padding: 0.5rem 1rem;
        border-radius: 20px;
        font-size: 0.8rem;
        font-weight: 600;
        z-index: 10;
    }

    .product-img-container {
        height: auto;
        min-height: 250px;
        overflow: hidden;
    }

    .product-img {
        width: 100%;
        height: auto;
        object-fit: contain;
        transition: var(--transition);
        loading: lazy;
    }

    .product-card:hover .product-img {
        transform: scale(1.05);
    }

    .product-info {
        padding: 1.5rem;
    }

    .product-title {
        font-size: 1.2rem;
        margin-bottom: 0.5rem;
    }

    .product-price {
        font-size: 1.3rem;
        font-weight: 700;
        color: var(--accent-color);
        margin-bottom: 1rem;
    }

    .product-actions {
        display: flex;
        gap: 0.8rem;
    }

    .action-btn {
        flex: 1;
        padding: 1rem 1.5rem;
        border: 2px solid transparent;
        border-radius: 25px;
        font-weight: 600;
        font-size: 0.9rem;
        cursor: pointer;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
        position: relative;
        overflow: hidden;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .action-btn::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
        transition: left 0.5s ease;
    }

    .action-btn:hover::before {
        left: 100%;
    }

    .add-to-cart {
        background: var(--primary-color);
        color: var(--accent-color);
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.2);
        border: 2px solid var(--accent-color);
    }

    .add-to-cart:hover {
        background: var(--primary-color);
        transform: translateY(-3px) scale(1.02);
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.3);
        color: #FFD700;
        border-color: #FFD700;
    }

    .buy-now {
        background: var(--accent-color);
        color: var(--primary-color);
        box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
    }

    .buy-now:hover {
        background: #FFD700;
        transform: translateY(-3px) scale(1.02);
        box-shadow: 0 8px 20px rgba(212, 175, 55, 0.4);
    }

    .action-btn:active {
        transform: translateY(-1px) scale(0.98);
    }

    .action-btn:focus {
        outline: none;
        box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.3);
    }

    /* Product Category */
    .product-category {
        font-size: 0.9rem;
        color: var(--text-light);
        margin-bottom: 0.5rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    /* Product Title Row */
    .product-title-row {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 1rem;
        margin-bottom: 0.5rem;
    }

    .product-title {
        flex: 1;
        margin-bottom: 0;
    }

    /* Product Countdown Timer */
    .product-countdown {
        background: linear-gradient(135deg, rgba(255, 255, 255, 0.95), rgba(248, 249, 250, 0.95));
        backdrop-filter: blur(15px);
        border-radius: 8px;
        padding: 6px 8px;
        border: 2px solid rgba(212, 175, 55, 0.4);
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
        animation: countdownPulse 2s ease-in-out infinite;
        flex-shrink: 0;
        max-width: 140px;
    }

    .product-actions {
        margin-top: 1rem;
    }

    @keyframes countdownPulse {

        0%,
        100% {
            transform: scale(1);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }

        50% {
            transform: scale(1.02);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
        }
    }

    .countdown-timer-small {
        display: flex;
        align-items: center;
        gap: 4px;
        justify-content: center;
    }

    .countdown-item-small {
        display: flex;
        flex-direction: row;
        align-items: center;
        justify-content: center;
        min-width: 28px;
        padding: 4px 2px;
        background: linear-gradient(135deg, var(--primary-color), #ff6b6b);
        border-radius: 6px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
        position: relative;
        overflow: hidden;
    }

    .countdown-item-small::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.2), transparent);
        transition: left 0.6s ease;
    }

    .countdown-item-small:hover::before {
        left: 100%;
    }

    .countdown-number-small {
        font-size: 12px;
        font-weight: 700;
        color: white;
        line-height: 1;
        margin-bottom: 2px;
        text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
        z-index: 1;
        position: relative;
    }

    .countdown-label-small {
        font-size: 7px;
        font-weight: 600;
        color: rgba(255, 255, 255, 0.9);
        text-transform: uppercase;
        letter-spacing: 0.3px;
        z-index: 1;
        position: relative;
    }

    .countdown-separator-small {
        font-size: 10px;
        font-weight: 700;
        color: var(--primary-color);
        margin: 0 2px;
        text-shadow: 0 1px 2px rgba(0, 0, 0, 0.3);
    }

    /* Badge Styles */
    .product-badge.pre-order-badge {
        background: linear-gradient(135deg, #ff6b6b, #ee5a52);
        color: var(--secondary-color);
    }

    .product-badge.in-stock-badge {
        background: linear-gradient(135deg, #51cf66, #40c057);
        color: var(--secondary-color);
    }

    /* Variants Badge */
    .variants-badge {
        position: absolute;
        top: 1rem;
        left: 1rem;
        background: linear-gradient(135deg, #D4AF37, #FFD700);
        color: var(--primary-color);
        padding: 0.4rem 0.8rem;
        border-radius: 15px;
        font-size: 0.7rem;
        font-weight: 600;
        z-index: 10;
        box-shadow: 0 2px 8px rgba(212, 175, 55, 0.3);
        display: flex;
        align-items: center;
        gap: 0.3rem;
    }

    .variants-badge i {
        font-size: 0.6rem;
    }

    /* View Controls */
    .view-controls {
        display: flex;
        flex-wrap: wrap;
        gap: 0.8rem;
        margin-bottom: 2rem;
        justify-content: center;
    }

    .view-toggle-btn {
        background: rgba(255, 255, 255, 0.9);
        color: var(--primary-color);
        border: 2px solid var(--accent-color);
        padding: 0.6rem 1.2rem;
        border-radius: 25px;
        font-weight: 600;
        font-size: 0.9rem;
        cursor: pointer;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        backdrop-filter: blur(10px);
    }

    .view-toggle-btn:hover {
        background: var(--accent-color);
        color: var(--primary-color);
        transform: translateY(-2px);
        box-shadow: 0 6px 15px rgba(212, 175, 55, 0.3);
    }

    .view-toggle-btn.active {
        background: var(--accent-color);
        color: var(--primary-color);
        box-shadow: 0 4px 12px rgba(212, 175, 55, 0.4);
    }

    .view-toggle-btn:focus {
        outline: none;
        box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.3);
    }

    /* Products Header */
    #products-header {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 1rem;
        margin-bottom: 3rem;
    }

    #products-header .section-title {
        margin-bottom: 0;
    }

    /* Category Section Styles */
    .category-section {
        margin-bottom: 3rem;
    }

    .category-header {
        font-size: 1.4rem;
        color: var(--primary-color);
        margin-bottom: 1.5rem;
        text-align: center;
        position: relative;
        padding-bottom: 0.5rem;
    }

    .category-header::after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 50%;
        transform: translateX(-50%);
        width: 50px;
        height: 2px;
        background: var(--accent-color);
    }

    .category-count {
        color: var(--text-light);
        font-size: 0.9rem;
        font-weight: 400;
    }

    .category-products-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
        gap: 2rem;
        margin-top: 1.5rem;
    }

    /* Product Card Hover Effects for Category Filtering */
    .product-card {
        cursor: pointer;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    .product-card:hover {
        transform: translateY(-8px) scale(1.02);
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
    }

    .product-card:hover .product-img {
        transform: scale(1.08);
    }

    /* Image Thumbnails */
    .all-images {
        display: flex;
        gap: 0.5rem;
        margin-top: 0.5rem;
        justify-content: center;
        flex-wrap: wrap;
    }

    .image-thumb {
        width: 80px;
        height: 80px;
        border-radius: 4px;
        overflow: hidden;
        cursor: pointer;
        border: 2px solid transparent;
        transition: all 0.2s;
    }

    .image-thumb:hover {
        border-color: var(--accent-color);
        transform: scale(1.1);
    }

    .image-thumb img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        loading: lazy;
    }

    .image-thumb.more-button {
        display: flex;
        align-items: center;
        justify-content: center;
        background-color: #007bff;
        color: white;
        font-weight: bold;
        text-transform: uppercase;
        font-size: 12px;
        border: 2px solid #007bff;
    }

    .image-thumb.more-button:hover {
        background-color: #0056b3;
        border-color: #0056b3;
        transform: scale(1.1);
    }

    /* No Products Message */
    .no-products {
        grid-column: 1 / -1;
        text-align: center;
        padding: 3rem;
        font-size: 1.1rem;
        color: var(--text-light);
    }

    /* Pre-order Section */
    .pre-order-section {
        background-color: var(--bg-light);
        padding: 4rem 0;
    }

    .pre-order-header {
        text-align: center;
        margin-bottom: 3rem;
    }

    /* Countdown Timer Styles */
    .countdown-container {
        max-width: 800px;
        margin: 3rem auto 0;
        padding: 2rem;
        background: linear-gradient(135deg, rgba(255, 255, 255, 0.95), rgba(248, 249, 250, 0.95));
        border-radius: 20px;
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
        backdrop-filter: blur(10px);
        border: 1px solid rgba(212, 175, 55, 0.2);
    }

    .countdown-header {
        text-align: center;
        margin-bottom: 2rem;
    }

    .countdown-header h3 {
        color: var(--primary-color);
        font-size: 1.8rem;
        margin-bottom: 1rem;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.5rem;
    }

    .countdown-header p {
        font-size: 1rem;
        line-height: 1.6;
        color: var(--text-dark);
        max-width: 600px;
        margin: 0 auto;
    }

    .countdown-timer {
        display: flex;
        justify-content: center;
        align-items: center;
        gap: 1rem;
        margin: 2rem 0;
        flex-wrap: wrap;
    }

    .countdown-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        min-width: 80px;
        padding: 1rem;
        background: linear-gradient(135deg, var(--primary-color), #333);
        border-radius: 15px;
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        position: relative;
        overflow: hidden;
    }

    .countdown-item::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.1), transparent);
        transition: left 0.5s ease;
    }

    .countdown-item:hover::before {
        left: 100%;
    }

    .countdown-number {
        font-size: 2.5rem;
        font-weight: 700;
        color: var(--secondary-color);
        line-height: 1;
        margin-bottom: 0.5rem;
        text-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        animation: numberPulse 2s ease-in-out infinite;
    }

    @keyframes numberPulse {

        0%,
        100% {
            transform: scale(1);
        }

        50% {
            transform: scale(1.05);
        }
    }

    .countdown-label {
        font-size: 0.9rem;
        font-weight: 600;
        color: rgba(255, 255, 255, 0.9);
        text-transform: uppercase;
        letter-spacing: 1px;
        text-align: center;
    }

    .countdown-separator {
        font-size: 2rem;
        font-weight: 700;
        color: var(--accent-color);
        margin: 0 0.5rem;
        animation: separatorGlow 3s ease-in-out infinite;
    }

    @keyframes separatorGlow {

        0%,
        100% {
            text-shadow: 0 0 5px rgba(212, 175, 55, 0.5);
        }

        50% {
            text-shadow: 0 0 20px rgba(212, 175, 55, 0.8), 0 0 30px rgba(212, 175, 55, 0.6);
        }
    }

    .countdown-status {
        text-align: center;
        margin-top: 2rem;
        padding: 1rem;
        background: linear-gradient(135deg, var(--accent-color), #FFD700);
        border-radius: 10px;
        color: var(--primary-color);
        font-weight: 600;
        font-size: 1.1rem;
        box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
    }

    .countdown-status.expired {
        background: linear-gradient(135deg, #dc3545, #c82333);
        color: white;
        animation: statusAlert 1s ease-in-out infinite;
    }

    @keyframes statusAlert {

        0%,
        100% {
            transform: scale(1);
        }

        50% {
            transform: scale(1.02);
        }
    }

    /* Responsive Countdown */
    @media (max-width: 768px) {
        .countdown-timer {
            gap: 0.5rem;
        }

        .countdown-item {
            min-width: 60px;
            padding: 0.8rem;
        }

        .countdown-number {
            font-size: 2rem;
        }

        .countdown-separator {
            font-size: 1.5rem;
            margin: 0 0.25rem;
        }
    }

    @media (max-width: 480px) {
        .countdown-timer {
            flex-direction: column;
            gap: 1rem;
        }

        .countdown-separator {
            display: none;
        }

        .countdown-item {
            width: 100%;
            max-width: 200px;
        }
    }

    /* Testimonials */
    .testimonials {
        padding: 4rem 0;
        background-color: var(--secondary-color);
    }

    .testimonials-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
        gap: 2rem;
        margin-top: 3rem;
    }

    .testimonial-card {
        background-color: var(--secondary-color);
        padding: 2rem;
        border-radius: var(--border-radius);
        box-shadow: var(--box-shadow);
        position: relative;
    }

    .testimonial-card:before {
        content: '"';
        position: absolute;
        top: 1rem;
        left: 1rem;
        font-size: 4rem;
        color: var(--accent-color);
        opacity: 0.2;
        font-family: 'Playfair Display', serif;
    }

    .testimonial-text {
        margin-bottom: 1.5rem;
        font-style: italic;
    }

    .testimonial-author {
        display: flex;
        align-items: center;
        gap: 1rem;
    }

    .author-avatar {
        width: 50px;
        height: 50px;
        border-radius: 50%;
        object-fit: cover;
    }

    .author-info h4 {
        margin-bottom: 0.2rem;
        font-size: 1rem;
    }

    .author-location {
        font-size: 0.9rem;
        color: var(--text-light);
    }

    /* Footer */
    footer {
        background-color: var(--primary-color);
        color: var(--secondary-color);
        padding: 4rem 0 2rem;
    }

    .footer-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 3rem;
        margin-bottom: 3rem;
    }

    .footer-col h3 {
        margin-bottom: 1.5rem;
        position: relative;
        padding-bottom: 0.8rem;
    }

    .footer-col h3:after {
        content: '';
        position: absolute;
        bottom: 0;
        left: 0;
        width: 40px;
        height: 2px;
        background-color: var(--accent-color);
    }

    .footer-links {
        list-style: none;
    }

    .footer-links li {
        margin-bottom: 0.8rem;
    }

    .footer-links a {
        color: var(--secondary-color);
        text-decoration: none;
        transition: var(--transition);
    }

    .footer-links a:hover {
        color: var(--accent-color);
        padding-left: 5px;
    }

    .social-links {
        display: flex;
        gap: 1rem;
        margin-top: 1.5rem;
    }

    .social-link {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 40px;
        height: 40px;
        background-color: rgba(255, 255, 255, 0.1);
        border-radius: 50%;
        color: var(--secondary-color);
        transition: var(--transition);
    }

    .social-link:hover {
        background-color: var(--accent-color);
        color: var(--primary-color);
        transform: translateY(-3px);
    }

    .footer-bottom {
        text-align: center;
        padding-top: 2rem;
        border-top: 1px solid rgba(255, 255, 255, 0.1);
    }

    /* WhatsApp Float */
    .whatsapp-float {
        position: fixed;
        bottom: 2rem;
        right: 2rem;
        width: 60px;
        height: 60px;
        background-color: var(--accent-color);
        color: var(--primary-color);
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.8rem;
        box-shadow: 0 4px 20px rgba(212, 175, 55, 0.5);
        z-index: 100;
        transition: var(--transition);
        text-decoration: none;
    }

    .whatsapp-float:hover {
        transform: scale(1.1);
        box-shadow: 0 6px 25px rgba(212, 175, 55, 0.6);
    }

    /* Modal Styles */
    .modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.7);
        z-index: 1000;
        overflow: auto;
        backdrop-filter: blur(5px);
    }

    .modal-content {
        background-color: var(--secondary-color);
        margin: 5% auto;
        width: 90%;
        max-width: 600px;
        border-radius: var(--border-radius);
        box-shadow: 0 20px 50px rgba(0, 0, 0, 0.3);
        animation: modalFadeIn 0.3s;
        position: relative;
    }

    @keyframes modalFadeIn {
        from {
            opacity: 0;
            transform: translateY(-50px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .close-modal {
        position: absolute;
        top: 1rem;
        right: 1rem;
        font-size: 1.5rem;
        color: var(--text-light);
        background: none;
        border: none;
        cursor: pointer;
        transition: var(--transition);
    }

    .close-modal:hover {
        color: var(--error-color);
    }

    .modal-header {
        padding: 1.5rem;
        border-bottom: 1px solid rgba(0, 0, 0, 0.1);
    }

    .modal-body {
        padding: 1.5rem;
    }

    .modal-footer {
        padding: 1.5rem;
        border-top: 1px solid rgba(0, 0, 0, 0.1);
        text-align: right;
    }

    /* Form Styles */
    .form-group {
        margin-bottom: 1.5rem;
    }

    .form-label {
        display: block;
        margin-bottom: 0.5rem;
        font-weight: 500;
    }

    .form-control {
        width: 100%;
        padding: 0.8rem 1rem;
        border: 1px solid #ddd;
        border-radius: 6px;
        font-family: 'Montserrat', sans-serif;
        transition: var(--transition);
    }

    .form-control:focus {
        border-color: var(--accent-color);
        outline: none;
        box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.2);
    }

    textarea.form-control {
        min-height: 100px;
        resize: vertical;
    }

    .payment-options {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 1rem;
        margin: 1.5rem 0;
    }

    .payment-option {
        border: 1px solid #ddd;
        border-radius: 6px;
        padding: 1rem;
        cursor: pointer;
        transition: var(--transition);
        text-align: center;
    }

    .payment-option.selected {
        border-color: var(--accent-color);
        background-color: rgba(212, 175, 55, 0.1);
    }

    .payment-option input {
        display: none;
    }

    /* Pre-order Animation */
    .pre-order-animation {
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        z-index: 2000;
        pointer-events: none;
        opacity: 0;
        transition: opacity 0.3s ease;
    }

    .pre-order-animation.show {
        opacity: 1;
    }

    .black-woman {
        width: 100px;
        height: 120px;
        position: relative;
        animation: walkAndPlace 0.5s ease-in-out;
    }

    .woman-body {
        width: 60px;
        height: 80px;
        background-color: #8B4513;
        border-radius: 30px 30px 20px 20px;
        position: absolute;
        bottom: 0;
        left: 20px;
    }

    .woman-head {
        width: 40px;
        height: 40px;
        background-color: #D2B48C;
        border-radius: 50%;
        position: absolute;
        top: 0;
        left: 30px;
    }

    .woman-bag {
        width: 30px;
        height: 25px;
        background-color: #D4AF37;
        border-radius: 5px;
        position: absolute;
        top: 20px;
        left: 35px;
        animation: bagMove 0.5s ease-in-out;
    }

    .reserve-icon {
        width: 50px;
        height: 50px;
        background-color: #D4AF37;
        border-radius: 50%;
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        color: #000;
    }

    @keyframes walkAndPlace {
        0% {
            transform: translateX(-200px);
        }

        50% {
            transform: translateX(0px);
        }

        100% {
            transform: translateX(200px);
        }
    }

    @keyframes bagMove {
        0% {
            transform: translateX(0px) translateY(0px);
        }

        50% {
            transform: translateX(10px) translateY(-5px);
        }

        100% {
            transform: translateX(0px) translateY(30px);
            opacity: 0;
        }
    }

    /* Pre-order Photo Animation */
    .black-woman-photo {
        width: 100px;
        height: 120px;
        position: relative;
        animation: walkAndTakePhoto 1.2s cubic-bezier(0.25, 0.46, 0.45, 0.94);
        background-image: url('blacky.jpg');
        background-size: cover;
        background-position: center;
        border-radius: 12px;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
        filter: brightness(1);
        transition: filter 0.3s ease;
    }

    .black-woman-photo:hover {
        filter: brightness(1.1) saturate(1.2);
    }

    .woman-camera {
        width: 25px;
        height: 20px;
        background-color: #333;
        border-radius: 5px;
        position: absolute;
        top: 25px;
        left: 35px;
        animation: cameraRaise 1.2s cubic-bezier(0.25, 0.46, 0.45, 0.94);
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
    }

    .flash {
        width: 50px;
        height: 50px;
        background: radial-gradient(circle, rgba(255, 255, 255, 1) 0%, rgba(255, 255, 255, 0.8) 50%, rgba(255, 255, 255, 0) 100%);
        border-radius: 50%;
        position: absolute;
        top: 10px;
        left: 25px;
        opacity: 0;
        animation: flashEffect 1.2s cubic-bezier(0.25, 0.46, 0.45, 0.94);
        box-shadow: 0 0 20px rgba(255, 255, 255, 0.8);
    }

    @keyframes walkAndTakePhoto {
        0% {
            transform: translateX(-200px) scale(0.8) rotate(-5deg);
            opacity: 0;
            filter: blur(2px);
        }

        10% {
            transform: translateX(-150px) scale(0.9) rotate(-3deg) translateY(5px);
            opacity: 0.7;
            filter: blur(1px);
        }

        20% {
            transform: translateX(-100px) scale(1) rotate(0deg) translateY(-3px);
            opacity: 1;
            filter: blur(0px);
        }

        30% {
            transform: translateX(-50px) scale(1.05) rotate(2deg) translateY(2px);
        }

        40% {
            transform: translateX(0px) scale(1.1) rotate(0deg) translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.4);
        }

        50% {
            transform: translateX(0px) scale(1.15) rotate(0deg) translateY(0px);
            box-shadow: 0 12px 35px rgba(212, 175, 55, 0.3);
        }

        60% {
            transform: translateX(50px) scale(1.1) rotate(-2deg) translateY(2px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.4);
        }

        70% {
            transform: translateX(100px) scale(1) rotate(0deg) translateY(-3px);
        }

        80% {
            transform: translateX(150px) scale(0.9) rotate(3deg) translateY(5px);
            opacity: 0.7;
            filter: blur(1px);
        }

        90% {
            transform: translateX(180px) scale(0.8) rotate(5deg);
            opacity: 0.3;
            filter: blur(2px);
        }

        100% {
            transform: translateX(200px) scale(0.8) rotate(5deg);
            opacity: 0;
            filter: blur(2px);
        }
    }

    @keyframes cameraRaise {
        0% {
            transform: translateY(0px) rotate(0deg) scale(1);
            opacity: 0;
        }

        10% {
            transform: translateY(-5px) rotate(-2deg) scale(1.1);
            opacity: 0.5;
        }

        20% {
            transform: translateY(-8px) rotate(-4deg) scale(1.2);
            opacity: 1;
        }

        30% {
            transform: translateY(-12px) rotate(-6deg) scale(1.1);
        }

        40% {
            transform: translateY(-15px) rotate(-8deg) scale(1);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
        }

        50% {
            transform: translateY(-18px) rotate(-10deg) scale(0.9);
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.4);
        }

        60% {
            transform: translateY(-15px) rotate(-8deg) scale(1);
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.3);
        }

        70% {
            transform: translateY(-12px) rotate(-6deg) scale(1.1);
        }

        80% {
            transform: translateY(-8px) rotate(-4deg) scale(1.2);
            opacity: 1;
        }

        90% {
            transform: translateY(-5px) rotate(-2deg) scale(1.1);
            opacity: 0.5;
        }

        100% {
            transform: translateY(0px) rotate(0deg) scale(1);
            opacity: 0;
        }
    }

    @keyframes flashEffect {
        0% {
            opacity: 0;
            transform: scale(0.5);
        }

        10% {
            opacity: 0.3;
            transform: scale(0.7);
        }

        20% {
            opacity: 0.6;
            transform: scale(0.9);
        }

        30% {
            opacity: 0.8;
            transform: scale(1.1);
        }

        40% {
            opacity: 1;
            transform: scale(1.3);
            box-shadow: 0 0 30px rgba(255, 255, 255, 1);
        }

        50% {
            opacity: 0.9;
            transform: scale(1.5);
            box-shadow: 0 0 50px rgba(255, 255, 255, 1), 0 0 80px rgba(255, 255, 255, 0.8);
        }

        60% {
            opacity: 0.8;
            transform: scale(1.3);
            box-shadow: 0 0 30px rgba(255, 255, 255, 1);
        }

        70% {
            opacity: 0.6;
            transform: scale(1.1);
        }

        80% {
            opacity: 0.4;
            transform: scale(0.9);
        }

        90% {
            opacity: 0.2;
            transform: scale(0.7);
        }

        100% {
            opacity: 0;
            transform: scale(0.5);
        }
    }

    /* Reduced motion preferences */
    @media (prefers-reduced-motion: reduce) {

        *,
        *::before,
        *::after {
            animation-duration: 0.01ms !important;
            animation-iteration-count: 1 !important;
            transition-duration: 0.01ms !important;
        }
    }

    /* Disable complex animations on mobile for better performance */
    @media (max-width: 768px) {

        .pre-order-animation,
        .cart-video-overlay,
        .hero-slide-content,
        .countdown-timer,
        .product-countdown {
            animation: none !important;
        }

        .btn::before,
        .action-btn::before,
        .category-link::before,
        .countdown-item::before,
        .hero-countdown-item::before,
        .countdown-item-small::before {
            animation: none !important;
        }

        /* Simplify hover effects on mobile */
        .product-card:hover,
        .category-card:hover,
        .btn:hover,
        .action-btn:hover,
        .category-link:hover {
            transform: none !important;
        }
    }

    /* Responsive Styles */
    @media (max-width: 1000px) {
        .hero h1 {
            font-size: 2.8rem;
        }

        .nav-links {
            display: none;
        }

        .mobile-menu-btn {
            display: block;
        }

        .mobile-menu {
            display: block;
            position: fixed;
            top: 0;
            right: -320px;
            width: 320px;
            height: 100vh;
            background: linear-gradient(135deg, rgba(0, 0, 0, 0.95), rgba(0, 0, 0, 0.98));
            backdrop-filter: blur(20px);
            z-index: 1000;
            padding: 2.5rem;
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            border-left: 1px solid rgba(212, 175, 55, 0.2);
            box-shadow: -8px 0 32px rgba(0, 0, 0, 0.5);
        }

        .mobile-menu.open {
            right: 0;
        }

        .mobile-nav-links {
            list-style: none;
            margin-top: 3rem;
        }

        .mobile-nav-links li {
            margin-bottom: 2rem;
            border-bottom: 1px solid rgba(212, 175, 55, 0.1);
            padding-bottom: 1rem;
        }

        .mobile-nav-links a {
            color: var(--secondary-color);
            text-decoration: none;
            font-size: 1.2rem;
            font-weight: 500;
            letter-spacing: 0.5px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            display: block;
            padding: 0.5rem 0;
        }

        .mobile-nav-links a:hover {
            color: var(--accent-color);
            transform: translateX(10px);
            text-shadow: 0 2px 8px rgba(212, 175, 55, 0.4);
        }

        .close-mobile-menu {
            position: absolute;
            top: 1.5rem;
            right: 1.5rem;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(212, 175, 55, 0.3);
            color: var(--secondary-color);
            font-size: 1.2rem;
            cursor: pointer;
            padding: 0.5rem;
            border-radius: 8px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .close-mobile-menu:hover {
            background: rgba(212, 175, 55, 0.1);
            border-color: var(--accent-color);
            transform: scale(1.05);
        }
    }

    @media (max-width: 768px) {
        .hero {
            height: 70vh;
        }

        .hero h1 {
            font-size: 2.2rem;
        }

        .hero p {
            font-size: 1rem;
        }

        .btn {
            padding: 0.8rem 1.8rem;
        }

        .payment-options {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 576px) {
        .container {
            padding: 0 1rem;
        }

        .hero-content {
            padding: 1rem;
        }

        .hero h1 {
            font-size: 1.8rem;
        }

        .section-title {
            font-size: 1.8rem;
        }

        .product-actions {
            flex-direction: column;
        }

    /* Hero Slideshow Mobile Styles */
    .hero-slide-content {
        padding: 0.8rem;
        text-align: center;
        max-width: 90%;
    }

    .hero-slide-title {
        font-size: 1.2rem;
    }

    .hero-slide-price {
        font-size: 1rem;
    }

    .hero-slide-category {
        font-size: 0.7rem;
    }

    .hero-slide-badge {
        font-size: 0.6rem;
        padding: 0.2rem 0.8rem;
    }

    .hero-countdown-container {
        padding: 1rem;
        margin: 1rem 0;
    }

    .hero-countdown-timer {
        gap: 0.3rem;
    }

    .hero-countdown-item {
        min-width: 50px;
        padding: 0.6rem;
    }

    .hero-countdown-number {
        font-size: 1.4rem;
    }

    .hero-countdown-label {
        font-size: 0.6rem;
    }

    .hero-countdown-separator {
        font-size: 1.2rem;
        margin: 0 0.2rem;
    }

    .hero-slide-actions {
        flex-direction: column;
        gap: 0.8rem;
    }

    .hero-slide-actions .btn {
        padding: 0.7rem 1.2rem;
        font-size: 0.8rem;
    }

    /* Product Meta Styles */
    .product-meta {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1rem;
        font-size: 0.9rem;
        color: var(--text-light);
    }

    .product-meta .product-category {
        font-weight: 500;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .product-meta .product-price {
        font-weight: 700;
        color: var(--accent-color);
        font-size: 1.1rem;
    }
    </style>
    <style>
    /* Styles for Add to Cart Video Animation */
    .cart-video-overlay {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        background-color: rgba(0, 0, 0, 0.7);
        display: none;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        z-index: 3000;
        opacity: 0;
        transition: opacity 0.5s ease;
    }

    .cart-video-overlay.show {
        display: flex;
        opacity: 1;
    }

    .cart-video {
        max-width: 400px;
        width: 80%;
        border-radius: 12px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.8);
        background-color: black;
    }

    .cart-message {
        margin-top: 20px;
        color: #FFFFFF;
        text-align: center;
        opacity: 0;
        transition: opacity 1s ease;
    }

    .cart-message.show {
        opacity: 1;
    }
    </style>
</head>

<body>
    <!-- Header -->
    <header>
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <img src="Logo.jpg" alt="Black Lady Logo" style="height: 100px; width: 100px; object-fit: cover; border-radius: 50%;" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48Y2lyY2xlIGN4PSI1MCIgY3k9IjUwIiByPSI0MCIgZmlsbD0iI2RkZCIvPjx0ZXh0IHg9IjUwIiB5PSI1NSIgdGV4dC1hbmNob3I9Im1pZGRsZSIgZm9udC1zaXplPSIxOCIgZmlsbD0iIzY2NiI+QsE8PC90ZXh0Pjwvc3ZnPg=='; this.onerror=null;">
                    <div class="logo-text">
                        <div class="logo-main">Black Lady</div>
                        <div class="logo-tagline">Strong. Stylish. You</div>
                    </div>
                </div>

                <nav class="nav-links">
                    <a href="#home">Home</a>
                    <a href="#categories">Categories</a>
                    <a href="#products">Products</a>
                    <a href="#pre-order">Pre-Order</a>
                    <a href="#contact">Contact</a>
                    <a href="logout.php">Logout</a>
                </nav>

                <div class="header-actions">
                    <div class="cart-icon" onclick="openCart()">
                        <i class="fas fa-shopping-cart"></i>
                        <span class="cart-count">0</span>
                    </div>
                <div class="user-info" style="display: flex; align-items: center; gap: 10px; background: rgba(255, 255, 255, 0.1); padding: 8px 15px; border-radius: 20px;">
                    <i class="fas fa-user"></i>
                    <span>Welcome, <?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Guest'); ?></span>
                </div>
                    <button class="mobile-menu-btn" onclick="openMobileMenu()">
                        <i class="fas fa-bars"></i>
                    </button>
                </div>
            </div>
        </div>
    </header>

    <!-- Mobile Menu -->
    <div class="mobile-menu" id="mobileMenu">
        <button class="close-mobile-menu" onclick="closeMobileMenu()">
            <i class="fas fa-times"></i>
        </button>
        <ul class="mobile-nav-links">
            <li><a href="#home">Home</a></li>
            <li><a href="#categories">Categories</a></li>
            <li><a href="#products">Products</a></li>
            <li><a href="#pre-order">Pre-Order</a></li>
            <li><a href="#contact">Contact</a></li>
        </ul>
    </div>

    <!-- Pre-order Animation -->
    <div class="pre-order-animation" id="preOrderAnimation">
        <div class="black-woman">
            <div class="woman-head"></div>
            <div class="woman-body"></div>
            <div class="woman-bag"></div>
        </div>
        <div class="reserve-icon">
            <i class="fas fa-shopping-cart"></i>
        </div>
    </div>

    <!-- Pre-order Photo Animation -->
    <div class="pre-order-animation" id="preOrderAnimationPhoto">
        <div class="black-woman-photo">
            <div class="woman-head"></div>
            <div class="woman-body"></div>
            <div class="woman-camera"></div>
            <div class="flash"></div>
        </div>
        <div class="reserve-icon">
            <i class="fas fa-camera"></i>
        </div>
    </div>

    <!-- Add to Cart Video Animation -->
    <div class="cart-video-overlay" id="cartVideoOverlay">
        <video class="cart-video" id="cartVideo" muted autoplay playsinline>
            <source src="uploads/cart.mp4" type="video/mp4">
            <!-- Fallback: You can replace this with your actual video file -->
        </video>
        <div class="cart-message" id="cartMessage">
            <i class="fas fa-check-circle"></i>
            <h3>Added to Cart!</h3>
            <p>Your item has been successfully added to your shopping cart.</p>
        </div>
    </div>


    <!-- About Us Section -->
    <section class="about-us" id="about">
        <div class="container">
            <h2 class="section-title">About Us</h2>
            <div class="about-content">
                <p>"Black Lady was created to empower Tanzanian working women with affordable elegance. Every piece is
                    handpicked to inspire confidence and sophistication."</p>
            </div>
        </div>
    </section>

    <!-- Hero Section -->
    <section class="hero" id="home">
        <div class="hero-slideshow" id="heroSlideshow">
            <?php if (!empty($hero_slideshow_products)): ?>
            <?php foreach ($hero_slideshow_products as $index => $product): ?>
        <div class="hero-slide <?php echo $index === 0 ? 'active' : ''; ?>"
            style="background-image: url('<?php echo htmlspecialchars($product['image_path']); ?>');">
            <div class="hero-slide-overlay">
                <div class="hero-slide-content">
                    <div class="hero-slide-badge">
                        <i class="fas fa-clock"></i> PRE-ORDER
                    </div>
                    <h2 class="hero-slide-title">
                        <?php echo htmlspecialchars($product['name']); ?>
                    </h2>
                    <p class="hero-slide-category">
                        <?php echo htmlspecialchars($product['category_name'] ?? 'Uncategorized'); ?>
                    </p>
                    <div class="hero-slide-price">
                        Tsh <?php echo number_format($product['price']); ?>
                    </div>
                    <div class="hero-slide-actions">
                        <button class="btn btn-primary"
                            onclick="openPreOrderModal(<?php echo $product['id']; ?>, '<?php echo addslashes($product['name']); ?>', <?php echo $product['price']; ?>, '<?php echo addslashes($product['image_path']); ?>')">
                            <i class="fas fa-calendar-check"></i> Pre-Order Now
                        </button>
                        <a href="#products" class="btn btn-secondary">
                            <i class="fas fa-eye"></i> View Details
                        </a>
                    </div>
                    <?php if ($product['pre_order_end_time']): ?>
                    <div class="hero-countdown-container">
                        <div class="hero-countdown-timer" id="hero-countdown-<?php echo $product['id']; ?>"
                            data-end-time="<?php echo strtotime($product['pre_order_end_time']) * 1000; ?>">
                            <div class="hero-countdown-item">
                                <div class="hero-countdown-number" id="hero-days-<?php echo $product['id']; ?>">00</div>
                                <div class="hero-countdown-label">d</div>
                            </div>
                            <div class="hero-countdown-separator">:</div>
                            <div class="hero-countdown-item">
                                <div class="hero-countdown-number" id="hero-hours-<?php echo $product['id']; ?>">00</div>
                                <div class="hero-countdown-label">h</div>
                            </div>
                            <div class="hero-countdown-separator">:</div>
                            <div class="hero-countdown-item">
                                <div class="hero-countdown-number" id="hero-minutes-<?php echo $product['id']; ?>">00</div>
                                <div class="hero-countdown-label">m</div>
                            </div>
                            <div class="hero-countdown-separator">:</div>
                            <div class="hero-countdown-item">
                                <div class="hero-countdown-number" id="hero-seconds-<?php echo $product['id']; ?>">00</div>
                                <div class="hero-countdown-label">s</div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
            <?php endforeach; ?>
            <?php else: ?>
            <!-- Fallback slides if no pre-order products -->
            <div class="hero-slide active"
                style="background-image: url('https://images.unsplash.com/photo-1553062407-98eeb64c6a62?ixlib=rb-1.2.1&auto=format&fit=crop&w=1349&q=80');">
                <div class="hero-slide-overlay">
                    <div class="hero-slide-content">
                        <h2 class="hero-slide-title">Luxury Handbags Collection</h2>
                        <p class="hero-slide-category">Premium Quality</p>
                        <div class="hero-slide-actions">
                            <a href="#products" class="btn btn-primary">Explore Collection</a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="hero-slide"
                style="background-image: url('https://images.unsplash.com/photo-1548036328-c9fa89d128fa?ixlib=rb-1.2.1&auto=format&fit=crop&w=1349&q=80');">
                <div class="hero-slide-overlay">
                    <div class="hero-slide-content">
                        <h2 class="hero-slide-title">Designer Bags</h2>
                        <p class="hero-slide-category">Elegant & Stylish</p>
                        <div class="hero-slide-actions">
                            <a href="#products" class="btn btn-primary">Shop Now</a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="hero-slide"
                style="background-image: url('https://images.unsplash.com/photo-1591561954557-26941169b49e?ixlib=rb-1.2.1&auto=format&fit=crop&w=1349&q=80');">
                <div class="hero-slide-overlay">
                    <div class="hero-slide-content">
                        <h2 class="hero-slide-title">Pre-Order Collection</h2>
                        <p class="hero-slide-category">Coming Soon</p>
                        <div class="hero-slide-actions">
                            <a href="#pre-order" class="btn btn-primary">Pre-Order</a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

    </section>

    <!-- Products Section -->
    <section class="products all-products" id="products-section">
        <div class="container">
            <div id="products-header">
                <h2 class="section-title">Our Collection</h2>
                <div class="view-controls">
                    <button class="view-toggle-btn active" data-view="all" onclick="showAllProducts()">All
                        Products</button>
                    <button class="view-toggle-btn" data-view="pre-order" onclick="showPreOrderProducts()">Pre-Order
                        Only</button>
                    <button class="view-toggle-btn" data-view="in-stock" onclick="showInStockProducts()">In Stock
                        Only</button>
                </div>
            </div>

            <div class="products-grid" id="main-products-grid">
                <?php
                // Display unique products by name (one per product name)
                $displayed_names = [];
                foreach ($unique_products as $product_name => $variants):
                    if (in_array($product_name, $displayed_names)) {
                        continue; // Skip if this product name has already been displayed
                    }
                    $displayed_names[] = $product_name;

                    // Collect all images from all variants
                    $all_images = [];
                    foreach ($variants as $variant) {
                        if (!empty($variant['primary_image'])) {
                            $all_images[] = $variant['primary_image'];
                        }
                        if (!empty($variant['all_images'])) {
                            $all_images = array_merge($all_images, $variant['all_images']);
                        }
                    }
                    $all_images = array_unique($all_images);

                    // Get the first variant as the main product to display
                    $main_product = $variants[0];
                    $product_id = $main_product['id'];
                    $product_name_display = htmlspecialchars($main_product['name']);
                    $product_price = $main_product['price'];
                    $product_image = htmlspecialchars($all_images[0] ?? '');
                    $category_name = htmlspecialchars($main_product['category_name'] ?? 'Uncategorized');
                    $category_id = $main_product['category_id'];
                    $stock_status = $main_product['stock_status'];
                    $pre_order_end_time = $main_product['pre_order_end_time'];
                    $variant_count = count($variants);
                    ?>
                <div class="product-card <?php echo $stock_status === 'pre_order' ? 'pre-order-product' : 'in-stock-product'; ?>"
                    onclick="showProductVariants('<?php echo addslashes($product_name); ?>')"
                    data-product-name="<?php echo addslashes($product_name); ?>"
                    data-category-id="<?php echo $category_id; ?>" data-stock-status="<?php echo $stock_status; ?>">
                    <div
                        class="product-badge <?php echo $stock_status === 'pre_order' ? 'pre-order-badge' : 'in-stock-badge'; ?>">
                        <?php echo $stock_status === 'pre_order' ? 'Pre-Order' : 'In Stock'; ?>
                    </div>
                    <?php if ($variant_count > 1): ?>
                    <div class="variants-badge">
                        <i class="fas fa-palette"></i> <?php echo $variant_count; ?> colors
                    </div>
                    <?php endif; ?>
                    <div class="product-img-container" onclick="event.stopPropagation(); openImageGallery('<?php echo addslashes($product_name); ?>')" style="cursor: pointer;">
                    <img src="<?php echo $product_image; ?>" alt="<?php echo $product_name_display; ?>" class="product-img" loading="lazy" onerror="handleImageError(this, '<?php echo addslashes($product_name_display); ?>')">
                    </div>
                    <?php if (count($all_images) > 1): ?>
                    <div class="all-images">
                        <?php
    $maxThumbs = 3;
                        $displayCount = min($maxThumbs, count($all_images) - 1);
                        for ($i = 1; $i <= $displayCount; $i++) {
                            if (isset($all_images[$i]) && !empty($all_images[$i])) {
                                echo '<div class="image-thumb" onclick="event.stopPropagation(); changeMainImage(this, \'' . htmlspecialchars($all_images[$i]) . '\')"><img src="' . htmlspecialchars($all_images[$i]) . '" alt="Image ' . ($i+1) . '" loading="lazy" onerror="handleImageError(this, \'Thumbnail\'); this.parentElement.style.display=\'none\'"></div>';
                            }
                        }
                        if (count($all_images) > 4) {
                            echo '<div class="image-thumb more-button" onclick="event.stopPropagation(); openImageGallery(\'' . addslashes($product_name) . '\')">more</div>';
                        }
                        ?>
                    </div>
                    <?php endif; ?>
                    <div class="product-info">
                        <div class="product-title-row">
                            <h3 class="product-title"><?php echo $product_name_display; ?></h3>
                            <?php if ($stock_status === 'pre_order' && $pre_order_end_time): ?>
                            <div class="product-actions" style="display: flex; flex-direction: column; gap: 0.5rem;">
                                <button class="action-btn buy-now"
                                    onclick="event.stopPropagation(); openPreOrderModal(<?php echo $product_id; ?>, '<?php echo addslashes($product_name); ?>', <?php echo $product_price; ?>, '<?php echo addslashes($product_image); ?>')">
                                    <i class="fas fa-calendar-check"></i> Pre-Order
                                </button>
                                <a href="#products" class="action-btn btn-secondary"
                                    style="text-align: center; padding: 0.8rem 1.5rem; font-size: 0.9rem; border-radius: 25px; text-transform: uppercase; letter-spacing: 0.5px; font-weight: 600; cursor: pointer; border: 2px solid transparent; background: rgba(255, 255, 255, 0.2); color: var(--secondary-color); backdrop-filter: blur(10px);">
                                    <i class="fas fa-eye"></i> View Details
                                </a>
                                <div class="product-countdown" id="countdown-<?php echo $product_id; ?>"
                                    data-end-time="<?php echo strtotime($pre_order_end_time) * 1000; ?>"
                                    style="max-width: 140px; margin: 0 auto;">
                                    <div class="countdown-timer-small"
                                        style="font-size: 0.7rem; display: flex; justify-content: center; gap: 0.2rem;">
                                        <div class="countdown-item-small"
                                            style="min-width: 25px; padding: 2px 4px; border-radius: 6px;">
                                            <div class="countdown-number-small" id="days-<?php echo $product_id; ?>"
                                                style="font-size: 0.9rem;">00</div>
                                            <div class="countdown-label-small" style="font-size: 0.5rem;">Days</div>
                                        </div>
                                        <div class="countdown-separator-small"
                                            style="font-size: 0.9rem; margin: 0 2px;">:</div>
                                        <div class="countdown-item-small"
                                            style="min-width: 25px; padding: 2px 4px; border-radius: 6px;">
                                            <div class="countdown-number-small" id="hours-<?php echo $product_id; ?>"
                                                style="font-size: 0.9rem;">00</div>
                                            <div class="countdown-label-small" style="font-size: 0.5rem;">Hours</div>
                                        </div>
                                        <div class="countdown-separator-small"
                                            style="font-size: 0.9rem; margin: 0 2px;">:</div>
                                        <div class="countdown-item-small"
                                            style="min-width: 25px; padding: 2px 4px; border-radius: 6px;">
                                            <div class="countdown-number-small" id="minutes-<?php echo $product_id; ?>"
                                                style="font-size: 0.9rem;">00</div>
                                            <div class="countdown-label-small" style="font-size: 0.5rem;">Min</div>
                                        </div>
                                        <div class="countdown-separator-small"
                                            style="font-size: 0.9rem; margin: 0 2px;">:</div>
                                        <div class="countdown-item-small"
                                            style="min-width: 25px; padding: 2px 4px; border-radius: 6px;">
                                            <div class="countdown-number-small" id="seconds-<?php echo $product_id; ?>"
                                                style="font-size: 0.9rem;">00</div>
                                            <div class="countdown-label-small" style="font-size: 0.5rem;">Sec</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php else: ?>
                            <div class="product-actions" style="margin-top: 1rem;">
                                <button class="action-btn buy-now"
                                    onclick="event.stopPropagation(); buyNow(<?php echo $product_id; ?>, '<?php echo addslashes($product_name); ?>', <?php echo $product_price; ?>, '<?php echo addslashes($product_image); ?>')">
                                    <i class="fas fa-bolt"></i> Buy Now
                                </button>
                            </div>
                            <?php endif; ?>
                        </div>
    <div class="product-meta">
        <p class="product-category"><?php echo $category_name; ?></p>
        <p class="product-price"><?php echo $product_price > 0 ? 'Tsh ' . number_format($product_price) : ''; ?></p>
    </div>
    <div class="product-actions">
                            <div class="quantity-selector"
                                style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.5rem;">
                                <label for="quantity-<?php echo $product_id; ?>"
                                    style="font-size: 0.9rem; font-weight: 500;">Qty:</label>
                                <input type="number" id="quantity-<?php echo $product_id; ?>" min="1" value="1"
                                    style="width: 60px; padding: 0.5rem; border: 1px solid #ddd; border-radius: 4px; text-align: center;">
                            </div>
                            <button class="action-btn add-to-cart"
                                onclick="event.stopPropagation(); addToCart(<?php echo $product_id; ?>, '<?php echo addslashes($product_name); ?>', <?php echo $product_price; ?>, '<?php echo addslashes($product_image); ?>', parseInt(document.getElementById('quantity-<?php echo $product_id; ?>').value))">
                                <i class="fas fa-shopping-cart"></i> Add to Cart
                            </button>
                            <?php if ($stock_status === 'pre_order'): ?>
                            <button class="action-btn buy-now"
                                onclick="event.stopPropagation(); openPreOrderModal(<?php echo $product_id; ?>, '<?php echo addslashes($product_name); ?>', <?php echo $product_price; ?>, '<?php echo addslashes($product_image); ?>')">
                                <i class="fas fa-calendar-check"></i> Pre-Order
                            </button>
                            <?php else: ?>
                            <button class="action-btn buy-now"
                                onclick="event.stopPropagation(); buyNow(<?php echo $product_id; ?>, '<?php echo addslashes($product_name); ?>', <?php echo $product_price; ?>, '<?php echo addslashes($product_image); ?>')">
                                <i class="fas fa-bolt"></i> Buy Now
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php if (empty($unique_products)): ?>
                    <p class="no-products">No products available at the moment.</p>
                <?php endif; ?>
            </div>
        </div>
    </section>





    <!-- Testimonials -->
    <section class="testimonials">
        <div class="container">
            <h2 class="section-title">What Our Customers Say</h2>
            <div class="testimonials-grid">
                <div class="testimonial-card">
                    <p class="testimonial-text">"I love my bag from Black Lady! It makes me feel so confident, and the
                        delivery was super fast."</p>
                    <div class="testimonial-author">
                        <div class="author-info">
                            <h4>Aisha</h4>
                            <img src="https://source.unsplash.com/200x200/?african-lady,face" alt="African Woman"
                                class="author-avatar">

                            <p class="author-location">Dar es Salaam</p>
                        </div>
                    </div>
                </div>

                <div class="testimonial-card">
                    <p class="testimonial-text">"The quality is exceptional for the price. I've received so many
                        compliments on my handbag!"</p>
                    <div class="testimonial-author">
                        <img src="https://source.unsplash.com/200x200/?african-lady,face" alt="African Woman"
                            class="author-avatar">
                        <div class="author-info">
                            <h4>Neema</h4>
                            <p class="author-location">Arusha</p>
                        </div>
                    </div>
                </div>

                <div class="testimonial-card">
                    <p class="testimonial-text">"Pre-ordering was so easy, and I got my bag before it was even available
                        in stores. Amazing service!"</p>
                    <div class="testimonial-author">
                        <img src="https://source.unsplash.com/200x200/?african-lady,face" alt="African Woman"
                            class="author-avatar">
                        <div class="author-info">
                            <h4>Sarah</h4>
                            <p class="author-location">Mwanza</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer id="contact">
        <div class="container">
            <div class="footer-grid">
                <div class="footer-col">
                    <h3>Black Lady</h3>
                    <p>Luxury handbags at affordable prices. We bring style and elegance to your doorstep.</p>
                    <div class="social-links">
                        <a href="https://www.facebook.com/share/1BrNx6GVYM/" class="social-link"><i
                                class="fab fa-facebook-f"></i></a>
                        <a href="https://www.instagram.com/blackladytz3?dGF3ZG0ydGJKM3Byigsh=" class="social-link"><i class="fab fa-instagram"></i></a>
                        <a href="#" class="social-link"><i class="fab fa-twitter"></i></a>
                        <a href="https://wa.me/255710152315" class="social-link"><i class="fab fa-whatsapp"></i></a>
                    </div>
                </div>

                <div class="footer-col">
                    <h3>Quick Links</h3>
                    <ul class="footer-links">
                        <li><a href="#home">Home</a></li>
                        <li><a href="#categories">Categories</a></li>
                        <li><a href="#products">Products</a></li>
                        <li><a href="#pre-order">Pre-Order</a></li>
                        <li><a href="#contact">Contact Us</a></li>
                    </ul>
                </div>

                <div class="footer-col">
                    <h3>Contact Info</h3>
                    <ul class="footer-links">
                        <ul>
                            <li>
                                <i class="fas fa-phone"></i>
                                <a href="tel:+255710152315" aria-label="Call +255 710152315">+255 710152315</a>
                            </li>

                            <li>
                                <i class="fas fa-envelope"></i>
                                <a href="mailto:blackyladytz3@gmail.com?subject=Hello%20from%20website"
                                    aria-label="Email blackyladytz3 at gmail">
                                    blackyladytz3@gmail.com
                                </a>
                            </li>

                            <li>
                                <i class="fas fa-map-marker-alt"></i>
                                Dar es Salaam, Tanzania
                            </li>
                        </ul>

                    </ul>
                </div>
            </div>

            <div class="footer-bottom">
                <p>&copy; 2024 Black Lady Luxury Handbags. All rights reserved.</p>
            </div>
        </div>
    </footer>

    <!-- WhatsApp Float -->
    <a href="https://wa.me/255710152315?text=Hello! I would like to inquire about your luxury handbags."
        class="whatsapp-float" target="_blank">
        <i class="fab fa-whatsapp"></i>
    </a>

    <!-- Cart Modal -->
    <div class="modal" id="cartModal">
        <div class="modal-content">
            <button class="close-modal" onclick="closeCart()">&times;</button>
            <div class="modal-header">
                <h2>Your Shopping Cart</h2>
            </div>
            <div class="modal-body">
                <div id="cartItems">
                    <!-- Cart items will be dynamically inserted here -->
                    <p class="empty-cart-message">Your cart is empty</p>
                </div>
                <div class="cart-total">
                    <strong>Total: Tsh <span id="cartTotal">0</span></strong>
                </div>
            </div>
            <div class="modal-footer">
                <a href="#" class="btn" id="whatsappOrderBtn" target="_blank"
                    onclick="return checkCartBeforeWhatsAppOrder()">
                    <i class="fab fa-whatsapp"></i> Complete Order via WhatsApp
                </a>
            </div>
        </div>
    </div>

    <!-- Welcome Instruction Modal -->
    <div class="modal" id="welcomeModal">
        <div class="modal-content welcome-modal-content">
            <button class="close-modal" onclick="closeWelcomeModal()">&times;</button>
            <div class="modal-header">
                <h2>Welcome to Blacky Bags!</h2>
            </div>
            <div class="modal-body">
                <div class="welcome-content">
                    <div class="welcome-icon">
                        <i class="fas fa-hand-pointer"></i>
                    </div>
                    <p class="welcome-message">
                        <strong>Click on any product image</strong> to view all available colors and variants for that
                        product!
                    </p>
                    <div class="welcome-features">
                        <div class="feature-item">
                            <i class="fas fa-palette"></i>
                            <span>Multiple Colors Available</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-shopping-cart"></i>
                            <span>Easy Shopping Experience</span>
                        </div>
                        <div class="feature-item">
                            <i class="fas fa-clock"></i>
                            <span>Pre-order Options</span>
                        </div>
                    </div>
                    <div class="welcome-actions">
                        <button class="btn primary-btn" onclick="closeWelcomeModal()">Got it!</button>
                        <label class="dont-show-again">
                            <input type="checkbox" id="dontShowAgain" onchange="handleDontShowAgain()">
                            Don't show this again
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Product Variants Modal -->
    <div class="modal" id="productVariantsModal">
        <div class="modal-content">
            <button class="close-modal" onclick="closeProductVariantsModal()">&times;</button>
            <div class="modal-header">
                <h2 id="productVariantsTitle">Product Variants</h2>
            </div>
            <div class="modal-body">
                <div id="productVariantsGrid" class="products-grid">
                    <!-- Product variants will be dynamically inserted here -->
                </div>
            </div>
        </div>
    </div>

    <!-- Image Gallery Modal -->
    <div class="modal" id="imageGalleryModal">
        <div class="modal-content gallery-modal-content">
            <button class="close-modal" onclick="closeImageGalleryModal()">&times;</button>
            <div class="modal-body">
                <div class="gallery-container">
                    <button class="gallery-nav gallery-prev" onclick="changeGalleryImage(-1)">
                        <i class="fas fa-chevron-left"></i>
                    </button>
                    <div class="gallery-main-image">
                        <img id="galleryMainImg" src="" alt="Product Image">
                    </div>
                    <button class="gallery-nav gallery-next" onclick="changeGalleryImage(1)">
                        <i class="fas fa-chevron-right"></i>
                    </button>
                </div>
                <div class="gallery-thumbnails" id="galleryThumbnails">
                    <!-- Thumbnails will be dynamically inserted here -->
                </div>
            <div class="gallery-counter">
                <span id="galleryCounter">1 / 1</span>
            </div>
            <div class="gallery-product-info" id="galleryProductInfo" style="display: none;">
                <h3 id="galleryProductName"></h3>
                <div class="product-meta">
                    <p id="galleryProductCategory" class="product-category"></p>
                    <p id="galleryProductPrice" class="product-price"></p>
                </div>
                <div class="quantity-selector" style="display: flex; align-items: center; gap: 0.5rem; margin: 1rem 0;">
                    <label for="galleryQuantity" style="font-size: 0.9rem; font-weight: 500;">Qty:</label>
                    <input type="number" id="galleryQuantity" min="1" value="1" style="width: 60px; padding: 0.5rem; border: 1px solid #ddd; border-radius: 4px; text-align: center;">
                </div>
                <div class="gallery-product-actions" id="galleryProductActions">
                    <!-- Actions will be dynamically inserted here -->
                </div>
            </div>
        </div>
    </div>
</div>

    <!-- Pre-order Modal -->
    <div class="modal" id="preOrderModal">
        <div class="modal-content">
            <button class="close-modal" onclick="closePreOrderModal()">&times;</button>
            <div class="modal-header">
                <h2><i class="fas fa-calendar-check"></i> Pre-Order Product</h2>
            </div>
            <div class="modal-body">
                <div class="pre-order-product-info">
                    <img id="preOrderProductImage" src="" alt="Product"
                        style="width: 80px; height: 80px; object-fit: cover; border-radius: 8px; margin-right: 15px;"
                        loading="lazy" onerror="handleImageError(this, 'Pre-order Product')">
                    <div>
                        <h3 id="preOrderProductName"></h3>
                        <p id="preOrderProductPrice" class="product-price"></p>
                    </div>
                </div>

                <form class="pre-order-form" method="POST" action="">
                    <input type="hidden" name="product_id" id="preOrderProductId">
                    <input type="hidden" name="pre_order_submit" value="1">

                    <div class="form-group">
                        <label class="form-label" for="customer_name"><i class="fas fa-user"></i> Full Name</label>
                        <input type="text" id="customer_name" name="customer_name" class="form-control" required
                            placeholder="Enter your full name">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="customer_phone"><i class="fas fa-phone"></i> Phone Number</label>
                        <input type="tel" id="customer_phone" name="customer_phone" class="form-control" required
                            placeholder="+255 XXX XXX XXX">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="customer_location"><i class="fas fa-map-marker-alt"></i> Delivery
                            Location</label>
                        <textarea id="customer_location" name="customer_location" class="form-control" required
                            placeholder="Enter your delivery address"></textarea>
                    </div>

                    <div class="form-group">
                        <label class="form-label"><i class="fas fa-credit-card"></i> Payment Option</label>
                        <div class="payment-options">
                            <div class="payment-option" onclick="selectPaymentOption('full', this)">
                                <input type="radio" name="payment_option" value="full" id="payment_full" required>
                                <label for="payment_full">
                                    <div class="payment-title">Full Payment</div>
                                    <div class="payment-amount" id="full-amount">Tsh 0</div>
                                </label>
                            </div>
                            <div class="payment-option" onclick="selectPaymentOption('half', this)">
                                <input type="radio" name="payment_option" value="half" id="payment_half">
                                <label for="payment_half">
                                    <div class="payment-title">50% Advance Payment</div>
                                    <div class="payment-amount" id="half-amount">Tsh 0</div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="form-summary">
                        <div class="summary-item">
                            <span>Product:</span>
                            <span id="summary-product">Product Name</span>
                        </div>
                        <div class="summary-item">
                            <span>Amount to Pay:</span>
                            <span id="summary-amount">Please select payment option</span>
                        </div>
                    </div>

                    <button type="submit" class="btn" style="width: 100%; margin-top: 1.5rem;">
                        <i class="fab fa-whatsapp"></i> Proceed to WhatsApp Payment
                    </button>

                    <p class="form-note">
                        <i class="fas fa-info-circle"></i>
                        You will be redirected to WhatsApp to complete your order
                    </p>
                </form>
            </div>
        </div>
    </div>

    <script>
    // Image error handling and fallback
    function handleImageError(img, context) {
        // Set fallback to a placeholder image (data URI for simple bag icon)
        const fallbackSrc = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjIwMCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48cmVjdCB3aWR0aD0iMTAwJSIgaGVpZ2h0PSIxMDAlIiBmaWxsPSIjZjBmMGYwIi8+PHRleHQgeD0iNTAlIiB5PSI1MCUiIGR5PSIuM2VtIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIiBmb250LXNpemU9IjE0IiBmaWxsPSIjY2NjIj5CYWcgUGxhY2Vob2xkZXI8L3RleHQ+PC9zdmc+';
        img.src = fallbackSrc;
        img.onerror = null; // Prevent infinite loop
        console.warn(`Image failed to load for ${context}: ${img.src}`);
        
        // Optional: Hide or show placeholder styling
        if (context === 'Thumbnail') {
            img.style.display = 'none';
        }
    }

    // Preload images function
    function preloadImages(imageArray) {
        imageArray.forEach(src => {
            if (src && src.trim() !== '') {
                const link = document.createElement('link');
                link.rel = 'preload';
                link.as = 'image';
                link.href = src;
                document.head.appendChild(link);
            }
        });
    }

    // Preload product images on load
    document.addEventListener('DOMContentLoaded', function() {
        const allImages = [];
        Object.values(groupedProducts).flat().forEach(product => {
            if (product.primary_image) allImages.push(product.primary_image);
            if (product.all_images) product.all_images.forEach(img => { if (img) allImages.push(img); });
        });
        // Dedupe and preload unique
        const uniqueImages = [...new Set(allImages.filter(img => img && img.trim() !== ''))];
        preloadImages(uniqueImages.slice(0, 15)); // Increased limit for better performance
    });

    // Grouped products data for variants modal
    const groupedProducts = <?php echo json_encode($unique_products); ?>;

    // Detect mobile device and disable heavy animations
    const isMobile = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent) ||
        window.innerWidth <= 768;

    if (isMobile) {
        // Disable heavy animations on mobile
        const style = document.createElement('style');
        style.textContent = `
            .pre-order-animation,
            .cart-video-overlay,
            .hero-slide-content,
            .countdown-timer,
            .product-countdown {
                animation: none !important;
            }
        `;
        document.head.appendChild(style);
    }

    // Cart functionality
    let cart = [];

    function loadCart() {
        const savedCart = localStorage.getItem('cart');
        if (savedCart) {
            cart = JSON.parse(savedCart);
            updateCartUI();
        }
    }

    function saveCart() {
        localStorage.setItem('cart', JSON.stringify(cart));
    }

    function addToCart(id, name, price, image, quantity = 1) {
        // Validate quantity
        quantity = Math.max(1, parseInt(quantity) || 1);

        // Check if product already in cart
        const existingItem = cart.find(item => item.id === id);

        if (existingItem) {
            existingItem.quantity += quantity;
        } else {
            cart.push({
                id: id,
                name: name,
                price: price,
                image: image,
                quantity: quantity
            });
        }

        saveCart();
        updateCartUI();

        // Animate cart count
        animateCartCount();

        // Show video and message animation
        showCartVideoAnimation();

        // Show notification
        showNotification(`${quantity} x ${name} added to cart!`);
    }

    function animateCartCount() {
        const cartCount = document.querySelector('.cart-count');
        if (cartCount) {
            cartCount.style.transform = 'scale(1.2)';
            cartCount.style.color = '#D4AF37';
            setTimeout(() => {
                cartCount.style.transform = 'scale(1)';
                cartCount.style.color = '';
            }, 300);
        }
    }

    function removeFromCart(id) {
        cart = cart.filter(item => item.id !== id);
        saveCart();
        updateCartUI();
    }

    function updateCartUI() {
        const cartCount = document.querySelector('.cart-count');
        const cartItems = document.getElementById('cartItems');
        const cartTotal = document.getElementById('cartTotal');
        const whatsappBtn = document.getElementById('whatsappOrderBtn');

        // Update cart count in header
        if (cartCount) {
            const totalItems = cart.reduce((total, item) => total + item.quantity, 0);
            cartCount.textContent = totalItems;
            // Hide cart count if empty
            if (totalItems === 0) {
                cartCount.style.display = 'none';
            } else {
                cartCount.style.display = 'flex';
            }
        }

        // Update cart items
        if (cartItems) {
            let total = 0;
            if (cart.length === 0) {
                cartItems.innerHTML = '<p class="empty-cart-message">Your cart is empty</p>';
            } else {
                let itemsHTML = '';

                cart.forEach(item => {
                    const itemTotal = item.price * item.quantity;
                    total += itemTotal;

                    itemsHTML += `
                        <div class="cart-item" style="display: flex; align-items: center; margin-bottom: 1rem; padding-bottom: 1rem; border-bottom: 1px solid #eee;">
                            <img src="${item.image}" alt="${item.name}" style="width: 60px; height: 60px; object-fit: cover; border-radius: 8px; margin-right: 15px;">
                            <div style="flex-grow: 1;">
                                <h4 style="margin-bottom: 0.5rem;">${item.name}</h4>
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <div>
                                        <span>Tsh ${item.price.toLocaleString()} x ${item.quantity}</span>
                                    </div>
                                    <button onclick="removeFromCart(${item.id})" style="background: none; border: none; color: #dc3545; cursor: pointer;">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>`;
                });

                cartItems.innerHTML = itemsHTML;

                // Update WhatsApp link
                if (whatsappBtn) {
                    let whatsappMessage = `Hello! I would like to order:%0A%0A`;
                    cart.forEach(item => {
                        whatsappMessage +=
                            `- ${item.name} (Qty: ${item.quantity}) - Tsh ${(item.price * item.quantity).toLocaleString()}%0A`;
                    });
                    whatsappMessage += `%0ATotal: Tsh ${total.toLocaleString()}%0A%0APlease confirm my order.`;

                    whatsappBtn.href = `https://wa.me/255710152315?text=${whatsappMessage}`;
                }
            }
            // Always update the total
            cartTotal.textContent = total.toLocaleString();
        }
    }

    function openCart() {
        document.getElementById('cartModal').style.display = 'block';
    }

    function closeCart() {
        document.getElementById('cartModal').style.display = 'none';
    }

    // Pre-order functionality
    let currentProductPrice = 0;

    function openPreOrderModal(id, name, price, imagePath) {
        // Show pre-order animation first
        showPreOrderPhotoAnimation();

        // Set product details
        document.getElementById('preOrderProductId').value = id;
        document.getElementById('preOrderProductName').textContent = name;
        document.getElementById('preOrderProductPrice').textContent = `Tsh ${price.toLocaleString()}`;
        document.getElementById('preOrderProductImage').src = imagePath;
        document.getElementById('summary-product').textContent = name;

        currentProductPrice = price;

        // Calculate and display payment amounts
        document.getElementById('full-amount').textContent = `Tsh ${price.toLocaleString()}`;
        document.getElementById('half-amount').textContent = `Tsh ${(price * 0.5).toLocaleString()}`;

        // Reset form
        document.getElementById('customer_name').value = '';
        document.getElementById('customer_phone').value = '';
        document.getElementById('customer_location').value = '';

        // Reset payment options
        document.querySelectorAll('.payment-option').forEach(option => {
            option.classList.remove('selected');
        });
        document.querySelectorAll('input[name="payment_option"]').forEach(input => {
            input.checked = false;
        });

        // Reset summary
        document.getElementById('summary-amount').textContent = 'Please select payment option';

        // Open modal after animation
        setTimeout(() => {
            document.getElementById('preOrderModal').style.display = 'block';
        }, 500);
    }

    function showPreOrderAnimation() {
        const animation = document.getElementById('preOrderAnimation');
        animation.classList.add('show');

        // Hide animation after 0.5 seconds
        setTimeout(() => {
            animation.classList.remove('show');
        }, 500);
    }

    function showPreOrderPhotoAnimation() {
        const animation = document.getElementById('preOrderAnimationPhoto');
        animation.classList.add('show');

        // Hide animation after 0.5 seconds
        setTimeout(() => {
            animation.classList.remove('show');
        }, 500);
    }

    function closePreOrderModal() {
        document.getElementById('preOrderModal').style.display = 'none';
    }

    function selectPaymentOption(value, element) {
        // Update UI
        document.querySelectorAll('.payment-option').forEach(option => {
            option.classList.remove('selected');
        });
        element.classList.add('selected');

        // Update the radio button
        document.querySelector(`input[value="${value}"]`).checked = true;

        // Update summary
        const amount = value === 'full' ? currentProductPrice : currentProductPrice * 0.5;
        document.getElementById('summary-amount').textContent = `Tsh ${amount.toLocaleString()}`;
    }

    // Buy now function
    function buyNow(id, name, price, image) {
        const quantity = parseInt(document.getElementById(`quantity-${id}`).value) || 1;
        addToCart(id, name, price, image, quantity);
        openCart();
    }

    // Mobile menu functionality
    function openMobileMenu() {
        document.getElementById('mobileMenu').classList.add('open');
    }

    function closeMobileMenu() {
        document.getElementById('mobileMenu').classList.remove('open');
    }

    // Notification function
    function showNotification(message) {
        // Create notification element
        const notification = document.createElement('div');
        notification.style.position = 'fixed';
        notification.style.bottom = '20px';
        notification.style.right = '20px';
        notification.style.backgroundColor = '#28a745';
        notification.style.color = 'white';
        notification.style.padding = '12px 20px';
        notification.style.borderRadius = '6px';
        notification.style.boxShadow = '0 4px 12px rgba(0, 0, 0, 0.1)';
        notification.style.zIndex = '1000';
        notification.style.opacity = '0';
        notification.style.transform = 'translateY(20px)';
        notification.style.transition = 'all 0.3s ease';
        notification.textContent = message;

        document.body.appendChild(notification);

        // Animate in
        setTimeout(() => {
            notification.style.opacity = '1';
            notification.style.transform = 'translateY(0)';
        }, 10);

        // Remove after 3 seconds
        setTimeout(() => {
            notification.style.opacity = '0';
            notification.style.transform = 'translateY(20px)';
            setTimeout(() => {
                document.body.removeChild(notification);
            }, 300);
        }, 3000);
    }

    // Close modals when clicking outside
    window.onclick = function(event) {
        const cartModal = document.getElementById('cartModal');
        if (event.target === cartModal) {
            closeCart();
        }

        const preOrderModal = document.getElementById('preOrderModal');
        if (event.target === preOrderModal) {
            closePreOrderModal();
        }

        const productVariantsModal = document.getElementById('productVariantsModal');
        if (event.target === productVariantsModal) {
            closeProductVariantsModal();
        }
    }

    // Function to change main image when thumbnail is clicked
    function changeMainImage(thumb, newSrc) {
        // Find the main image in the parent product-card
        const productCard = thumb.closest('.product-card');
        const mainImg = productCard.querySelector('.product-img');
        
        if (mainImg) {
            // Update the image source
            mainImg.src = newSrc;
            
            // Add a subtle animation
            mainImg.style.transform = 'scale(1.1)';
            mainImg.style.transition = 'transform 0.2s ease';
            
            setTimeout(() => {
                mainImg.style.transform = 'scale(1)';
            }, 200);
            
            // Optional: highlight the clicked thumbnail
            thumb.style.borderColor = '#D4AF37';
            setTimeout(() => {
                thumb.style.borderColor = 'transparent';
            }, 500);
        }
    }

    // Initialize on page load
    document.addEventListener('DOMContentLoaded', function() {
        loadCart();
        initHeroSlideshow();
        initHeroCountdowns();
        // Removed initMainHeroCountdown() call as it's no longer used
        initProductCountdowns();
        updateCartUI(); // Ensure cart count is updated on page load
        // Removed initializeCategoryFilters() call as category filters are removed
    });

    // Show products of the clicked product's category
    function showCategoryProducts(categoryId, categoryName) {
        const grid = document.getElementById('main-products-grid');
        const allProducts = grid.querySelectorAll('.product-card');

        // Hide all products initially
        allProducts.forEach(product => {
            product.style.display = 'none';
        });

        // Show only products with matching categoryId
        allProducts.forEach(product => {
            if (parseInt(product.getAttribute('data-category-id')) === categoryId) {
                product.style.display = 'block';
            }
        });

        // Update header to show current category and add back button
        const header = document.getElementById('products-header');
        header.innerHTML = `
            <h2 class="section-title">${categoryName}</h2>
            <button class="btn" onclick="showAllProducts()">Back to All Products</button>
        `;
    }

    // Show all products
    function showAllProducts() {
        const grid = document.getElementById('main-products-grid');
        const allProducts = grid.querySelectorAll('.product-card');

        allProducts.forEach(product => {
            product.style.display = 'block';
        });

        // Reset header to default
        const header = document.getElementById('products-header');
        header.innerHTML = `
            <h2 class="section-title">Our Collection</h2>
            <div class="view-controls">
                <button class="view-toggle-btn active" data-view="all" onclick="showAllProducts()">All Products</button>
                <button class="view-toggle-btn" data-view="pre-order" onclick="showPreOrderProducts()">Pre-Order Only</button>
                <button class="view-toggle-btn" data-view="in-stock" onclick="showInStockProducts()">In Stock Only</button>
            </div>
        `;
    }

    // Show only pre-order products
    function showPreOrderProducts() {
        const grid = document.getElementById('main-products-grid');
        const allProducts = grid.querySelectorAll('.product-card');

        allProducts.forEach(product => {
            if (product.classList.contains('pre-order-product')) {
                product.style.display = 'block';
            } else {
                product.style.display = 'none';
            }
        });

        // Update header to indicate filter
        const header = document.getElementById('products-header');
        header.innerHTML = `
            <h2 class="section-title">Pre-Order Products</h2>
            <button class="btn" onclick="showAllProducts()">Back to All Products</button>
        `;
    }

    // Show only in-stock products
    function showInStockProducts() {
        const grid = document.getElementById('main-products-grid');
        const allProducts = grid.querySelectorAll('.product-card');

        allProducts.forEach(product => {
            if (product.classList.contains('in-stock-product')) {
                product.style.display = 'block';
            } else {
                product.style.display = 'none';
            }
        });

        // Update header to indicate filter
        const header = document.getElementById('products-header');
        header.innerHTML = `
            <h2 class="section-title">In Stock Products</h2>
            <button class="btn" onclick="showAllProducts()">Back to All Products</button>
        `;
    }

    // Initialize individual product countdown timers
    function initProductCountdowns() {
        const countdownElements = document.querySelectorAll('.product-countdown');

        countdownElements.forEach(element => {
            const productId = element.id.replace('countdown-', '');
            const endTime = parseInt(element.dataset.endTime);

            if (endTime && endTime > 0) {
                updateProductCountdown(productId, endTime);
                // Update every second
                setInterval(() => updateProductCountdown(productId, endTime), 1000);
            }
        });
    }

    function updateProductCountdown(productId, endTime) {
        const now = new Date().getTime();
        const distance = endTime - now;

        if (distance > 0) {
            // Time calculations
            const days = Math.floor(distance / (1000 * 60 * 60 * 24));
            const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((distance % (1000 * 60)) / 1000);

            // Update the countdown display
            document.getElementById(`days-${productId}`).textContent = days.toString().padStart(2, '0');
            document.getElementById(`hours-${productId}`).textContent = hours.toString().padStart(2, '0');
            document.getElementById(`minutes-${productId}`).textContent = minutes.toString().padStart(2, '0');
            document.getElementById(`seconds-${productId}`).textContent = seconds.toString().padStart(2, '0');
        } else {
            // Countdown expired - hide the countdown and disable pre-order button
            const countdownElement = document.getElementById(`countdown-${productId}`);
            if (countdownElement) {
                countdownElement.style.display = 'none';
            }

            // Disable pre-order button for this product
            const preOrderButton = document.querySelector(`button[onclick*="openPreOrderModal(${productId},"]`);
            if (preOrderButton) {
                preOrderButton.disabled = true;
                preOrderButton.innerHTML = '<i class="fas fa-times"></i> Pre-Order Closed';
                preOrderButton.style.opacity = '0.5';
            }
        }
    }

    // Hero slideshow functionality
    let currentSlide = 0;
    const slides = document.querySelectorAll('.hero-slide');
    const totalSlides = slides.length;

    function initHeroSlideshow() {
        if (slides.length > 0) {
            setInterval(nextSlide, 6000); // Change slide every 6 seconds
        }
    }

    function nextSlide() {
        slides[currentSlide].classList.remove('active');
        currentSlide = (currentSlide + 1) % totalSlides;
        slides[currentSlide].classList.add('active');
    }

    // Initialize main hero countdown timer
    function initMainHeroCountdown() {
        const mainCountdownElement = document.getElementById('main-hero-countdown');
        if (mainCountdownElement) {
            const endTime = parseInt(mainCountdownElement.dataset.endTime);
            if (endTime && endTime > 0) {
                updateMainHeroCountdown(endTime);
                // Update every second
                setInterval(() => updateMainHeroCountdown(endTime), 1000);
            }
        }
    }

    function updateMainHeroCountdown(endTime) {
        const now = new Date().getTime();
        const distance = endTime - now;

        if (distance > 0) {
            // Time calculations
            const days = Math.floor(distance / (1000 * 60 * 60 * 24));
            const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((distance % (1000 * 60)) / 1000);

            // Update the countdown display
            document.getElementById('main-hero-days').textContent = days.toString().padStart(2, '0');
            document.getElementById('main-hero-hours').textContent = hours.toString().padStart(2, '0');
            document.getElementById('main-hero-minutes').textContent = minutes.toString().padStart(2, '0');
            document.getElementById('main-hero-seconds').textContent = seconds.toString().padStart(2, '0');

            // Update status
            const statusElement = document.getElementById('main-hero-status');
            if (statusElement) {
                statusElement.innerHTML = '<p><i class="fas fa-clock"></i> Pre-order is active</p>';
                statusElement.classList.remove('expired');
            }
        } else {
            // Countdown expired
            document.getElementById('main-hero-days').textContent = '00';
            document.getElementById('main-hero-hours').textContent = '00';
            document.getElementById('main-hero-minutes').textContent = '00';
            document.getElementById('main-hero-seconds').textContent = '00';

            // Update status
            const statusElement = document.getElementById('main-hero-status');
            if (statusElement) {
                statusElement.innerHTML = '<p><i class="fas fa-exclamation-triangle"></i> Pre-order has ended</p>';
                statusElement.classList.add('expired');
            }
        }
    }

    // Initialize hero countdown timers
    function initHeroCountdowns() {
        const heroCountdownElements = document.querySelectorAll('.hero-countdown-timer');

        heroCountdownElements.forEach(element => {
            const productId = element.id.replace('hero-countdown-', '');
            const endTime = parseInt(element.dataset.endTime);

            if (endTime && endTime > 0) {
                updateHeroCountdown(productId, endTime);
                // Update every second
                setInterval(() => updateHeroCountdown(productId, endTime), 1000);
            }
        });
    }

    function updateHeroCountdown(productId, endTime) {
        const now = new Date().getTime();
        const distance = endTime - now;

        if (distance > 0) {
            // Time calculations
            const days = Math.floor(distance / (1000 * 60 * 60 * 24));
            const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((distance % (1000 * 60)) / 1000);

            // Update the countdown display
            document.getElementById(`hero-days-${productId}`).textContent = days.toString().padStart(2, '0');
            document.getElementById(`hero-hours-${productId}`).textContent = hours.toString().padStart(2, '0');
            document.getElementById(`hero-minutes-${productId}`).textContent = minutes.toString().padStart(2, '0');
            document.getElementById(`hero-seconds-${productId}`).textContent = seconds.toString().padStart(2, '0');

            // Update status
            const statusElement = document.getElementById(`hero-status-${productId}`);
            if (statusElement) {
                statusElement.innerHTML = '<p><i class="fas fa-clock"></i> Pre-order is active</p>';
                statusElement.classList.remove('expired');
            }
        } else {
            // Countdown expired
            document.getElementById(`hero-days-${productId}`).textContent = '00';
            document.getElementById(`hero-hours-${productId}`).textContent = '00';
            document.getElementById(`hero-minutes-${productId}`).textContent = '00';
            document.getElementById(`hero-seconds-${productId}`).textContent = '00';

            // Update status
            const statusElement = document.getElementById(`hero-status-${productId}`);
            if (statusElement) {
                statusElement.innerHTML = '<p><i class="fas fa-exclamation-triangle"></i> Pre-order has ended</p>';
                statusElement.classList.add('expired');
            }

            // Disable pre-order button for this slide
            const preOrderButton = document.querySelector(`button[onclick*="openPreOrderModal(${productId},"]`);
            if (preOrderButton) {
                preOrderButton.disabled = true;
                preOrderButton.innerHTML = '<i class="fas fa-times"></i> Pre-Order Closed';
                preOrderButton.style.opacity = '0.5';
            }
        }
    }

    // Add to Cart Video Animation Functions
    function showCartVideoAnimation() {
        const overlay = document.getElementById('cartVideoOverlay');
        const video = document.getElementById('cartVideo');
        const message = document.getElementById('cartMessage');

        // Show overlay
        overlay.classList.add('show');

        // Ensure video is loaded and ready
        video.load();

        // Play video immediately when loaded
        video.addEventListener('loadeddata', function playVideo() {
            video.removeEventListener('loadeddata', playVideo);

            // Force play with user interaction context
            const playPromise = video.play();

            if (playPromise !== undefined) {
                playPromise.then(() => {
                    console.log('Video started playing automatically');
                }).catch(error => {
                    console.log('Autoplay failed, trying with user interaction:', error);
                    // Fallback: show message immediately if autoplay fails
                    setTimeout(() => {
                        message.classList.add('show');
                        setTimeout(() => {
                            hideCartVideoAnimation();
                        }, 3000);
                    }, 500);
                });
            }
        });

        // Set up video end handler
        video.addEventListener('ended', function onVideoEnd() {
            video.removeEventListener('ended', onVideoEnd);
            video.style.opacity = '0';
            setTimeout(() => {
                message.classList.add('show');
                // Hide everything after message is shown
                setTimeout(() => {
                    hideCartVideoAnimation();
                }, 1000); // Show message for 1 second
            }, 500);
        });

        // Fallback timeout in case video doesn't load
        setTimeout(() => {
            if (!video.currentTime > 0) {
                console.log('Video fallback: showing message');
                message.classList.add('show');
                setTimeout(() => {
                    hideCartVideoAnimation();
                }, 3000);
            }
        }, 2000);
    }

    function hideCartVideoAnimation() {
        const overlay = document.getElementById('cartVideoOverlay');
        const video = document.getElementById('cartVideo');
        const message = document.getElementById('cartMessage');

        // Hide overlay
        overlay.classList.remove('show');

        // Reset states
        video.style.opacity = '1';
        message.classList.remove('show');
    }
    </script>

    <script>
    function checkCartBeforeWhatsAppOrder() {
        if (cart.length === 0) {
            alert('Your cart is empty. Please add products before completing the order.');
            return false; // Prevent link navigation
        }
        return true; // Allow link navigation
    }

    // Product Variants Modal Functions
    function showProductVariants(productName) {
        const modal = document.getElementById('productVariantsModal');
        const title = document.getElementById('productVariantsTitle');
        const grid = document.getElementById('productVariantsGrid');

        title.textContent = `${productName} - Color Variants`;

        if (groupedProducts[productName]) {
            let variantsHTML = '';

            groupedProducts[productName].forEach(product => {
                const product_id = product.id;
                const product_name = product.name;
                const product_price = product.price;
                const product_image = product.primary_image;
                const category_name = product.category_name || 'Uncategorized';
                const category_id = product.category_id;
                const stock_status = product.stock_status;
                const pre_order_end_time = product.pre_order_end_time;

                // Collect all images for this variant
                let variantImages = [];
                if (product.primary_image) variantImages.push(product.primary_image);
                if (product.all_images && Array.isArray(product.all_images)) variantImages = variantImages.concat(product.all_images);
                variantImages = [...new Set(variantImages)]; // unique

                variantsHTML += `
                    <div class="product-card ${stock_status === 'pre_order' ? 'pre-order-product' : 'in-stock-product'}">
                        <div class="product-badge ${stock_status === 'pre_order' ? 'pre-order-badge' : 'in-stock-badge'}">
                            ${stock_status === 'pre_order' ? 'Pre-Order' : 'In Stock'}
                        </div>
                        <div class="product-img-container">
                            <img src="${product_image}" alt="${product_name}" class="product-img" loading="lazy" onerror="handleImageError(this, 'Variant Product')">
                        </div>
                        ${variantImages.length > 1 ? `
                        <div class="all-images">
                            ${variantImages.slice(1, 5).map((img, idx) => `<div class="image-thumb" onclick="changeMainImage(this, '${img}')"><img src="${img}" alt="Image ${idx+2}" loading="lazy" onerror="handleImageError(this, 'Variant Thumbnail'); this.parentElement.style.display='none'"></div>`).join('')}
                        </div>
                        ` : ''}
                        <div class="product-info">
                            <div class="product-title-row">
                                <h3 class="product-title">${product_name}</h3>
                                ${stock_status === 'pre_order' && pre_order_end_time ? `
                                    <div class="product-countdown" id="variant-countdown-${product_id}" data-end-time="${new Date(pre_order_end_time).getTime()}" style="max-width: 140px; margin: 0 auto;">
                                        <div class="countdown-timer-small" style="font-size: 0.7rem; display: flex; justify-content: center; gap: 0.2rem;">
                                            <div class="countdown-item-small" style="min-width: 25px; padding: 2px 4px; border-radius: 6px;">
                                                <div class="countdown-number-small" id="variant-days-${product_id}" style="font-size: 0.9rem;">00</div>
                                                <div class="countdown-label-small" style="font-size: 0.5rem;">Days</div>
                                            </div>
                                            <div class="countdown-separator-small" style="font-size: 0.9rem; margin: 0 2px;">:</div>
                                            <div class="countdown-item-small" style="min-width: 25px; padding: 2px 4px; border-radius: 6px;">
                                                <div class="countdown-number-small" id="variant-hours-${product_id}" style="font-size: 0.9rem;">00</div>
                                                <div class="countdown-label-small" style="font-size: 0.5rem;">Hours</div>
                                            </div>
                                            <div class="countdown-separator-small" style="font-size: 0.9rem; margin: 0 2px;">:</div>
                                            <div class="countdown-item-small" style="min-width: 25px; padding: 2px 4px; border-radius: 6px;">
                                                <div class="countdown-number-small" id="variant-minutes-${product_id}" style="font-size: 0.9rem;">00</div>
                                                <div class="countdown-label-small" style="font-size: 0.5rem;">Min</div>
                                            </div>
                                            <div class="countdown-separator-small" style="font-size: 0.9rem; margin: 0 2px;">:</div>
                                            <div class="countdown-item-small" style="min-width: 25px; padding: 2px 4px; border-radius: 6px;">
                                                <div class="countdown-number-small" id="variant-seconds-${product_id}" style="font-size: 0.9rem;">00</div>
                                                <div class="countdown-label-small" style="font-size: 0.5rem;">Sec</div>
                                            </div>
                                        </div>
                                    </div>
                                ` : ''}
                            </div>
                            <div class="product-meta">
                                <p class="product-category">${category_name}</p>
                                <p class="product-price">Tsh ${parseInt(product_price).toLocaleString()}</p>
                            </div>
                            <div class="product-actions">
                                <div class="quantity-selector" style="display: flex; align-items: center; gap: 0.5rem; margin-bottom: 0.5rem;">
                                    <label for="variant-quantity-${product_id}" style="font-size: 0.9rem; font-weight: 500;">Qty:</label>
                                    <input type="number" id="variant-quantity-${product_id}" min="1" value="1" style="width: 60px; padding: 0.5rem; border: 1px solid #ddd; border-radius: 4px; text-align: center;">
                                </div>
                                <button class="action-btn add-to-cart"
                                    onclick="addToCart(${product_id}, '${product_name.replace(/'/g, "\\'")}', ${product_price}, '${product_image}', parseInt(document.getElementById('variant-quantity-${product_id}').value))">
                                    <i class="fas fa-shopping-cart"></i> Add to Cart
                                </button>
                                ${stock_status === 'pre_order' ? `
                                    <button class="action-btn buy-now" onclick="openPreOrderModal(${product_id}, '${product_name.replace(/'/g, "\\'")}', ${product_price}, '${product_image}')">
                                        <i class="fas fa-calendar-check"></i> Pre-Order
                                    </button>
                                ` : `
                                    <button class="action-btn buy-now" onclick="buyNow(${product_id}, '${product_name.replace(/'/g, "\\'")}', ${product_price}, '${product_image}')">
                                        <i class="fas fa-bolt"></i> Buy Now
                                    </button>
                                `}
                            </div>
                        </div>
                    </div>
                `;
            });

            grid.innerHTML = variantsHTML;

            // Initialize countdown timers for pre-order products
            groupedProducts[productName].forEach(product => {
                if (product.stock_status === 'pre_order' && product.pre_order_end_time) {
                    initVariantCountdown(product.id, new Date(product.pre_order_end_time).getTime());
                }
            });
        }

        modal.style.display = 'block';
    }

    function closeProductVariantsModal() {
        document.getElementById('productVariantsModal').style.display = 'none';
    }

    function initVariantCountdown(productId, endTime) {
        function updateCountdown() {
            const now = new Date().getTime();
            const distance = endTime - now;

            if (distance > 0) {
                const days = Math.floor(distance / (1000 * 60 * 60 * 24));
                const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
                const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
                const seconds = Math.floor((distance % (1000 * 60)) / 1000);

                document.getElementById(`variant-days-${productId}`).textContent = days.toString().padStart(2, '0');
                document.getElementById(`variant-hours-${productId}`).textContent = hours.toString().padStart(2, '0');
                document.getElementById(`variant-minutes-${productId}`).textContent = minutes.toString().padStart(2,
                    '0');
                document.getElementById(`variant-seconds-${productId}`).textContent = seconds.toString().padStart(2,
                    '0');
            } else {
                const countdownElement = document.getElementById(`variant-countdown-${productId}`);
                if (countdownElement) {
                    countdownElement.style.display = 'none';
                }
            }
        }

        updateCountdown();
        setInterval(updateCountdown, 1000);
    }
    </script>
    <script>
    // Show welcome modal on page load unless "Don't show again" is checked
    document.addEventListener('DOMContentLoaded', function() {
        const welcomeModal = document.getElementById('welcomeModal');
        const dontShowAgainCheckbox = document.getElementById('dontShowAgain');

    // Check localStorage for preference
    const dontShow = localStorage.getItem('dontShowWelcomeModal');

    // if (!dontShow) {
    //     welcomeModal.style.display = 'block';
    // }
    // Disabled for testing

        window.closeWelcomeModal = function() {
            welcomeModal.style.display = 'none';
        };

        window.handleDontShowAgain = function() {
            if (dontShowAgainCheckbox.checked) {
                localStorage.setItem('dontShowWelcomeModal', 'true');
            } else {
                localStorage.removeItem('dontShowWelcomeModal');
            }
        };
    });

    // Image Gallery Functions
    let currentGalleryImages = [];
    let currentGalleryIndex = 0;

    function openImageGallery(productName) {
        if (!groupedProducts[productName]) {
            console.warn('Product not found:', productName);
            return;
        }

        // Collect all unique images from all variants of this product
        let allImages = new Set();
        groupedProducts[productName].forEach(variant => {
            if (variant.primary_image && variant.primary_image.trim()) {
                allImages.add(variant.primary_image);
            }
            if (variant.all_images && Array.isArray(variant.all_images)) {
                variant.all_images.forEach(img => {
                    if (img && img.trim()) {
                        allImages.add(img);
                    }
                });
            }
        });

        currentGalleryImages = Array.from(allImages).filter(img => img && img.trim());

        if (currentGalleryImages.length === 0) {
            console.warn('No images found for product:', productName);
            alert('No images available for this product.');
            return;
        }

        currentGalleryIndex = 0;
        const mainImg = document.getElementById('galleryMainImg');
        mainImg.src = currentGalleryImages[0];
        mainImg.alt = `${productName} - Image 1`;
        mainImg.loading = 'lazy';
        mainImg.onerror = () => handleImageError(mainImg, 'Gallery Main');

        updateGalleryThumbnails();
        updateGalleryCounter();

        // Preload all gallery images
        preloadImages(currentGalleryImages);

        document.getElementById('imageGalleryModal').style.display = 'block';
    }

    function changeGalleryImage(direction) {
        if (currentGalleryImages.length === 0) return;

        currentGalleryIndex += direction;
        if (currentGalleryIndex < 0) {
            currentGalleryIndex = currentGalleryImages.length - 1;
        } else if (currentGalleryIndex >= currentGalleryImages.length) {
            currentGalleryIndex = 0;
        }

        const mainImg = document.getElementById('galleryMainImg');
        mainImg.src = currentGalleryImages[currentGalleryIndex];
        mainImg.alt = `Image ${currentGalleryIndex + 1}`;

        updateGalleryThumbnails();
        updateGalleryCounter();
    }

    function setGalleryImage(index) {
        if (index < 0 || index >= currentGalleryImages.length) return;

        currentGalleryIndex = index;
        const mainImg = document.getElementById('galleryMainImg');
        mainImg.src = currentGalleryImages[currentGalleryIndex];
        mainImg.alt = `Image ${currentGalleryIndex + 1}`;

        updateGalleryThumbnails();
        updateGalleryCounter();
    }

    function updateGalleryThumbnails() {
        const thumbnailsContainer = document.getElementById('galleryThumbnails');
        if (!thumbnailsContainer) return;

        thumbnailsContainer.innerHTML = currentGalleryImages.map((img, index) => `
            <img src="${img}"
                 alt="Thumbnail ${index + 1}"
                 class="gallery-thumb ${index === currentGalleryIndex ? 'active' : ''}"
                 onclick="setGalleryImage(${index})"
                 loading="lazy"
                 onerror="handleImageError(this, 'Gallery Thumbnail'); this.style.display='none';">
        `).join('');

        // Add click handlers to thumbnails if needed (already in onclick)
    }

    function updateGalleryCounter() {
        const counter = document.getElementById('galleryCounter');
        if (counter && currentGalleryImages.length > 0) {
            counter.textContent = `${currentGalleryIndex + 1} / ${currentGalleryImages.length}`;
        }
    }

    function closeImageGalleryModal() {
        document.getElementById('imageGalleryModal').style.display = 'none';
        currentGalleryImages = [];
        currentGalleryIndex = 0;
    }

    // Close gallery modal when clicking outside
    document.addEventListener('DOMContentLoaded', function() {
        const galleryModal = document.getElementById('imageGalleryModal');
        if (galleryModal) {
            galleryModal.addEventListener('click', function(event) {
                if (event.target === galleryModal) {
                    closeImageGalleryModal();
                }
            });
        }

        // Keyboard navigation for gallery
        document.addEventListener('keydown', function(event) {
            if (document.getElementById('imageGalleryModal').style.display === 'block') {
                if (event.key === 'ArrowLeft') {
                    changeGalleryImage(-1);
                } else if (event.key === 'ArrowRight') {
                    changeGalleryImage(1);
                } else if (event.key === 'Escape') {
                    closeImageGalleryModal();
                }
            }
        });
    });
    </script>
</body>
</html>
