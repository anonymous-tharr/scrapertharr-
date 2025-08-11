<?php
// This script is designed to be run from the command line via a cron job.
// It scrapes content from active sites and populates the content_cache table.

require_once 'db_config.php';
require_once 'lib/scrapers.php';

echo "Starting scraper cron job...\n";
file_put_contents('scraper.log', "[" . date('Y-m-d H:i:s') . "] Starting scraper cron job.\n", FILE_APPEND);

try {
    // 1. Get all active sites
    $sites_sql = "SELECT * FROM sites WHERE is_active = 1";
    $sites_result = $conn->query($sites_sql);
    if (!$sites_result) {
        throw new Exception("Failed to fetch sites: " . $conn->error);
    }

    $sites = [];
    while ($row = $sites_result->fetch_assoc()) {
        $sites[] = $row;
    }

    if (empty($sites)) {
        echo "No active sites to scrape.\n";
        file_put_contents('scraper.log', "[" . date('Y-m-d H:i:s') . "] No active sites found. Exiting.\n", FILE_APPEND);
        exit;
    }

    echo "Found " . count($sites) . " active sites. Starting scraping...\n";

    // 2. Loop through each site and scrape content
    $total_items_scraped = 0;
    $total_items_added = 0;

    foreach ($sites as $site) {
        echo "Scraping {$site['name']} ({$site['url']})...\n";
        file_put_contents('scraper.log', "[" . date('Y-m-d H:i:s') . "] Scraping {$site['name']}\n", FILE_APPEND);

        try {
            // Use a generic user agent for the cron job
            $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/92.0.4515.131 Safari/537.36';
            $contentItems = fetchContentFromSite($site, $userAgent);

            if (empty($contentItems) || !is_array($contentItems)) {
                echo "No content found for {$site['name']}.\n";
                file_put_contents('scraper.log', "[" . date('Y-m-d H:i:s') . "] No content found for {$site['name']}.\n", FILE_APPEND);
                continue;
            }

            echo "Found " . count($contentItems) . " potential items for {$site['name']}. Processing...\n";
            $items_added_for_site = 0;

            // 3. Insert scraped content into the cache
            $insert_sql = "
                INSERT INTO content_cache (site_id, content_hash, title, description, thumbnail_url, content_url, content_date, views, duration, type)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                title = VALUES(title),
                description = VALUES(description),
                thumbnail_url = VALUES(thumbnail_url),
                content_date = VALUES(content_date),
                views = VALUES(views),
                duration = VALUES(duration),
                scraped_at = NOW()
            ";

            $stmt = $conn->prepare($insert_sql);
            if (!$stmt) {
                throw new Exception("Prepare statement failed: " . $conn->error);
            }

            foreach ($contentItems as $item) {
                $content_url = $item['embedUrl'] ?? $item['url'] ?? '';
                if (empty($content_url)) continue;

                $content_hash = md5($site['id'] . ':' . $content_url);
                $title = $item['title'] ?? 'No Title';
                $description = $item['description'] ?? '';
                $thumbnail_url = $item['thumbnail'] ?? '';
                $content_date = !empty($item['date']) ? date('Y-m-d H:i:s', strtotime($item['date'])) : null;
                $views = $item['views'] ?? 0;
                $duration = $item['duration'] ?? '';
                $type = $item['type'] ?? $site['category'];

                $stmt->bind_param(
                    "issssssiss",
                    $site['id'],
                    $content_hash,
                    $title,
                    $description,
                    $thumbnail_url,
                    $content_url,
                    $content_date,
                    $views,
                    $duration,
                    $type
                );

                if ($stmt->execute()) {
                    // The `affected_rows` property tells us if a new row was inserted (1) or an existing row was updated (2). 0 means no change.
                    if ($conn->affected_rows > 0) {
                        $items_added_for_site++;
                    }
                } else {
                     file_put_contents('scraper.log', "[" . date('Y-m-d H:i:s') . "] Failed to insert/update item '{$title}': " . $stmt->error . "\n", FILE_APPEND);
                }
                $total_items_scraped++;
            }
            $stmt->close();

            echo "Finished processing for {$site['name']}. Added/updated {$items_added_for_site} items.\n";
            file_put_contents('scraper.log', "[" . date('Y-m-d H:i:s') . "] Finished processing for {$site['name']}. Added/updated {$items_added_for_site} items.\n", FILE_APPEND);
            $total_items_added += $items_added_for_site;

        } catch (Exception $e) {
            echo "Error scraping {$site['name']}: " . $e->getMessage() . "\n";
            file_put_contents('scraper.log', "[" . date('Y-m-d H:i:s') . "] Error scraping {$site['name']}: " . $e->getMessage() . "\n", FILE_APPEND);
        }
    }

    echo "Scraper cron job finished. Total items processed: {$total_items_scraped}. Total items added/updated: {$total_items_added}.\n";
    file_put_contents('scraper.log', "[" . date('Y-m-d H:i:s') . "] Scraper cron job finished. Total items processed: {$total_items_scraped}. Total items added/updated: {$total_items_added}.\n", FILE_APPEND);

} catch (Exception $e) {
    echo "A critical error occurred: " . $e->getMessage() . "\n";
    file_put_contents('scraper.log', "[" . date('Y-m-d H:i:s') . "] A critical error occurred: " . $e->getMessage() . "\n", FILE_APPEND);
}

$conn->close();
?>
