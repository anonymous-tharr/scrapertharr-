# Web Perantara - Premium Multimedia Aggregator

Web Perantara is a web application designed to aggregate multimedia content (videos, comics, galleries, etc.) from various websites that you manually add. It provides a centralized, premium interface to browse content from your favorite sources.

## Key Features

- **Centralized Dashboard**: View content from all your added sites in one place.
- **Background Content Fetching**: A robust crawler works in the background to fetch and update content without slowing down the user experience.
- **Modern UI/UX**: A responsive, dark-themed interface inspired by premium streaming services.
- **Categorization**: Automatically categorizes content based on the source site's type.
- **Extensible**: Designed to be easily extended with new parsers for additional websites.

---

## New Architecture Overview

This version of Web Perantara has been completely re-architected for performance, stability, and scalability. The old version scraped websites live, which was slow and unreliable. The new version uses a much more robust two-part system:

1.  **The Crawler (`crawler.php`)**: This is a powerful background script that does the heavy lifting. It periodically visits each active site, uses a specific parser to extract content, and saves it to the local database.
2.  **The API (`api.php`)**: This is a lightweight and fast API that serves content to the front end. It no longer performs any live scraping. Instead, it simply reads the content that the crawler has already saved to the database.

This separation ensures that the user interface is always fast and responsive, regardless of how slow the target websites are.

---

## Installation and Setup

Follow these steps carefully to get the application running on your server (e.g., InfinityFree).

### Step 1: Configure the Database

1.  Open the `db_config.php` file.
2.  Find the following lines of code:
    ```php
    $db_host = 'sql301.infinityfree.com';
    $db_user = 'if0_39678704';
    $db_pass = 'YSmmTG5Cb3';
    $db_name = 'if0_39678704_database';
    ```
3.  Replace the placeholder values with your actual database credentials from your hosting provider's control panel (e.g., VistaPanel in InfinityFree).

### Step 2: Set Up Database Tables

1.  After configuring the database and uploading all the files to your server, you need to create the necessary tables.
2.  Open your web browser and navigate to the `setup.php` script on your server. For example: `http://your-domain.com/setup.php`.
3.  You should see a success message indicating that the tables (`content`, `error_logs`) have been created.
4.  **IMPORTANT**: For security reasons, you should delete the `setup.php` file from your server after you see the success message.

### Step 3: Set Up the Cron Job for the Crawler

The application will not show any content until the crawler has run at least once. You need to set up a cron job to run `crawler.php` periodically.

1.  Log in to your hosting control panel (e.g., VistaPanel).
2.  Find the "Cron Jobs" or "Scheduled Tasks" section.
3.  Create a new cron job. The command to run will be something like:
    ```bash
    /usr/bin/php /path/to/your/public_html/crawler.php
    ```
    *(You may need to find the correct path to PHP and the full path to your `crawler.php` file from your hosting provider's documentation.)*
4.  Set the schedule. A good starting point is to run it **once every hour** or **once every few hours**. A common cron schedule for once per hour is:
    ```
    0 * * * *
    ```
5.  Save the cron job. It will now automatically fetch new content from your added sites on the schedule you set.

---

## How to Use

1.  **Add a Site**: On the main page, use the "Tambah Situs Baru" form to add a new website URL and select its category.
2.  **Browse Content**: Once the crawler has run, content will appear in the "Konten Teragregasi" section.
3.  **Filter and Sort**: Use the navigation bar and dropdown menus to filter content by category or sort it.
4.  **View Content**: Click on any content card to open a modal and view the details.

## Troubleshooting

-   **No content is appearing**:
    -   Have you run the `setup.php` script to create the database tables?
    -   Have you set up the cron job for `crawler.php`?
    -   Has the cron job had enough time to run at least once?
    -   Check the `error_logs` table in your database (via phpMyAdmin) for any errors from the crawler.

-   **A specific site is not providing content**:
    -   The site might be protected by advanced anti-scraping measures.
    -   The site's HTML structure may have changed, breaking the parser. This would require updating the specific parser function in `crawler.php`.
