<?php
/**
 * Web Perantara - Content Crawler
 *
 * This script is designed to be run on a schedule (e.g., via cron job).
 * It fetches content from active sites, parses it, and stores it in the database.
 */

// Set a long execution time, as scraping can be slow.
ini_set('max_execution_time', 300); // 5 minutes
ini_set('memory_limit', '256M');

// Include necessary files
require_once 'db_config.php';
require_once 'error_handler.php';

// --- Main Crawler Logic ---

log_error_db('INFO', 'Crawler process started.');

try {
    // 1. Get all active sites from the database
    $sites = get_active_sites($conn);
    log_error_db('INFO', 'Found ' . count($sites) . ' active sites to process.');

    // 2. Loop through each site and process it
    foreach ($sites as $site) {
        process_site($conn, $site);
    }

} catch (Exception $e) {
    // Catch any unexpected errors during the main process
    log_error_db('CRITICAL', 'Crawler main process failed: ' . $e->getMessage(), null, [
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);
}

log_error_db('INFO', 'Crawler process finished.');

// --- Helper Functions ---

/**
 * Fetches all active sites from the database.
 * @param mysqli $conn
 * @return array
 */
function get_active_sites($conn) {
    $sql = "SELECT * FROM sites WHERE is_active = 1";
    $result = $conn->query($sql);
    if (!$result) {
        throw new Exception("Failed to fetch active sites: " . $conn->error);
    }
    return $result->fetch_all(MYSQLI_ASSOC);
}

/**
 * Processes a single site.
 * It determines which parser to use and initiates the scraping.
 * @param mysqli $conn
 * @param array $site
 */
function process_site($conn, $site) {
    log_error_db('INFO', 'Processing site: ' . $site['name'] . ' (' . $site['url'] . ')', $site['id']);

    try {
        // Fetch the HTML from the site's main URL
        $html = fetch_html($site['url'], $site['id']);
        if (!$html) {
            // Error is already logged by fetch_html
            return;
        }

        // Determine which parser to use based on the URL
        $parser_function = get_parser_for_site($site['url']);
        if (!$parser_function) {
            log_error_db('WARNING', 'No specific parser found for site.', $site['id'], ['url' => $site['url']]);
            // Here you could add a generic parser as a fallback if desired
            return;
        }

        // Parse the HTML to get content items
        $content_items = $parser_function($html, $site['url']);
        log_error_db('INFO', 'Parser found ' . count($content_items) . ' items.', $site['id']);

        // Save the extracted items to the database
        save_content_items($conn, $site['id'], $content_items);

    } catch (Exception $e) {
        log_error_db('ERROR', 'Failed to process site: ' . $e->getMessage(), $site['id'], [
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]);
    }
}

/**
 * Fetches HTML content from a given URL using a robust cURL setup.
 *
 * @param string $url The URL to fetch.
 * @param int $site_id The ID of the site for logging and cookie purposes.
 * @return string|false The HTML content on success, or false on failure.
 */
function fetch_html($url, $site_id) {
    log_error_db('INFO', "Fetching HTML from {$url}", $site_id);

    $user_agents = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:108.0) Gecko/20100101 Firefox/108.0',
        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/108.0.0.0 Safari/537.36'
    ];
    $user_agent = $user_agents[array_rand($user_agents)];

    $headers = [
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8,application/signed-exchange;v=b3;q=0.9',
        'Accept-Language: en-US,en;q=0.9,id;q=0.8',
        'Accept-Encoding: gzip, deflate, br',
        'Connection: keep-alive',
        'Upgrade-Insecure-Requests: 1',
        'Sec-Fetch-Dest: document',
        'Sec-Fetch-Mode: navigate',
        'Sec-Fetch-Site: none',
        'Sec-Fetch-User: ?1',
        'Cache-Control: max-age=0'
    ];

    $cookie_file = __DIR__ . '/cookies/' . parse_url($url, PHP_URL_HOST) . '.txt';

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, $user_agent);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30); // 30 second timeout
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    curl_setopt($ch, CURLOPT_ENCODING, 'gzip, deflate, br'); // Handle compression
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookie_file);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookie_file);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Required for some misconfigured sites
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_HEADER, false);

    $html = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    if ($curl_error) {
        log_error_db('ERROR', "cURL error: " . $curl_error, $site_id, ['url' => $url]);
        return false;
    }

    if ($http_code >= 400) {
        log_error_db('WARNING', "HTTP error: " . $http_code, $site_id, ['url' => $url]);
        return false;
    }

    if (empty($html)) {
        log_error_db('WARNING', "No HTML content returned.", $site_id, ['url' => $url, 'http_code' => $http_code]);
        return false;
    }

    log_error_db('INFO', "Successfully fetched HTML (HTTP {$http_code}).", $site_id, ['url' => $url]);
    return $html;
}

/**
 * Returns the name of the appropriate parser function for a given site URL.
 * @param string $url
 * @return string|null
 */
function get_parser_for_site($url) {
    if (strpos($url, 'nekopoi.care') !== false) {
        return 'parse_nekopoi';
    }
    if (strpos($url, 'komiku.id') !== false || strpos($url, 'komiku.co.id') !== false) {
        return 'parse_komiku';
    }
    // Add other site parsers here
    return null;
}

/**
 * Saves an array of content items to the database, ignoring duplicates.
 *
 * @param mysqli $conn The database connection object.
 * @param int $site_id The ID of the site the content belongs to.
 * @param array $items An array of content items to save. Each item is an associative array.
 */
function save_content_items($conn, $site_id, $items) {
    if (empty($items)) {
        return;
    }

    $sql = "INSERT IGNORE INTO content (site_id, title, url, thumbnail_url, description, content_type, content_data, published_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        log_error_db('ERROR', 'Failed to prepare statement for saving content: ' . $conn->error, $site_id);
        return;
    }

    $saved_count = 0;
    foreach ($items as $item) {
        // Provide default values for optional fields
        $description = isset($item['description']) ? $item['description'] : null;
        $content_data = isset($item['content_data']) ? json_encode($item['content_data']) : null;
        $published_at = isset($item['published_at']) ? $item['published_at'] : date('Y-m-d H:i:s');

        $stmt->bind_param(
            "isssssss",
            $site_id,
            $item['title'],
            $item['url'],
            $item['thumbnail_url'],
            $description,
            $item['content_type'],
            $content_data,
            $published_at
        );

        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                $saved_count++;
            }
        } else {
            log_error_db('WARNING', 'Failed to save item: ' . $stmt->error, $site_id, ['item_url' => $item['url']]);
        }
    }

    log_error_db('INFO', "Saved {$saved_count} new items to the database.", $site_id);
    $stmt->close();
}

/**
 * Helper function to resolve a relative URL to an absolute URL.
 *
 * @param string $url The relative or absolute URL.
 * @param string $base_url The base URL of the site.
 * @return string The absolute URL.
 */
function make_absolute_url($url, $base_url) {
    if (empty($url)) {
        return '';
    }
    // If URL is already absolute, return it
    if (parse_url($url, PHP_URL_SCHEME) != '') {
        return $url;
    }
    // If URL starts with //, prepend the scheme
    if (substr($url, 0, 2) === '//') {
        return parse_url($base_url, PHP_URL_SCHEME) . ':' . $url;
    }

    $base_parts = parse_url($base_url);
    $base = $base_parts['scheme'] . '://' . $base_parts['host'];

    // If URL is a root-relative path
    if (substr($url, 0, 1) === '/') {
        return $base . $url;
    }

    // Handle other relative paths
    $path = isset($base_parts['path']) ? dirname($base_parts['path']) : '';
    // Remove trailing slashes from path
    $path = rtrim($path, '/');
    return $base . $path . '/' . $url;
}

// --- Site-Specific Parsers ---

/**
 * Parser for nekopoi.care
 * @param string $html The HTML content of the page.
 * @param string $base_url The base URL of the site.
 * @return array An array of content items.
 */
function parse_nekopoi($html, $base_url) {
    $items = [];
    if (empty($html)) {
        return $items;
    }

    $dom = new DOMDocument();
    // Suppress warnings from malformed HTML, common on such sites
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    // The main container for each post is a <div class="eropost">
    $entries = $xpath->query('//div[@id="boxid"]/div[@class="eropost"]');

    if ($entries->length === 0) {
        log_error_db('WARNING', 'Nekopoi parser found no entries.', null, ['xpath' => '//div[@id="boxid"]/div[@class="eropost"]']);
        return $items;
    }

    foreach ($entries as $entry) {
        $item = [];

        // Get URL and Title
        $title_node = $xpath->query('.//div[@class="eroinfo"]/h2/a', $entry)->item(0);
        if ($title_node) {
            $item['title'] = trim($title_node->textContent);
            $item['url'] = make_absolute_url(trim($title_node->getAttribute('href')), $base_url);
        }

        // Get Thumbnail
        $thumb_node = $xpath->query('.//div[@class="eroimg"]//img', $entry)->item(0);
        if ($thumb_node) {
            $item['thumbnail_url'] = make_absolute_url(trim($thumb_node->getAttribute('src')), $base_url);
        }

        // Get Date
        $date_node = $xpath->query('.//div[@class="eroinfo"]/span[1]', $entry)->item(0);
        if ($date_node) {
            $date_string = trim($date_node->textContent);
            // The date format is like "Monday, August 11th, 2025"
            // We can parse this into a standard format.
            try {
                $date = new DateTime($date_string);
                $item['published_at'] = $date->format('Y-m-d H:i:s');
            } catch (Exception $e) {
                // Could not parse date, use current time as fallback
                $item['published_at'] = date('Y-m-d H:i:s');
            }
        }

        // Set content type
        $item['content_type'] = 'Video'; // Nekopoi is categorized as Video

        // Ensure we have the minimum required data
        if (isset($item['title'], $item['url'], $item['thumbnail_url'])) {
            $items[] = $item;
        }
    }

    return $items;
}

/**
 * Parser for komiku.id / komiku.co.id
 * @param string $html The HTML content of the page.
 * @param string $base_url The base URL of the site.
 * @return array An array of content items.
 */
function parse_komiku($html, $base_url) {
    $items = [];
    if (empty($html)) {
        return $items;
    }

    $dom = new DOMDocument();
    @$dom->loadHTML($html);
    $xpath = new DOMXPath($dom);

    // The container for the latest updates is <article class="ls4">
    $entries = $xpath->query('//section[@id="Terbaru"]//article[@class="ls4"]');

    if ($entries->length === 0) {
        log_error_db('WARNING', 'Komiku parser found no entries.', null, ['xpath' => '//section[@id="Terbaru"]//article[@class="ls4"]']);
        return $items;
    }

    foreach ($entries as $entry) {
        $item = [];

        // Get Title
        $title_node = $xpath->query('.//div[@class="ls4j"]/h3/a', $entry)->item(0);
        if ($title_node) {
            $item['title'] = trim($title_node->textContent);
        }

        // Get URL to the latest chapter
        $url_node = $xpath->query('.//div[@class="ls4j"]/a[@class="ls24"]', $entry)->item(0);
        if ($url_node) {
            $item['url'] = make_absolute_url(trim($url_node->getAttribute('href')), $base_url);
            // Construct a description
            $item['description'] = 'Latest: ' . trim($url_node->textContent);
        }

        // Get Thumbnail from data-src for lazy loading
        $thumb_node = $xpath->query('.//div[@class="ls4v"]/a/img', $entry)->item(0);
        if ($thumb_node) {
            $thumb_url = $thumb_node->getAttribute('data-src');
            $item['thumbnail_url'] = make_absolute_url(trim($thumb_url), $base_url);
        }

        // Get Date from sibling span
        $date_node = $xpath->query('.//div[@class="ls4j"]/span[@class="ls4s"]', $entry)->item(0);
        if($date_node) {
            $date_string = trim($date_node->textContent);
            // Example: "Manhua Fantasi • 41 menit lalu"
            // This is a relative date, which is hard to parse reliably.
            // We will just use the scrape time as the published date.
            $item['published_at'] = date('Y-m-d H:i:s');
        }


        // Set content type
        $item['content_type'] = 'Komik/Buku';

        // Ensure we have the minimum required data
        if (isset($item['title'], $item['url'], $item['thumbnail_url'])) {
            $items[] = $item;
        }
    }

    return $items;
}

?>
