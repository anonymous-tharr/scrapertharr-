<?php
require_once 'db_config.php';

// Initialize variables
$message = '';
$category = '';
$url = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['add_site'])) {
            $url = trim($_POST['url']);
            $category = trim($_POST['category']);
            
            // Validate URL
            if (empty($url) || empty($category)) {
                throw new Exception('URL dan kategori harus diisi');
            } elseif (!filter_var($url, FILTER_VALIDATE_URL)) {
                throw new Exception('URL tidak valid');
            } else {
                // Extract domain from URL
                $domain = parse_url($url, PHP_URL_HOST);
                $name = str_replace(['www.', '.com', '.org', '.net', '.io'], '', $domain);
                
                // Check if site already exists
                $check_sql = "SELECT id FROM sites WHERE url = ?";
                $stmt = $conn->prepare($check_sql);
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                $stmt->bind_param("s", $url);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    throw new Exception('Situs sudah ada dalam database');
                } else {
                    // Insert new site
                    $insert_sql = "INSERT INTO sites (name, url, category) VALUES (?, ?, ?)";
                    $stmt = $conn->prepare($insert_sql);
                    if (!$stmt) {
                        throw new Exception("Prepare failed: " . $conn->error);
                    }
                    $stmt->bind_param("sss", $name, $url, $category);
                    
                    if ($stmt->execute()) {
                        $message = 'Situs berhasil ditambahkan';
                        $url = '';
                        $category = '';
                    } else {
                        throw new Exception('Error: ' . $stmt->error);
                    }
                }
                $stmt->close();
            }
        } elseif (isset($_POST['toggle_site'])) {
            $site_id = $_POST['site_id'];
            $is_active = $_POST['is_active'];
            
            // Validate site_id
            if (!is_numeric($site_id)) {
                throw new Exception('ID situs tidak valid');
            }
            
            // Toggle site status
            $update_sql = "UPDATE sites SET is_active = ? WHERE id = ?";
            $stmt = $conn->prepare($update_sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            $new_status = $is_active ? 0 : 1;
            $stmt->bind_param("ii", $new_status, $site_id);
            
            if ($stmt->execute()) {
                $message = 'Status situs berhasil diperbarui';
            } else {
                throw new Exception('Error: ' . $stmt->error);
            }
            $stmt->close();
        }
    } catch (Exception $e) {
        // Log error
        file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Form Error: " . $e->getMessage() . "\n", FILE_APPEND);
        $message = $e->getMessage();
    }
}

// Get active sites
try {
    $sites_sql = "SELECT * FROM sites ORDER BY created_at DESC";
    $sites_result = $conn->query($sites_sql);
    if (!$sites_result) {
        throw new Exception("Query failed: " . $conn->error);
    }
    
    $active_sites = [];
    $inactive_sites = [];
    
    if ($sites_result->num_rows > 0) {
        while ($row = $sites_result->fetch_assoc()) {
            if ($row['is_active']) {
                $active_sites[] = $row;
            } else {
                $inactive_sites[] = $row;
            }
        }
    }
} catch (Exception $e) {
    // Log error
    file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Sites Query Error: " . $e->getMessage() . "\n", FILE_APPEND);
    $active_sites = [];
    $inactive_sites = [];
}

// Get categories
$categories = ['Video', 'Komik/Buku', 'Galeri', 'Streaming'];

// Load the view
require_once 'views/home.view.php';
?>