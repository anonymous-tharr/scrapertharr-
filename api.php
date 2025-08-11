<?php
require_once 'db_config.php';
require_once 'error_handler.php';

// Set headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type, X-User-Agent');

$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : '';

// Main router
switch ($action) {
    case 'bookmark':
        if ($method === 'POST') {
            toggleBookmark($conn);
        } else {
            http_response_code(405); // Method Not Allowed
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        }
        break;
    case 'log_error':
        if ($method === 'POST') {
            logClientError();
        } else {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        }
        break;
    default:
        // Default action is to get the content list from the cache
        getCachedContentList($conn);
        break;
}

function getCachedContentList($conn) {
    try {
        // Get parameters
        $category = isset($_GET['category']) ? $_GET['category'] : 'all';
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $sort = isset($_GET['sort']) ? $_GET['sort'] : 'newest';
        $search = isset($_GET['q']) ? $_GET['q'] : '';
        $limit = 12;
        $offset = ($page - 1) * $limit;

        // Build the query
        $params = [];
        $types = '';

        $base_query = "
            SELECT c.*, s.name as sourceName
            FROM content_cache c
            JOIN sites s ON c.site_id = s.id
            WHERE s.is_active = 1
        ";

        if ($category !== 'all') {
            $base_query .= " AND c.type = ?";
            $params[] = $category;
            $types .= 's';
        }

        if (!empty($search)) {
            $base_query .= " AND (c.title LIKE ? OR c.description LIKE ?)";
            $search_param = '%' . $search . '%';
            $params[] = $search_param;
            $params[] = $search_param;
            $types .= 'ss';
        }

        // Handle sorting
        switch ($sort) {
            case 'popular':
                $base_query .= " ORDER BY c.views DESC";
                break;
            case 'random':
                $base_query .= " ORDER BY RAND()";
                break;
            case 'newest':
            default:
                $base_query .= " ORDER BY c.content_date DESC";
                break;
        }

        $base_query .= " LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        $types .= 'ii';

        // Execute query
        $stmt = $conn->prepare($base_query);
        if (!$stmt) {
            throw new Exception("Query preparation failed: " . $conn->error);
        }
        
        if (!empty($types)) {
            $stmt->bind_param($types, ...$params);
        }

        $stmt->execute();
        $result = $stmt->get_result();

        $content = [];
        while ($row = $result->fetch_assoc()) {
            // Rename keys to match the old format expected by the frontend
            $content[] = [
                'id' => $row['id'], // Use the cache ID
                'title' => $row['title'],
                'description' => $row['description'],
                'thumbnail' => $row['thumbnail_url'],
                'duration' => $row['duration'],
                'date' => date('Y-m-d', strtotime($row['content_date'])),
                'views' => $row['views'],
                'source' => $row['site_id'],
                'sourceName' => $row['sourceName'],
                'type' => $row['type'],
                'embedUrl' => $row['content_url']
            ];
        }
        $stmt->close();

        // Return JSON response
        echo json_encode(['success' => true, 'content' => $content]);

    } catch (Exception $e) {
        file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] getCachedContentList Error: " . $e->getMessage() . "\n", FILE_APPEND);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan saat memuat konten. Silakan coba lagi.']);
    }
}

function toggleBookmark($conn) {
    try {
        // Note: The content_id from the frontend now corresponds to the content_cache.id
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        
        if (empty($id)) {
            throw new Exception('Missing parameters');
        }
        
        $userIp = $_SERVER['REMOTE_ADDR'];
        
        // Check if bookmark exists
        $sql = "SELECT id FROM bookmarks WHERE content_id = ? AND user_ip = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("is", $id, $userIp);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            // Bookmark exists, remove it
            $delete_sql = "DELETE FROM bookmarks WHERE content_id = ? AND user_ip = ?";
            $delete_stmt = $conn->prepare($delete_sql);
            $delete_stmt->bind_param("is", $id, $userIp);
            if ($delete_stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Bookmark removed']);
            } else {
                throw new Exception('Error removing bookmark');
            }
        } else {
            // Bookmark doesn't exist, add it
            // We need site_id, let's get it from content_cache
            $site_id_sql = "SELECT site_id FROM content_cache WHERE id = ?";
            $site_stmt = $conn->prepare($site_id_sql);
            $site_stmt->bind_param("i", $id);
            $site_stmt->execute();
            $site_result = $site_stmt->get_result();
            if($site_row = $site_result->fetch_assoc()) {
                $site_id = $site_row['site_id'];

                $insert_sql = "INSERT INTO bookmarks (site_id, content_id, user_ip) VALUES (?, ?, ?)";
                $insert_stmt = $conn->prepare($insert_sql);
                $insert_stmt->bind_param("iis", $site_id, $id, $userIp);

                if ($insert_stmt->execute()) {
                    echo json_encode(['success' => true, 'message' => 'Bookmark added']);
                } else {
                    throw new Exception('Error adding bookmark');
                }
            } else {
                throw new Exception('Content not found in cache');
            }
        }
        
    } catch (Exception $e) {
        file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] toggleBookmark Error: " . $e->getMessage() . "\n", FILE_APPEND);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan. Silakan coba lagi.']);
    }
}

function logClientError() {
    try {
        $json = file_get_contents('php://input');
        $data = json_decode($json, true);
        
        if (!$data || !isset($data['message'])) {
            throw new Exception('Invalid error data');
        }
        
        $error_message = "[" . date('Y-m-d H:i:s') . "] Client Error: " . $data['message'] . 
                        " | URL: " . ($data['url'] ?? 'N/A') . 
                        " | User Agent: " . ($data['userAgent'] ?? 'N/A') . 
                        " | Timestamp: " . ($data['timestamp'] ?? date('Y-m-d H:i:s')) . "\n";
        
        file_put_contents('error.txt', $error_message, FILE_APPEND);
        
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] logClientError Error: " . $e->getMessage() . "\n", FILE_APPEND);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Failed to log error']);
    }
}
?>