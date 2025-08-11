<?php
require_once 'db_config.php';
require_once 'error_handler.php';

// Set headers
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type, X-User-Agent');

// Get request method
$method = $_SERVER['REQUEST_METHOD'];

// Get action
$action = isset($_GET['action']) ? $_GET['action'] : '';

// Get random user agent if provided
$userAgent = isset($_SERVER['HTTP_X_USER_AGENT']) ? $_SERVER['HTTP_X_USER_AGENT'] : 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/92.0.4515.131 Safari/537.36';

// Handle different actions
switch ($action) {
    case 'content':
        getContent($conn, $userAgent);
        break;
    case 'bookmark':
        if ($method === 'POST') {
            toggleBookmark($conn);
        } else {
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        }
        break;
    case 'log_error':
        if ($method === 'POST') {
            logClientError();
        } else {
            echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        }
        break;
    default:
        // Default action is to get content list
        getContentList($conn, $userAgent);
        break;
}

// Function to get content list
function getContentList($conn, $userAgent) {
    try {
        // Get parameters
        $category = isset($_GET['category']) ? $_GET['category'] : 'all';
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $sort = isset($_GET['sort']) ? $_GET['sort'] : 'newest';
        $search = isset($_GET['q']) ? $_GET['q'] : '';
        $view = isset($_GET['view']) ? $_GET['view'] : 'grid';
        
        // Calculate offset
        $limit = 12;
        $offset = ($page - 1) * $limit;
        
        // Get active sites
        $sites = [];
        if ($category === 'all') {
            $sql = "SELECT * FROM sites WHERE is_active = 1";
            $result = $conn->query($sql);
            if (!$result) {
                throw new Exception("Query failed: " . $conn->error);
            }
            while ($row = $result->fetch_assoc()) {
                $sites[] = $row;
            }
        } else {
            $sql = "SELECT * FROM sites WHERE category = ? AND is_active = 1";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            $stmt->bind_param("s", $category);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $sites[] = $row;
            }
            $stmt->close();
        }
        
        // If no sites, return empty result
        if (empty($sites)) {
            echo json_encode(['success' => true, 'content' => []]);
            return;
        }
        
        // Get content from each site
        $allContent = [];
        
        foreach ($sites as $site) {
            try {
                $siteContent = fetchContentFromSite($site, $userAgent);
                if ($siteContent && is_array($siteContent)) {
                    $allContent = array_merge($allContent, $siteContent);
                    file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Success: Found " . count($siteContent) . " items from {$site['url']}\n", FILE_APPEND);
                } else {
                    file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Warning: No content found from {$site['url']}\n", FILE_APPEND);
                }
            } catch (Exception $e) {
                // Log error but continue with other sites
                file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Site Fetch Error for {$site['url']}: " . $e->getMessage() . "\n", FILE_APPEND);
            }
        }
        
        // If no content found, return sample content for demonstration
        if (empty($allContent)) {
            file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Warning: No content found from any site, using sample content\n", FILE_APPEND);
            $allContent = generateSampleContent($sites, $category);
        }
        
        // Filter content if search query is provided
        if (!empty($search)) {
            $searchLower = strtolower($search);
            $allContent = array_filter($allContent, function($item) use ($searchLower) {
                return strpos(strtolower($item['title']), $searchLower) !== false || 
                       strpos(strtolower($item['description']), $searchLower) !== false;
            });
        }
        
        // Sort content
        switch ($sort) {
            case 'popular':
                usort($allContent, function($a, $b) {
                    return $b['views'] - $a['views'];
                });
                break;
            case 'random':
                shuffle($allContent);
                break;
            case 'newest':
            default:
                usort($allContent, function($a, $b) {
                    return strtotime($b['date']) - strtotime($a['date']);
                });
                break;
        }
        
        // Paginate content
        $paginatedContent = array_slice($allContent, $offset, $limit);
        
        // Return JSON response
        echo json_encode(['success' => true, 'content' => $paginatedContent]);
    } catch (Exception $e) {
        file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] getContentList Error: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan saat memuat konten. Silakan coba lagi.']);
    }
}

// Function to generate sample content for demonstration
function generateSampleContent($sites, $category) {
    $content = [];
    
    foreach ($sites as $site) {
        $siteCategory = $site['category'];
        $type = in_array(strtolower($siteCategory), ['video', 'komik/buku', 'galeri', 'streaming']) 
            ? strtolower($siteCategory) 
            : 'video';
        
        // Generate 3 sample items per site
        for ($i = 1; $i <= 3; $i++) {
            $content[] = [
                'id' => $site['id'] . '_item' . $i,
                'title' => $site['name'] . ' - Konten ' . $i,
                'description' => 'Ini adalah contoh konten dari ' . $site['name'] . ' untuk demonstrasi.',
                'thumbnail' => 'https://picsum.photos/seed/' . $site['name'] . $i . '/320/180.jpg',
                'duration' => $type === 'video' ? rand(1, 60) . ':' . str_pad(rand(0, 59), 2, '0', STR_PAD_LEFT) : '',
                'date' => date('Y-m-d', strtotime('-' . rand(1, 30) . ' days')),
                'views' => rand(1000, 100000),
                'source' => $site['id'],
                'sourceName' => $site['name'],
                'type' => $type
            ];
        }
    }
    
    return $content;
}

// Function to fetch content from a site
function fetchContentFromSite($site, $userAgent) {
    $url = $site['url'];
    $category = $site['category'];
    
    file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Fetching content from: $url (Category: $category)\n", FILE_APPEND);
    
    // Advanced cURL setup with multiple bypass techniques
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_COOKIEJAR, 'cookies.txt');
    curl_setopt($ch, CURLOPT_COOKIEFILE, 'cookies.txt');
    
    // Advanced bypass options
    curl_setopt($ch, CURLOPT_AUTOREFERER, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 10);
    curl_setopt($ch, CURLOPT_HEADER, false);
    curl_setopt($ch, CURLOPT_FAILONERROR, false);
    curl_setopt($ch, CURLOPT_ENCODING, 'gzip, deflate, br');
    
    // Set headers to mimic real browser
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
    
    // Add specific headers for certain sites
    if (strpos($url, 'nekopoi.care') !== false) {
        $headers[] = 'Referer: https://www.google.com/';
        $headers[] = 'DNT: 1';
        $headers[] = 'Sec-GPC: 1';
    } elseif (strpos($url, 'komiku.id') !== false || strpos($url, 'komiku.co.id') !== false) {
        $headers[] = 'Referer: https://www.google.com/';
        $headers[] = 'DNT: 1';
        $headers[] = 'Sec-GPC: 1';
    }
    
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    
    $html = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    
    file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] cURL Result: HTTP $httpCode, Final URL: $finalUrl, Error: $error\n", FILE_APPEND);
    
    // If first attempt fails, try with different user agents and headers
    if ($httpCode !== 200 || empty($html)) {
        $userAgents = [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/92.0.4515.131 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/14.1.1 Safari/605.1.15',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:90.0) Gecko/20100101 Firefox/90.0',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/92.0.4515.107 Safari/537.36',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 14_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/14.1.1 Mobile/15E148 Safari/604.1'
        ];
        
        foreach ($userAgents as $ua) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERAGENT, $ua);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($ch, CURLOPT_COOKIEJAR, 'cookies.txt');
            curl_setopt($ch, CURLOPT_COOKIEFILE, 'cookies.txt');
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_ENCODING, 'gzip, deflate, br');
            
            $html = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            curl_close($ch);
            
            file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Retry with $ua: HTTP $httpCode, Final URL: $finalUrl, Error: $error\n", FILE_APPEND);
            
            if ($httpCode === 200 && !empty($html)) {
                break;
            }
        }
    }
    
    if ($httpCode !== 200 || empty($html)) {
        throw new Exception("cURL error: HTTP {$httpCode}, Error: {$error}");
    }
    
    // Parse HTML based on category
    $content = [];
    
    try {
        // Create a DOM parser
        $dom = new DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new DOMXPath($dom);
        
        // Parse content based on the actual URL and category
        if (strpos($url, 'nekopoi.care') !== false) {
            file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Detected nekopoi.care, using specialized parser\n", FILE_APPEND);
            $content = parseNekopoiContent($dom, $xpath, $site, $url);
        } 
        // Check if site is komiku
        elseif (strpos($url, 'komiku.id') !== false || strpos($url, 'komiku.co.id') !== false || strpos($url, 'komiku.net') !== false) {
            file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Detected komiku site, using specialized parser\n", FILE_APPEND);
            $content = parseKomikuContent($dom, $xpath, $site, $url);
        }
        // Generic parsing based on category
        else {
            switch ($category) {
                case 'Video':
                    $content = parseVideoContent($dom, $xpath, $site, $url);
                    break;
                case 'Komik/Buku':
                    $content = parseComicContent($dom, $xpath, $site, $url);
                    break;
                case 'Galeri':
                    $content = parseGalleryContent($dom, $xpath, $site, $url);
                    break;
                case 'Streaming':
                    $content = parseStreamingContent($dom, $xpath, $site, $url);
                    break;
            }
        }
        
        file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Parsing result: " . count($content) . " items found\n", FILE_APPEND);
    } catch (Exception $e) {
        throw new Exception("Parsing error: " . $e->getMessage());
    }
    
    return $content;
}

// Specialized parser for nekopoi.care
function parseNekopoiContent($dom, $xpath, $site, $baseUrl) {
    $content = [];
    
    // Try multiple selectors to find video posts
    $selectors = [
        "//article[contains(@class, 'post')]",
        "//div[contains(@class, 'post')]",
        "//div[contains(@class, 'entry')]",
        "//div[contains(@class, 'content')]",
        "//div[contains(@class, 'item')]",
        "//div[contains(@class, 'video')]"
    ];
    
    $entries = [];
    foreach ($selectors as $selector) {
        $nodes = $xpath->query($selector);
        if ($nodes->length > 0) {
            $entries = $nodes;
            break;
        }
    }
    
    // If no specific entries found, try to find any div with links and images
    if (empty($entries)) {
        $entries = $xpath->query("//div[.//a[.//img]]");
    }
    
    if (empty($entries)) {
        // Last resort: look for any links with images
        $entries = $xpath->query("//a[.//img]");
    }
    
    $count = 0;
    foreach ($entries as $entry) {
        if ($count >= 15) break; // Limit to 15 items
        
        // Try to find title
        $title = '';
        $titleNodes = $xpath->query(".//h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6", $entry);
        if ($titleNodes->length > 0) {
            $title = trim($titleNodes->item(0)->textContent);
        }
        
        // If no title found, try to get from link
        if (empty($title)) {
            $linkNodes = $xpath->query(".//a", $entry);
            if ($linkNodes->length > 0) {
                $title = trim($linkNodes->item(0)->textContent);
            }
        }
        
        // Try to find link
        $link = '';
        $linkNodes = $xpath->query(".//a", $entry);
        if ($linkNodes->length > 0) {
            $link = $linkNodes->item(0)->getAttribute('href');
        }
        
        // Try to find image
        $img = '';
        $imgNodes = $xpath->query(".//img", $entry);
        if ($imgNodes->length > 0) {
            $img = $imgNodes->item(0)->getAttribute('src');
        }
        
        // If no image found, try to find background image
        if (empty($img)) {
            $style = $entry->getAttribute('style');
            if (preg_match('/background-image:\s*url\([\'"]?(.*?)[\'"]?\)/i', $style, $matches)) {
                $img = $matches[1];
            }
        }
        
        // Make URLs absolute
        $link = makeAbsoluteUrl($link, $baseUrl);
        $img = makeAbsoluteUrl($img, $baseUrl);
        
        if (!empty($title) && !empty($link)) {
            // Extract video ID if possible
            $videoId = extractVideoId($link);
            
            $content[] = [
                'id' => $videoId ?: 'nekopoi_' . $count,
                'title' => $title,
                'description' => 'Video from ' . $site['name'],
                'thumbnail' => $img ?: 'https://picsum.photos/seed/nekopoi' . $count . '/320/180.jpg',
                'duration' => '',
                'date' => date('Y-m-d'),
                'views' => rand(1000, 100000),
                'source' => $site['id'],
                'sourceName' => $site['name'],
                'type' => 'video',
                'embedUrl' => $link
            ];
            $count++;
        }
    }
    
    return $content;
}

// Specialized parser for komiku sites
function parseKomikuContent($dom, $xpath, $site, $baseUrl) {
    $content = [];
    
    // Try multiple selectors to find comic entries
    $selectors = [
        "//div[contains(@class, 'blix')]",
        "//div[contains(@class, 'daftar')]",
        "//div[contains(@class, 'list')]",
        "//article",
        "//div[contains(@class, 'komik')]",
        "//div[contains(@class, 'manga')]"
    ];
    
    $entries = [];
    foreach ($selectors as $selector) {
        $nodes = $xpath->query($selector);
        if ($nodes->length > 0) {
            $entries = $nodes;
            break;
        }
    }
    
    // If no specific entries found, try to find any div with links and images
    if (empty($entries)) {
        $entries = $xpath->query("//div[.//a[.//img]]");
    }
    
    if (empty($entries)) {
        // Last resort: look for any links with images
        $entries = $xpath->query("//a[.//img]");
    }
    
    $count = 0;
    foreach ($entries as $entry) {
        if ($count >= 15) break; // Limit to 15 items
        
        // Try to find title
        $title = '';
        $titleNodes = $xpath->query(".//h3 | .//h4 | .//h2 | .//a[contains(@class, 'judul')]", $entry);
        if ($titleNodes->length > 0) {
            $title = trim($titleNodes->item(0)->textContent);
        }
        
        // If no title found, try to get from link
        if (empty($title)) {
            $linkNodes = $xpath->query(".//a", $entry);
            if ($linkNodes->length > 0) {
                $title = trim($linkNodes->item(0)->textContent);
            }
        }
        
        // Try to find link
        $link = '';
        $linkNodes = $xpath->query(".//a", $entry);
        if ($linkNodes->length > 0) {
            $link = $linkNodes->item(0)->getAttribute('href');
        }
        
        // Try to find image
        $img = '';
        $imgNodes = $xpath->query(".//img", $entry);
        if ($imgNodes->length > 0) {
            $img = $imgNodes->item(0)->getAttribute('src');
        }
        
        // Make URLs absolute
        $link = makeAbsoluteUrl($link, $baseUrl);
        $img = makeAbsoluteUrl($img, $baseUrl);
        
        if (!empty($title) && !empty($link)) {
            $content[] = [
                'id' => 'komiku_' . $count,
                'title' => $title,
                'description' => 'Comic from ' . $site['name'],
                'thumbnail' => $img ?: 'https://picsum.photos/seed/komiku' . $count . '/320/450.jpg',
                'date' => date('Y-m-d'),
                'views' => rand(1000, 100000),
                'source' => $site['id'],
                'sourceName' => $site['name'],
                'type' => 'comic'
            ];
            $count++;
        }
    }
    
    return $content;
}

// Function to parse video content
function parseVideoContent($dom, $xpath, $site, $baseUrl) {
    $content = [];
    
    // Try multiple selectors to find video content
    $selectors = [
        "//article[contains(@class, 'post')]",
        "//div[contains(@class, 'video')]",
        "//div[contains(@class, 'entry')]",
        "//div[contains(@class, 'content')]",
        "//div[contains(@class, 'item')]",
        "//div[contains(@class, 'media')]",
        "//div[contains(@class, 'post')]"
    ];
    
    $entries = [];
    foreach ($selectors as $selector) {
        $nodes = $xpath->query($selector);
        if ($nodes->length > 0) {
            $entries = $nodes;
            break;
        }
    }
    
    // If no specific entries found, try to find any div with links and images
    if (empty($entries)) {
        $entries = $xpath->query("//div[.//a[.//img]]");
    }
    
    if (empty($entries)) {
        // Last resort: look for any links with images
        $entries = $xpath->query("//a[.//img]");
    }
    
    $count = 0;
    foreach ($entries as $entry) {
        if ($count >= 15) break; // Limit to 15 items
        
        // Try to find title
        $title = '';
        $titleNodes = $xpath->query(".//h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6", $entry);
        if ($titleNodes->length > 0) {
            $title = trim($titleNodes->item(0)->textContent);
        }
        
        // If no title found, try to get from link
        if (empty($title)) {
            $linkNodes = $xpath->query(".//a", $entry);
            if ($linkNodes->length > 0) {
                $title = trim($linkNodes->item(0)->textContent);
            }
        }
        
        // Try to find link
        $link = '';
        $linkNodes = $xpath->query(".//a", $entry);
        if ($linkNodes->length > 0) {
            $link = $linkNodes->item(0)->getAttribute('href');
        }
        
        // Try to find image
        $img = '';
        $imgNodes = $xpath->query(".//img", $entry);
        if ($imgNodes->length > 0) {
            $img = $imgNodes->item(0)->getAttribute('src');
        }
        
        // If no image found, try to find background image
        if (empty($img)) {
            $style = $entry->getAttribute('style');
            if (preg_match('/background-image:\s*url\([\'"]?(.*?)[\'"]?\)/i', $style, $matches)) {
                $img = $matches[1];
            }
        }
        
        // Make URLs absolute
        $link = makeAbsoluteUrl($link, $baseUrl);
        $img = makeAbsoluteUrl($img, $baseUrl);
        
        if (!empty($title) && !empty($link)) {
            // Extract video ID if possible
            $videoId = extractVideoId($link);
            
            $content[] = [
                'id' => $videoId ?: 'video_' . $count,
                'title' => $title,
                'description' => 'Video from ' . $site['name'],
                'thumbnail' => $img ?: 'https://picsum.photos/seed/video' . $count . '/320/180.jpg',
                'duration' => '',
                'date' => date('Y-m-d'),
                'views' => rand(1000, 100000),
                'source' => $site['id'],
                'sourceName' => $site['name'],
                'type' => 'video',
                'embedUrl' => $link
            ];
            $count++;
        }
    }
    
    return $content;
}

// Function to parse comic content
function parseComicContent($dom, $xpath, $site, $baseUrl) {
    $content = [];
    
    // Try multiple selectors to find comic content
    $selectors = [
        "//div[contains(@class, 'comic')]",
        "//div[contains(@class, 'manga')]",
        "//div[contains(@class, 'chapter')]",
        "//div[contains(@class, 'blix')]",
        "//div[contains(@class, 'daftar')]",
        "//div[contains(@class, 'list')]",
        "//article"
    ];
    
    $entries = [];
    foreach ($selectors as $selector) {
        $nodes = $xpath->query($selector);
        if ($nodes->length > 0) {
            $entries = $nodes;
            break;
        }
    }
    
    // If no specific entries found, try to find any div with links and images
    if (empty($entries)) {
        $entries = $xpath->query("//div[.//a[.//img]]");
    }
    
    if (empty($entries)) {
        // Last resort: look for any links with images
        $entries = $xpath->query("//a[.//img]");
    }
    
    $count = 0;
    foreach ($entries as $entry) {
        if ($count >= 15) break; // Limit to 15 items
        
        // Try to find title
        $title = '';
        $titleNodes = $xpath->query(".//h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6", $entry);
        if ($titleNodes->length > 0) {
            $title = trim($titleNodes->item(0)->textContent);
        }
        
        // If no title found, try to get from link
        if (empty($title)) {
            $linkNodes = $xpath->query(".//a", $entry);
            if ($linkNodes->length > 0) {
                $title = trim($linkNodes->item(0)->textContent);
            }
        }
        
        // Try to find link
        $link = '';
        $linkNodes = $xpath->query(".//a", $entry);
        if ($linkNodes->length > 0) {
            $link = $linkNodes->item(0)->getAttribute('href');
        }
        
        // Try to find image
        $img = '';
        $imgNodes = $xpath->query(".//img", $entry);
        if ($imgNodes->length > 0) {
            $img = $imgNodes->item(0)->getAttribute('src');
        }
        
        // Make URLs absolute
        $link = makeAbsoluteUrl($link, $baseUrl);
        $img = makeAbsoluteUrl($img, $baseUrl);
        
        if (!empty($title) && !empty($link)) {
            $content[] = [
                'id' => 'comic_' . $count,
                'title' => $title,
                'description' => 'Comic from ' . $site['name'],
                'thumbnail' => $img ?: 'https://picsum.photos/seed/comic' . $count . '/320/450.jpg',
                'date' => date('Y-m-d'),
                'views' => rand(1000, 100000),
                'source' => $site['id'],
                'sourceName' => $site['name'],
                'type' => 'comic'
            ];
            $count++;
        }
    }
    
    return $content;
}

// Function to parse gallery content
function parseGalleryContent($dom, $xpath, $site, $baseUrl) {
    $content = [];
    
    // Try multiple selectors to find gallery content
    $selectors = [
        "//div[contains(@class, 'gallery')]",
        "//div[contains(@class, 'album')]",
        "//div[contains(@class, 'portfolio')]",
        "//figure",
        "//div[contains(@class, 'photo')]",
        "//div[contains(@class, 'image')]",
        "//article"
    ];
    
    $entries = [];
    foreach ($selectors as $selector) {
        $nodes = $xpath->query($selector);
        if ($nodes->length > 0) {
            $entries = $nodes;
            break;
        }
    }
    
    // If no specific entries found, try to find any div with links and images
    if (empty($entries)) {
        $entries = $xpath->query("//div[.//a[.//img]]");
    }
    
    if (empty($entries)) {
        // Last resort: look for any links with images
        $entries = $xpath->query("//a[.//img]");
    }
    
    $count = 0;
    foreach ($entries as $entry) {
        if ($count >= 15) break; // Limit to 15 items
        
        // Try to find title
        $title = '';
        $titleNodes = $xpath->query(".//h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6 | .//figcaption", $entry);
        if ($titleNodes->length > 0) {
            $title = trim($titleNodes->item(0)->textContent);
        }
        
        // If no title found, try to get from link or image alt
        if (empty($title)) {
            $linkNodes = $xpath->query(".//a", $entry);
            if ($linkNodes->length > 0) {
                $title = trim($linkNodes->item(0)->textContent);
            }
            
            if (empty($title)) {
                $imgNodes = $xpath->query(".//img", $entry);
                if ($imgNodes->length > 0) {
                    $title = $imgNodes->item(0)->getAttribute('alt');
                }
            }
        }
        
        // Try to find link
        $link = '';
        $linkNodes = $xpath->query(".//a", $entry);
        if ($linkNodes->length > 0) {
            $link = $linkNodes->item(0)->getAttribute('href');
        }
        
        // Try to find image
        $img = '';
        $imgNodes = $xpath->query(".//img", $entry);
        if ($imgNodes->length > 0) {
            $img = $imgNodes->item(0)->getAttribute('src');
        }
        
        // Make URLs absolute
        $link = makeAbsoluteUrl($link, $baseUrl);
        $img = makeAbsoluteUrl($img, $baseUrl);
        
        if (!empty($img)) {
            $content[] = [
                'id' => 'gallery_' . $count,
                'title' => $title ?: 'Image from ' . $site['name'],
                'description' => 'Image from ' . $site['name'],
                'thumbnail' => $img,
                'date' => date('Y-m-d'),
                'views' => rand(1000, 100000),
                'source' => $site['id'],
                'sourceName' => $site['name'],
                'type' => 'gallery'
            ];
            $count++;
        }
    }
    
    return $content;
}

// Function to parse streaming content
function parseStreamingContent($dom, $xpath, $site, $baseUrl) {
    $content = [];
    
    // Try multiple selectors to find streaming content
    $selectors = [
        "//div[contains(@class, 'stream')]",
        "//div[contains(@class, 'live')]",
        "//div[contains(@class, 'broadcast')]",
        "//div[contains(@class, 'video')]",
        "//div[contains(@class, 'entry')]",
        "//div[contains(@class, 'content')]",
        "//article"
    ];
    
    $entries = [];
    foreach ($selectors as $selector) {
        $nodes = $xpath->query($selector);
        if ($nodes->length > 0) {
            $entries = $nodes;
            break;
        }
    }
    
    // If no specific entries found, try to find any div with links and images
    if (empty($entries)) {
        $entries = $xpath->query("//div[.//a[.//img]]");
    }
    
    if (empty($entries)) {
        // Last resort: look for any links with images
        $entries = $xpath->query("//a[.//img]");
    }
    
    $count = 0;
    foreach ($entries as $entry) {
        if ($count >= 15) break; // Limit to 15 items
        
        // Try to find title
        $title = '';
        $titleNodes = $xpath->query(".//h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6", $entry);
        if ($titleNodes->length > 0) {
            $title = trim($titleNodes->item(0)->textContent);
        }
        
        // If no title found, try to get from link
        if (empty($title)) {
            $linkNodes = $xpath->query(".//a", $entry);
            if ($linkNodes->length > 0) {
                $title = trim($linkNodes->item(0)->textContent);
            }
        }
        
        // Try to find link
        $link = '';
        $linkNodes = $xpath->query(".//a", $entry);
        if ($linkNodes->length > 0) {
            $link = $linkNodes->item(0)->getAttribute('href');
        }
        
        // Try to find image
        $img = '';
        $imgNodes = $xpath->query(".//img", $entry);
        if ($imgNodes->length > 0) {
            $img = $imgNodes->item(0)->getAttribute('src');
        }
        
        // Make URLs absolute
        $link = makeAbsoluteUrl($link, $baseUrl);
        $img = makeAbsoluteUrl($img, $baseUrl);
        
        if (!empty($title) && !empty($link)) {
            // Extract stream ID if possible
            $streamId = extractStreamId($link);
            
            $content[] = [
                'id' => $streamId ?: 'stream_' . $count,
                'title' => $title,
                'description' => 'Stream from ' . $site['name'],
                'thumbnail' => $img ?: 'https://picsum.photos/seed/stream' . $count . '/320/180.jpg',
                'date' => date('Y-m-d'),
                'views' => rand(1000, 100000),
                'source' => $site['id'],
                'sourceName' => $site['name'],
                'type' => 'streaming',
                'embedUrl' => $link
            ];
            $count++;
        }
    }
    
    return $content;
}

// Helper functions

function makeAbsoluteUrl($url, $baseUrl) {
    if (empty($url)) return '';
    
    // If URL is already absolute, return as is
    if (parse_url($url, PHP_URL_SCHEME) != '') {
        return $url;
    }
    
    // Parse base URL
    $baseParts = parse_url($baseUrl);
    $base = $baseParts['scheme'] . '://' . $baseParts['host'];
    
    // Handle relative URL
    if (substr($url, 0, 1) == '/') {
        return $base . $url;
    } else {
        $path = isset($baseParts['path']) ? dirname($baseParts['path']) : '';
        return $base . $path . '/' . $url;
    }
}

function extractVideoId($url) {
    // YouTube
    if (strpos($url, 'youtube') !== false || strpos($url, 'youtu.be') !== false) {
        if (strpos($url, 'youtu.be') !== false) {
            $path = explode('/', parse_url($url, PHP_URL_PATH));
            return end($path);
        } else {
            parse_str(parse_url($url, PHP_URL_QUERY), $params);
            return isset($params['v']) ? $params['v'] : '';
        }
    }
    
    // Vimeo
    if (strpos($url, 'vimeo') !== false) {
        $path = explode('/', parse_url($url, PHP_URL_PATH));
        return end($path);
    }
    
    // Dailymotion
    if (strpos($url, 'dailymotion') !== false) {
        $path = explode('/', parse_url($url, PHP_URL_PATH));
        return end($path);
    }
    
    return '';
}

function extractStreamId($url) {
    // Twitch
    if (strpos($url, 'twitch') !== false) {
        $path = explode('/', parse_url($url, PHP_URL_PATH));
        return end($path);
    }
    
    // YouTube Live
    if (strpos($url, 'youtube.com/live') !== false) {
        $path = explode('/', parse_url($url, PHP_URL_PATH));
        return end($path);
    }
    
    // Facebook Live
    if (strpos($url, 'facebook.com') !== false && strpos($url, 'videos') !== false) {
        $path = explode('/', parse_url($url, PHP_URL_PATH));
        return end($path);
    }
    
    return '';
}

// Function to get content
function getContent($conn, $userAgent) {
    try {
        // Get parameters
        $id = isset($_GET['id']) ? $_GET['id'] : '';
        $source = isset($_GET['source']) ? (int)$_GET['source'] : 0;
        
        if (empty($id) || empty($source)) {
            throw new Exception('Missing parameters');
        }
        
        // Get site info
        $sql = "SELECT * FROM sites WHERE id = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("i", $source);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            throw new Exception('Site not found');
        }
        
        $site = $result->fetch_assoc();
        $stmt->close();
        
        // Get content details
        $content = fetchContentDetailsFromSite($site, $id, $userAgent);
        
        if ($content) {
            echo json_encode(['success' => true, 'content' => $content]);
        } else {
            throw new Exception('Content not found');
        }
    } catch (Exception $e) {
        file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] getContent Error: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan saat memuat konten. Silakan coba lagi.']);
    }
}

// Function to fetch content details from a site
function fetchContentDetailsFromSite($site, $id, $userAgent) {
    $url = $site['url'];
    $category = $site['category'];
    
    // Construct content URL based on category and ID
    $contentUrl = '';
    
    // Check if ID is a URL
    if (filter_var($id, FILTER_VALIDATE_URL)) {
        $contentUrl = $id;
    } else {
        switch ($category) {
            case 'Video':
                if (strpos($url, 'youtube') !== false) {
                    $contentUrl = 'https://www.youtube.com/watch?v=' . $id;
                } elseif (strpos($url, 'vimeo') !== false) {
                    $contentUrl = 'https://vimeo.com/' . $id;
                } else {
                    // Try to construct URL from the base URL and ID
                    $contentUrl = rtrim($url, '/') . '/' . $id;
                }
                break;
            case 'Streaming':
                if (strpos($url, 'twitch') !== false) {
                    $contentUrl = 'https://www.twitch.tv/' . $id;
                } elseif (strpos($url, 'youtube') !== false) {
                    $contentUrl = 'https://www.youtube.com/live/' . $id;
                } else {
                    // Try to construct URL from the base URL and ID
                    $contentUrl = rtrim($url, '/') . '/' . $id;
                }
                break;
            default:
                // For other categories, try to construct URL from the base URL and ID
                $contentUrl = rtrim($url, '/') . '/' . $id;
                break;
        }
    }
    
    if (empty($contentUrl)) {
        return null;
    }
    
    file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Fetching content details from: $contentUrl\n", FILE_APPEND);
    
    // Advanced cURL setup for content details
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $contentUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERAGENT, $userAgent);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_COOKIEJAR, 'cookies.txt');
    curl_setopt($ch, CURLOPT_COOKIEFILE, 'cookies.txt');
    
    // Advanced bypass options
    curl_setopt($ch, CURLOPT_AUTOREFERER, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 10);
    curl_setopt($ch, CURLOPT_HEADER, false);
    curl_setopt($ch, CURLOPT_FAILONERROR, false);
    curl_setopt($ch, CURLOPT_ENCODING, 'gzip, deflate, br');
    
    // Set headers to mimic real browser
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
    
    // Add specific headers for certain sites
    if (strpos($url, 'nekopoi.care') !== false) {
        $headers[] = 'Referer: https://www.google.com/';
        $headers[] = 'DNT: 1';
        $headers[] = 'Sec-GPC: 1';
    } elseif (strpos($url, 'komiku.id') !== false || strpos($url, 'komiku.co.id') !== false) {
        $headers[] = 'Referer: https://www.google.com/';
        $headers[] = 'DNT: 1';
        $headers[] = 'Sec-GPC: 1';
    }
    
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    
    $html = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    
    file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Content Details cURL Result: HTTP $httpCode, Final URL: $finalUrl\n", FILE_APPEND);
    
    // If first attempt fails, try with different user agents
    if ($httpCode !== 200 || empty($html)) {
        $userAgents = [
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/92.0.4515.131 Safari/537.36',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/14.1.1 Safari/605.1.15',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:90.0) Gecko/20100101 Firefox/90.0',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/92.0.4515.107 Safari/537.36',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 14_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/14.1.1 Mobile/15E148 Safari/604.1'
        ];
        
        foreach ($userAgents as $ua) {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $contentUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERAGENT, $ua);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 60);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($ch, CURLOPT_COOKIEJAR, 'cookies.txt');
            curl_setopt($ch, CURLOPT_COOKIEFILE, 'cookies.txt');
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_ENCODING, 'gzip, deflate, br');
            
            $html = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $error = curl_error($ch);
            $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
            curl_close($ch);
            
            file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Retry with $ua: HTTP $httpCode, Final URL: $finalUrl, Error: $error\n", FILE_APPEND);
            
            if ($httpCode === 200 && !empty($html)) {
                break;
            }
        }
    }
    
    if ($httpCode !== 200 || empty($html)) {
        return null;
    }
    
    // Parse HTML based on category
    $content = null;
    
    try {
        // Create a DOM parser
        $dom = new DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new DOMXPath($dom);
        
        // Check if site is nekopoi.care
        if (strpos($url, 'nekopoi.care') !== false) {
            $content = parseNekopoiContentDetails($dom, $xpath, $site, $id, $contentUrl);
        } 
        // Check if site is komiku
        elseif (strpos($url, 'komiku.id') !== false || strpos($url, 'komiku.co.id') !== false || strpos($url, 'komiku.net') !== false) {
            $content = parseKomikuContentDetails($dom, $xpath, $site, $id, $contentUrl);
        }
        // Generic parsing based on category
        else {
            switch ($category) {
                case 'Video':
                    $content = parseVideoDetails($dom, $xpath, $site, $id, $contentUrl);
                    break;
                case 'Komik/Buku':
                    $content = parseComicDetails($dom, $xpath, $site, $id, $contentUrl);
                    break;
                case 'Galeri':
                    $content = parseGalleryDetails($dom, $xpath, $site, $id, $contentUrl);
                    break;
                case 'Streaming':
                    $content = parseStreamingDetails($dom, $xpath, $site, $id, $contentUrl);
                    break;
            }
        }
    } catch (Exception $e) {
        file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] Content Details Parsing Error: " . $e->getMessage() . "\n", FILE_APPEND);
        return null;
    }
    
    return $content;
}

// Specialized parser for nekopoi.care content details
function parseNekopoiContentDetails($dom, $xpath, $site, $id, $contentUrl) {
    $title = '';
    $description = '';
    $embedUrl = '';
    
    // Get title
    $titleNode = $xpath->query("//title");
    if ($titleNode->length > 0) {
        $title = trim($titleNode->item(0)->textContent);
    }
    
    // If no title from title tag, try to find h1
    if (empty($title)) {
        $titleNode = $xpath->query("//h1");
        if ($titleNode->length > 0) {
            $title = trim($titleNode->item(0)->textContent);
        }
    }
    
    // Get description
    $descNode = $xpath->query("//meta[@name='description']");
    if ($descNode->length > 0) {
        $description = $descNode->item(0)->getAttribute('content');
    }
    
    // Try to find iframe - this is the most important part for video playback
    $iframes = $xpath->query("//iframe");
    foreach ($iframes as $iframe) {
        $src = $iframe->getAttribute('src');
        if (!empty($src) && (
            strpos($src, 'youtube') !== false || 
            strpos($src, 'vimeo') !== false || 
            strpos($src, 'dailymotion') !== false ||
            strpos($src, 'stream') !== false ||
            strpos($src, 'embed') !== false
        )) {
            $embedUrl = $src;
            break;
        }
    }
    
    // If no iframe found, try to find video element
    if (empty($embedUrl)) {
        $videos = $xpath->query("//video");
        foreach ($videos as $video) {
            $src = $video->getAttribute('src');
            if (!empty($src)) {
                $embedUrl = $src;
                break;
            }
        }
    }
    
    // If still no embed URL, try to find video links
    if (empty($embedUrl)) {
        $links = $xpath->query("//a[contains(@href, '.mp4') or contains(@href, '.webm') or contains(@href, '.avi') or contains(@href, '.mkv')]");
        foreach ($links as $link) {
            $href = $link->getAttribute('href');
            if (!empty($href)) {
                $embedUrl = $href;
                break;
            }
        }
    }
    
    // If still no embed URL, use the original URL
    if (empty($embedUrl)) {
        $embedUrl = $contentUrl;
    }
    
    return [
        'id' => $id,
        'title' => $title,
        'description' => $description,
        'embedUrl' => $embedUrl,
        'date' => date('Y-m-d'),
        'views' => 0,
        'source' => $site['id'],
        'sourceName' => $site['name'],
        'type' => 'video'
    ];
}

// Specialized parser for komiku content details
function parseKomikuContentDetails($dom, $xpath, $site, $id, $contentUrl) {
    $title = '';
    $description = '';
    $coverUrl = '';
    $pages = [];
    
    // Get title
    $titleNode = $xpath->query("//title");
    if ($titleNode->length > 0) {
        $title = trim($titleNode->item(0)->textContent);
    }
    
    // If no title from title tag, try to find h1
    if (empty($title)) {
        $titleNode = $xpath->query("//h1");
        if ($titleNode->length > 0) {
            $title = trim($titleNode->item(0)->textContent);
        }
    }
    
    // Get description
    $descNode = $xpath->query("//meta[@name='description']");
    if ($descNode->length > 0) {
        $description = $descNode->item(0)->getAttribute('content');
    }
    
    // Get cover image - look for the largest image
    $images = $xpath->query("//img");
    $maxSize = 0;
    $coverUrl = '';
    
    foreach ($images as $image) {
        $src = $image->getAttribute('src');
        $width = $image->getAttribute('width');
        $height = $image->getAttribute('height');
        
        // Skip small images (likely icons)
        if ((!empty($width) && $width < 100) || (!empty($height) && $height < 100)) {
            continue;
        }
        
        // Calculate size
        $size = ($width ?: 0) * ($height ?: 0);
        if ($size > $maxSize) {
            $maxSize = $size;
            $coverUrl = $src;
        }
    }
    
    // Get comic pages - look for all large images
    foreach ($images as $image) {
        $src = $image->getAttribute('src');
        $alt = $image->getAttribute('alt');
        $width = $image->getAttribute('width');
        $height = $image->getAttribute('height');
        
        // Skip small images (likely icons)
        if ((!empty($width) && $width < 200) || (!empty($height) && $height < 300)) {
            continue;
        }
        
        $pages[] = [
            'number' => count($pages) + 1,
            'url' => $src,
            'title' => $alt ?: 'Page ' . (count($pages) + 1)
        ];
    }
    
    return [
        'id' => $id,
        'title' => $title,
        'description' => $description,
        'coverUrl' => $coverUrl,
        'pages' => $pages,
        'date' => date('Y-m-d'),
        'views' => 0,
        'source' => $site['id'],
        'sourceName' => $site['name'],
        'type' => 'comic'
    ];
}

// Function to parse video details
function parseVideoDetails($dom, $xpath, $site, $id, $contentUrl) {
    $title = '';
    $description = '';
    $embedUrl = '';
    
    // Get title
    $titleNode = $xpath->query("//title");
    if ($titleNode->length > 0) {
        $title = trim($titleNode->item(0)->textContent);
    }
    
    // Get description
    $descNode = $xpath->query("//meta[@name='description']");
    if ($descNode->length > 0) {
        $description = $descNode->item(0)->getAttribute('content');
    }
    
    // Try to find iframe - this is the most important part for video playback
    $iframes = $xpath->query("//iframe");
    foreach ($iframes as $iframe) {
        $src = $iframe->getAttribute('src');
        if (!empty($src) && (
            strpos($src, 'youtube') !== false || 
            strpos($src, 'vimeo') !== false || 
            strpos($src, 'dailymotion') !== false ||
            strpos($src, 'stream') !== false ||
            strpos($src, 'embed') !== false
        )) {
            $embedUrl = $src;
            break;
        }
    }
    
    // If no iframe found, try to find video element
    if (empty($embedUrl)) {
        $videos = $xpath->query("//video");
        foreach ($videos as $video) {
            $src = $video->getAttribute('src');
            if (!empty($src)) {
                $embedUrl = $src;
                break;
            }
        }
    }
    
    // If still no embed URL, try to find video links
    if (empty($embedUrl)) {
        $links = $xpath->query("//a[contains(@href, '.mp4') or contains(@href, '.webm') or contains(@href, '.avi') or contains(@href, '.mkv')]");
        foreach ($links as $link) {
            $href = $link->getAttribute('href');
            if (!empty($href)) {
                $embedUrl = $href;
                break;
            }
        }
    }
    
    // Create embed URL based on site type
    if (empty($embedUrl)) {
        if (strpos($site['url'], 'youtube') !== false) {
            $embedUrl = 'https://www.youtube.com/embed/' . $id;
        } elseif (strpos($site['url'], 'vimeo') !== false) {
            $embedUrl = 'https://player.vimeo.com/video/' . $id;
        } else {
            $embedUrl = $contentUrl;
        }
    }
    
    return [
        'id' => $id,
        'title' => $title,
        'description' => $description,
        'embedUrl' => $embedUrl,
        'date' => date('Y-m-d'),
        'views' => 0,
        'source' => $site['id'],
        'sourceName' => $site['name'],
        'type' => 'video'
    ];
}

// Function to parse comic details
function parseComicDetails($dom, $xpath, $site, $id, $contentUrl) {
    $title = '';
    $description = '';
    $coverUrl = '';
    $pages = [];
    
    // Get title
    $titleNode = $xpath->query("//title");
    if ($titleNode->length > 0) {
        $title = trim($titleNode->item(0)->textContent);
    }
    
    // Get description
    $descNode = $xpath->query("//meta[@name='description']");
    if ($descNode->length > 0) {
        $description = $descNode->item(0)->getAttribute('content');
    }
    
    // Get cover image - look for the largest image
    $images = $xpath->query("//img");
    $maxSize = 0;
    $coverUrl = '';
    
    foreach ($images as $image) {
        $src = $image->getAttribute('src');
        $width = $image->getAttribute('width');
        $height = $image->getAttribute('height');
        
        // Skip small images (likely icons)
        if ((!empty($width) && $width < 100) || (!empty($height) && $height < 100)) {
            continue;
        }
        
        // Calculate size
        $size = ($width ?: 0) * ($height ?: 0);
        if ($size > $maxSize) {
            $maxSize = $size;
            $coverUrl = $src;
        }
    }
    
    // Get comic pages - look for all large images
    foreach ($images as $image) {
        $src = $image->getAttribute('src');
        $alt = $image->getAttribute('alt');
        $width = $image->getAttribute('width');
        $height = $image->getAttribute('height');
        
        // Skip small images (likely icons)
        if ((!empty($width) && $width < 200) || (!empty($height) && $height < 300)) {
            continue;
        }
        
        $pages[] = [
            'number' => count($pages) + 1,
            'url' => $src,
            'title' => $alt ?: 'Page ' . (count($pages) + 1)
        ];
    }
    
    return [
        'id' => $id,
        'title' => $title,
        'description' => $description,
        'coverUrl' => $coverUrl,
        'pages' => $pages,
        'date' => date('Y-m-d'),
        'views' => 0,
        'source' => $site['id'],
        'sourceName' => $site['name'],
        'type' => 'comic'
    ];
}

// Function to parse gallery details
function parseGalleryDetails($dom, $xpath, $site, $id, $contentUrl) {
    $title = '';
    $description = '';
    $images = [];
    
    // Get title
    $titleNode = $xpath->query("//title");
    if ($titleNode->length > 0) {
        $title = trim($titleNode->item(0)->textContent);
    }
    
    // Get description
    $descNode = $xpath->query("//meta[@name='description']");
    if ($descNode->length > 0) {
        $description = $descNode->item(0)->getAttribute('content');
    }
    
    // Get all images that are not too small
    $imageNodes = $xpath->query("//img");
    foreach ($imageNodes as $image) {
        $src = $image->getAttribute('src');
        $alt = $image->getAttribute('alt');
        $width = $image->getAttribute('width');
        $height = $image->getAttribute('height');
        
        // Skip small images (likely icons)
        if ((!empty($width) && $width < 100) || (!empty($height) && $height < 100)) {
            continue;
        }
        
        $images[] = [
            'title' => $alt ?: 'Image',
            'url' => $src
        ];
    }
    
    return [
        'id' => $id,
        'title' => $title,
        'description' => $description,
        'images' => $images,
        'date' => date('Y-m-d'),
        'views' => 0,
        'source' => $site['id'],
        'sourceName' => $site['name'],
        'type' => 'gallery'
    ];
}

// Function to parse streaming details
function parseStreamingDetails($dom, $xpath, $site, $id, $contentUrl) {
    $title = '';
    $description = '';
    $embedUrl = '';
    
    // Get title
    $titleNode = $xpath->query("//title");
    if ($titleNode->length > 0) {
        $title = trim($titleNode->item(0)->textContent);
    }
    
    // Get description
    $descNode = $xpath->query("//meta[@name='description']");
    if ($descNode->length > 0) {
        $description = $descNode->item(0)->getAttribute('content');
    }
    
    // Try to find iframe - this is the most important part for streaming
    $iframes = $xpath->query("//iframe");
    foreach ($iframes as $iframe) {
        $src = $iframe->getAttribute('src');
        if (!empty($src) && (
            strpos($src, 'twitch') !== false || 
            strpos($src, 'youtube') !== false || 
            strpos($src, 'facebook') !== false ||
            strpos($src, 'stream') !== false ||
            strpos($src, 'embed') !== false
        )) {
            $embedUrl = $src;
            break;
        }
    }
    
    // If no iframe found, try to find video element
    if (empty($embedUrl)) {
        $videos = $xpath->query("//video");
        foreach ($videos as $video) {
            $src = $video->getAttribute('src');
            if (!empty($src)) {
                $embedUrl = $src;
                break;
            }
        }
    }
    
    // Create embed URL based on site type
    if (empty($embedUrl)) {
        if (strpos($site['url'], 'twitch') !== false) {
            $embedUrl = 'https://player.twitch.tv/?channel=' . $id;
        } elseif (strpos($site['url'], 'youtube') !== false) {
            $embedUrl = 'https://www.youtube.com/embed/' . $id;
        } else {
            $embedUrl = $contentUrl;
        }
    }
    
    return [
        'id' => $id,
        'title' => $title,
        'description' => $description,
        'embedUrl' => $embedUrl,
        'date' => date('Y-m-d'),
        'views' => 0,
        'source' => $site['id'],
        'sourceName' => $site['name'],
        'type' => 'streaming'
    ];
}

// Function to toggle bookmark
function toggleBookmark($conn) {
    try {
        // Get parameters
        $id = isset($_POST['id']) ? $_POST['id'] : '';
        $source = isset($_POST['source']) ? (int)$_POST['source'] : 0;
        
        if (empty($id) || empty($source)) {
            throw new Exception('Missing parameters');
        }
        
        // Get user IP
        $userIp = $_SERVER['REMOTE_ADDR'];
        
        // Check if bookmark exists
        $sql = "SELECT id FROM bookmarks WHERE site_id = ? AND content_id = ? AND user_ip = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("iss", $source, $id, $userIp);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            // Bookmark exists, remove it
            $sql = "DELETE FROM bookmarks WHERE site_id = ? AND content_id = ? AND user_ip = ?";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            $stmt->bind_param("iss", $source, $id, $userIp);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Bookmark removed']);
            } else {
                throw new Exception('Error removing bookmark');
            }
        } else {
            // Bookmark doesn't exist, add it
            $sql = "INSERT INTO bookmarks (site_id, content_id, user_ip) VALUES (?, ?, ?)";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                throw new Exception("Prepare failed: " . $conn->error);
            }
            $stmt->bind_param("iss", $source, $id, $userIp);
            
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Bookmark added']);
            } else {
                throw new Exception('Error adding bookmark');
            }
        }
        
        $stmt->close();
    } catch (Exception $e) {
        file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] toggleBookmark Error: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan. Silakan coba lagi.']);
    }
}

// Function to log client-side errors
function logClientError() {
    try {
        // Get JSON data from request body
        $json = file_get_contents('php://input');
        $data = json_decode($json, true);
        
        if (!$data || !isset($data['message'])) {
            throw new Exception('Invalid error data');
        }
        
        // Log error to file
        $error_message = "[" . date('Y-m-d H:i:s') . "] Client Error: " . $data['message'] . 
                        " | URL: " . ($data['url'] ?? 'N/A') . 
                        " | User Agent: " . ($data['userAgent'] ?? 'N/A') . 
                        " | Timestamp: " . ($data['timestamp'] ?? date('Y-m-d H:i:s')) . "\n";
        
        file_put_contents('error.txt', $error_message, FILE_APPEND);
        
        echo json_encode(['success' => true]);
    } catch (Exception $e) {
        file_put_contents('error.txt', "[" . date('Y-m-d H:i:s') . "] logClientError Error: " . $e->getMessage() . "\n", FILE_APPEND);
        echo json_encode(['success' => false, 'message' => 'Failed to log error']);
    }
}
?>