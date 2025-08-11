<?php
/**
 * Web Perantara - API
 *
 * This script handles all API requests for the application.
 * It is responsible for fetching content from the database, not for live scraping.
 * The data is populated by the separate `crawler.php` script.
 */

// Set headers for JSON output and CORS
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *'); // For development, can be restricted in production
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type, X-User-Agent');

// Include dependencies
require_once 'db_config.php';
require_once 'error_handler.php';

// Main API Router
$action = isset($_GET['action']) ? $_GET['action'] : 'list';

try {
    switch ($action) {
        case 'list':
            get_content_list($conn);
            break;
        case 'detail':
            get_content_detail($conn);
            break;
        default:
            throw new Exception('Invalid action specified.');
    }
} catch (Exception $e) {
    // This will be caught by our custom exception handler in error_handler.php
    // which will log the error and output a JSON error response.
    throw $e;
}

/**
 * Fetches a paginated list of content from the database.
 * Handles filtering by category, searching, and sorting.
 *
 * @param mysqli $conn The database connection object.
 */
function get_content_list($conn) {
    // --- Parameters ---
    $category = isset($_GET['category']) ? $_GET['category'] : 'all';
    $page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
    $search = isset($_GET['q']) ? $_GET['q'] : '';
    $sort = isset($_GET['sort']) ? $_GET['sort'] : 'newest';
    $limit = 12;
    $offset = ($page - 1) * $limit;

    // --- Build Query ---
    $params = [];
    $param_types = '';

    $sql = "SELECT c.id, c.site_id, c.title, c.url, c.thumbnail_url, c.description, c.content_type, c.published_at, s.name as source_name
            FROM content c
            JOIN sites s ON c.site_id = s.id
            WHERE 1=1";

    // Category filter
    if ($category !== 'all') {
        $sql .= " AND c.content_type = ?";
        $params[] = $category;
        $param_types .= 's';
    }

    // Search filter
    if (!empty($search)) {
        $sql .= " AND c.title LIKE ?";
        $params[] = '%' . $search . '%';
        $param_types .= 's';
    }

    // Sorting
    switch ($sort) {
        case 'popular':
            // Note: We don't have a 'views' column yet. Sorting by newest as a fallback.
            // To implement this, a 'views' column would be needed in the `content` table.
            $sql .= " ORDER BY c.published_at DESC";
            break;
        case 'random':
            $sql .= " ORDER BY RAND()";
            break;
        case 'newest':
        default:
            $sql .= " ORDER BY c.published_at DESC";
            break;
    }

    // Pagination
    $sql .= " LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    $param_types .= 'ii';

    // --- Execute Query ---
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Failed to prepare statement: ' . $conn->error);
    }

    if (!empty($param_types)) {
        $stmt->bind_param($param_types, ...$params);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    $content = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // --- Format and Respond ---
    $formatted_content = array_map(function($item) {
        return [
            'id' => $item['id'],
            'title' => htmlspecialchars($item['title']),
            'description' => htmlspecialchars($item['description'] ?? ''),
            'thumbnail' => $item['thumbnail_url'],
            'duration' => '', // This data is not currently scraped
            'date' => date('Y-m-d', strtotime($item['published_at'])),
            'views' => 0, // This data is not currently scraped
            'source' => $item['site_id'],
            'sourceName' => htmlspecialchars($item['source_name']),
            'type' => $item['content_type']
        ];
    }, $content);

    echo json_encode(['success' => true, 'content' => $formatted_content]);
}

/**
 * Fetches the details for a single piece of content.
 *
 * @param mysqli $conn The database connection object.
 */
function get_content_detail($conn) {
    // --- Parameters ---
    $id = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id === 0) {
        throw new Exception('Invalid content ID specified.');
    }

    // --- Query ---
    $sql = "SELECT c.*, s.name as source_name FROM content c JOIN sites s ON c.site_id = s.id WHERE c.id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception('Failed to prepare statement for content detail: ' . $conn->error);
    }
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $content = $result->fetch_assoc();
    $stmt->close();

    if (!$content) {
        throw new Exception('Content not found.');
    }

    // --- Format and Respond ---
    // Decode the JSON data and add it to the main content array
    $content_data = json_decode($content['content_data'], true);
    if (is_array($content_data)) {
        $content = array_merge($content, $content_data);
    }
    
    // The frontend expects a 'date' field, not 'published_at'
    $content['date'] = date('Y-m-d', strtotime($content['published_at']));
    $content['sourceName'] = htmlspecialchars($content['source_name']);
    $content['type'] = $content['content_type'];


    // Remove fields the frontend doesn't need to clean up the response
    unset($content['content_data'], $content['content_type'], $content['published_at'], $content['scraped_at']);

    echo json_encode(['success' => true, 'content' => $content]);
}

?>