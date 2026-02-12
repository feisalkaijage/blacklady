<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
include 'connection.php';

// Add description column to category table if it doesn't exist
$alter_query = "ALTER TABLE category ADD COLUMN IF NOT EXISTS description TEXT AFTER name";
if (mysqli_query($connection, $alter_query)) {
    echo "Description column added successfully to category table.<br>";
} else {
    echo "Error adding description column: " . mysqli_error($connection) . "<br>";
}

// Update existing categories with descriptions
$descriptions = [
    1 => "Spacious and versatile tote bags perfect for everyday use, shopping, and work. Our totes combine style with functionality.",
    2 => "Elegant shoulder bags designed for comfort and sophistication. Perfect for both casual and formal occasions.",
    3 => "Classic satchel bags with timeless appeal. Professional yet stylish, ideal for office and business settings.",
    4 => "Compact and chic clutch bags for evening events and special occasions. Add a touch of glamour to your outfit.",
    5 => "Functional backpacks with modern design. Perfect for students, travelers, and active lifestyles.",
    6 => "Convenient crossbody bags that keep your essentials within reach. Stylish and practical for daily use.",
    7 => "Trendy bucket bags with a relaxed, bohemian vibe. Perfect for casual outings and beach days.",
    8 => "Comfortable hobo bags with a relaxed silhouette. Ideal for those who prefer a more laid-back style.",
    9 => "Adorable mini bags for a playful touch. Perfect for evenings out or as statement accessories.",
    10 => "Professional laptop bags designed to protect your devices while maintaining style. Perfect for the modern professional."
];

foreach ($descriptions as $id => $description) {
    $update_query = "UPDATE category SET description = ? WHERE id = ?";
    $stmt = mysqli_prepare($connection, $update_query);
    mysqli_stmt_bind_param($stmt, "si", $description, $id);

    if (mysqli_stmt_execute($stmt)) {
        echo "Updated category ID $id with description.<br>";
    } else {
        echo "Error updating category ID $id: " . mysqli_error($connection) . "<br>";
    }
    mysqli_stmt_close($stmt);
}

echo "<br>All category descriptions have been added successfully!";
?>