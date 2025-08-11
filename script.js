document.addEventListener('DOMContentLoaded', function() {
    // DOM Elements
    const contentContainer = document.getElementById('content-container');
    const loadMoreBtn = document.getElementById('load-more');
    const searchInput = document.getElementById('search-input');
    const searchButton = document.getElementById('search-button');
    const sortBySelect = document.getElementById('sort-by');
    const viewButtons = document.querySelectorAll('.view-btn');
    const navLinks = document.querySelectorAll('.main-nav a');
    
    // State
    let currentCategory = 'all';
    let currentPage = 1;
    let isLoading = false;
    let currentView = 'grid';
    let searchQuery = '';
    let sortBy = 'newest';
    
    // User Agents for rotation
    const userAgents = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/14.1.1 Safari/605.1.15',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:89.0) Gecko/20100101 Firefox/89.0',
        'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/92.0.4515.107 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.114 Safari/537.36'
    ];
    
    // Initialize
    loadContent();
    
    // Event Listeners
    loadMoreBtn.addEventListener('click', loadMoreContent);
    searchButton.addEventListener('click', performSearch);
    searchInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            performSearch();
        }
    });
    
    sortBySelect.addEventListener('change', function() {
        sortBy = this.value;
        currentPage = 1;
        loadContent();
    });
    
    viewButtons.forEach(button => {
        button.addEventListener('click', function() {
            viewButtons.forEach(btn => btn.classList.remove('active'));
            this.classList.add('active');
            currentView = this.dataset.view;
            
            if (currentView === 'grid') {
                contentContainer.classList.remove('content-list');
                contentContainer.classList.add('content-grid');
            } else {
                contentContainer.classList.remove('content-grid');
                contentContainer.classList.add('content-list');
            }
            
            currentPage = 1;
            loadContent();
        });
    });
    
    navLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            navLinks.forEach(l => l.classList.remove('active'));
            this.classList.add('active');
            currentCategory = this.dataset.category;
            currentPage = 1;
            loadContent();
        });
    });
    
    // Functions
    function loadContent() {
        if (isLoading) return;
        
        isLoading = true;
        contentContainer.innerHTML = `
            <div class="loading">
                <div class="spinner"></div>
                <p>Memuat konten...</p>
            </div>
        `;
        
        // Get random user agent
        const randomUserAgent = userAgents[Math.floor(Math.random() * userAgents.length)];
        
        // Fetch content from API
        fetch(`api.php?category=${currentCategory}&page=${currentPage}&sort=${sortBy}&q=${searchQuery}&view=${currentView}`, {
            method: 'GET',
            headers: {
                'X-User-Agent': randomUserAgent
            }
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                renderContent(data.content);
                
                // Show/hide load more button
                if (data.content.length < 12) {
                    loadMoreBtn.style.display = 'none';
                } else {
                    loadMoreBtn.style.display = 'block';
                }
            } else {
                contentContainer.innerHTML = `<div class="error-message">${data.message}</div>`;
                loadMoreBtn.style.display = 'none';
                
                // Log error
                logError('API Error: ' + data.message);
            }
            
            isLoading = false;
        })
        .catch(error => {
            console.error('Error loading content:', error);
            contentContainer.innerHTML = `<div class="error-message">Terjadi kesalahan saat memuat konten. Silakan coba lagi.</div>`;
            loadMoreBtn.style.display = 'none';
            isLoading = false;
            
            // Log error
            logError('Fetch Error: ' + error.message);
        });
    }
    
    function loadMoreContent() {
        if (isLoading) return;
        
        isLoading = true;
        currentPage++;
        
        // Get random user agent
        const randomUserAgent = userAgents[Math.floor(Math.random() * userAgents.length)];
        
        // Fetch content from API
        fetch(`api.php?category=${currentCategory}&page=${currentPage}&sort=${sortBy}&q=${searchQuery}&view=${currentView}`, {
            method: 'GET',
            headers: {
                'X-User-Agent': randomUserAgent
            }
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                appendContent(data.content);
                
                // Show/hide load more button
                if (data.content.length < 12) {
                    loadMoreBtn.style.display = 'none';
                }
            } else {
                console.error(data.message);
                
                // Log error
                logError('API Error (Load More): ' + data.message);
            }
            
            isLoading = false;
        })
        .catch(error => {
            console.error('Error loading more content:', error);
            isLoading = false;
            
            // Log error
            logError('Fetch Error (Load More): ' + error.message);
        });
    }
    
    function renderContent(content) {
        if (content.length === 0) {
            contentContainer.innerHTML = `
                <div class="no-content">
                    <svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <p>Tidak ada konten yang ditemukan.</p>
                </div>
            `;
            return;
        }
        
        let html = '';
        
        if (currentView === 'grid') {
            html = '<div class="content-grid">';
            content.forEach(item => {
                html += createContentCard(item);
            });
            html += '</div>';
        } else {
            html = '<div class="content-list">';
            content.forEach(item => {
                html += createContentCard(item, true);
            });
            html += '</div>';
        }
        
        contentContainer.innerHTML = html;
        
        // Add event listeners to content cards
        addContentCardListeners();
        
        // Initialize lazy loading
        initLazyLoading();
    }
    
    function appendContent(content) {
        if (content.length === 0) return;
        
        const gridElement = currentView === 'grid' 
            ? contentContainer.querySelector('.content-grid') 
            : contentContainer.querySelector('.content-list');
            
        if (!gridElement) return;
        
        let html = '';
        content.forEach(item => {
            html += createContentCard(item, currentView === 'list');
        });
        
        gridElement.insertAdjacentHTML('beforeend', html);
        
        // Add event listeners to new content cards
        addContentCardListeners();
        
        // Initialize lazy loading for new content
        initLazyLoading();
    }
    
    function createContentCard(item, isListView = false) {
        const listClass = isListView ? 'list-view' : '';
        const duration = item.duration ? `<span class="content-duration">${item.duration}</span>` : '';
        
        return `
            <div class="content-card ${listClass}" data-id="${item.id}" data-source="${item.source}">
                <div class="content-thumbnail">
                    <img src="${item.thumbnail}" alt="${item.title}" loading="lazy">
                    ${duration}
                </div>
                <div class="content-info">
                    <h3 class="content-title">${item.title}</h3>
                    <div class="content-meta">
                        <span class="content-source">${item.sourceName}</span>
                        <span class="content-date">${item.date}</span>
                    </div>
                    <div class="content-actions">
                        <button class="bookmark-btn" title="Bookmark">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                            </svg>
                        </button>
                        <button class="share-btn" title="Share">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="18" cy="5" r="3"></circle>
                                <circle cx="6" cy="12" r="3"></circle>
                                <circle cx="18" cy="19" r="3"></circle>
                                <line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line>
                                <line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line>
                            </svg>
                        </button>
                    </div>
                </div>
            </div>
        `;
    }
    
    function addContentCardListeners() {
        const contentCards = document.querySelectorAll('.content-card');
        
        contentCards.forEach(card => {
            // Open content in modal or new page
            card.addEventListener('click', function(e) {
                // If clicked on action buttons, don't open content
                if (e.target.closest('.content-actions')) return;
                
                const id = this.dataset.id;
                const source = this.dataset.source;
                
                // Open content in modal or new page
                openContent(id, source);
            });
            
            // Bookmark button
            const bookmarkBtn = card.querySelector('.bookmark-btn');
            if (bookmarkBtn) {
                bookmarkBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    toggleBookmark(card);
                });
            }
            
            // Share button
            const shareBtn = card.querySelector('.share-btn');
            if (shareBtn) {
                shareBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    shareContent(card);
                });
            }
        });
    }
    
    function openContent(id, source) {
        // Create modal to display content
        const modal = document.createElement('div');
        modal.className = 'content-modal';
        modal.innerHTML = `
            <div class="modal-overlay"></div>
            <div class="modal-container">
                <div class="modal-header">
                    <h3>Loading Content...</h3>
                    <button class="modal-close">&times;</button>
                </div>
                <div class="modal-content">
                    <div class="loading">
                        <div class="spinner"></div>
                        <p>Memuat konten...</p>
                    </div>
                </div>
            </div>
        `;
        
        document.body.appendChild(modal);
        
        // Close modal
        const closeBtn = modal.querySelector('.modal-close');
        const overlay = modal.querySelector('.modal-overlay');
        
        closeBtn.addEventListener('click', closeModal);
        overlay.addEventListener('click', closeModal);
        
        function closeModal() {
            document.body.removeChild(modal);
        }
        
        // Get random user agent
        const randomUserAgent = userAgents[Math.floor(Math.random() * userAgents.length)];
        
        // Fetch content details
        fetch(`api.php?action=content&id=${id}&source=${source}`, {
            method: 'GET',
            headers: {
                'X-User-Agent': randomUserAgent
            }
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                const modalContent = modal.querySelector('.modal-content');
                const modalHeader = modal.querySelector('.modal-header h3');
                
                modalHeader.textContent = data.content.title;
                
                if (data.content.type === 'video') {
                    modalContent.innerHTML = `
                        <div class="video-container">
                            <iframe src="${data.content.embedUrl}" frameborder="0" allowfullscreen></iframe>
                        </div>
                        <div class="content-details">
                            <p>${data.content.description}</p>
                            <div class="content-meta">
                                <span class="content-source">Sumber: ${data.content.sourceName}</span>
                                <span class="content-date">${data.content.date}</span>
                            </div>
                        </div>
                    `;
                } else if (data.content.type === 'gallery') {
                    let galleryHtml = '<div class="gallery-container">';
                    
                    data.content.images.forEach(image => {
                        galleryHtml += `
                            <div class="gallery-item">
                                <img src="${image.url}" alt="${image.title}" loading="lazy">
                                <p>${image.title}</p>
                            </div>
                        `;
                    });
                    
                    galleryHtml += '</div>';
                    
                    modalContent.innerHTML = `
                        ${galleryHtml}
                        <div class="content-details">
                            <p>${data.content.description}</p>
                            <div class="content-meta">
                                <span class="content-source">Sumber: ${data.content.sourceName}</span>
                                <span class="content-date">${data.content.date}</span>
                            </div>
                        </div>
                    `;
                } else if (data.content.type === 'comic') {
                    modalContent.innerHTML = `
                        <div class="comic-container">
                            <img src="${data.content.coverUrl}" alt="${data.content.title}" class="comic-cover">
                            <div class="comic-pages">
                                ${data.content.pages.map(page => `
                                    <div class="comic-page">
                                        <img src="${page.url}" alt="Page ${page.number}" loading="lazy">
                                    </div>
                                `).join('')}
                            </div>
                        </div>
                        <div class="content-details">
                            <p>${data.content.description}</p>
                            <div class="content-meta">
                                <span class="content-source">Sumber: ${data.content.sourceName}</span>
                                <span class="content-date">${data.content.date}</span>
                            </div>
                        </div>
                    `;
                } else if (data.content.type === 'streaming') {
                    modalContent.innerHTML = `
                        <div class="streaming-container">
                            <iframe src="${data.content.embedUrl}" frameborder="0" allowfullscreen></iframe>
                        </div>
                        <div class="content-details">
                            <p>${data.content.description}</p>
                            <div class="content-meta">
                                <span class="content-source">Sumber: ${data.content.sourceName}</span>
                                <span class="content-date">${data.content.date}</span>
                            </div>
                        </div>
                    `;
                }
            } else {
                const modalContent = modal.querySelector('.modal-content');
                modalContent.innerHTML = `<div class="error-message">${data.message}</div>`;
                
                // Log error
                logError('Content Details Error: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error loading content details:', error);
            const modalContent = modal.querySelector('.modal-content');
            modalContent.innerHTML = `<div class="error-message">Terjadi kesalahan saat memuat konten. Silakan coba lagi.</div>`;
            
            // Log error
            logError('Content Details Fetch Error: ' + error.message);
        });
    }
    
    function toggleBookmark(card) {
        const id = card.dataset.id;
        const source = card.dataset.source;
        const bookmarkBtn = card.querySelector('.bookmark-btn');
        
        // Get random user agent
        const randomUserAgent = userAgents[Math.floor(Math.random() * userAgents.length)];
        
        // Toggle bookmark
        fetch(`api.php?action=bookmark&id=${id}&source=${source}`, {
            method: 'POST',
            headers: {
                'X-User-Agent': randomUserAgent
            }
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                bookmarkBtn.classList.toggle('bookmarked');
                
                // Show notification
                showNotification(data.message);
            } else {
                showNotification(data.message, 'error');
                
                // Log error
                logError('Bookmark Error: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error toggling bookmark:', error);
            showNotification('Terjadi kesalahan. Silakan coba lagi.', 'error');
            
            // Log error
            logError('Bookmark Fetch Error: ' + error.message);
        });
    }
    
    function shareContent(card) {
        const id = card.dataset.id;
        const source = card.dataset.source;
        const title = card.querySelector('.content-title').textContent;
        
        // Create share URL
        const shareUrl = `${window.location.origin}${window.location.pathname}?shared=${id}&source=${source}`;
        
        // Copy to clipboard
        navigator.clipboard.writeText(shareUrl)
            .then(() => {
                showNotification('Tautan disalin ke clipboard!');
            })
            .catch(err => {
                console.error('Error copying to clipboard:', err);
                showNotification('Gagal menyalin tautan.', 'error');
                
                // Log error
                logError('Clipboard Error: ' + err.message);
            });
    }
    
    function performSearch() {
        searchQuery = searchInput.value.trim();
        currentPage = 1;
        loadContent();
    }
    
    function showNotification(message, type = 'success') {
        const notification = document.createElement('div');
        notification.className = `notification ${type}`;
        notification.textContent = message;
        
        document.body.appendChild(notification);
        
        // Animate in
        setTimeout(() => {
            notification.classList.add('show');
        }, 10);
        
        // Remove after delay
        setTimeout(() => {
            notification.classList.remove('show');
            setTimeout(() => {
                document.body.removeChild(notification);
            }, 300);
        }, 3000);
    }
    
    function logError(message) {
        // Send error to server for logging
        fetch('api.php?action=log_error', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                message: message,
                url: window.location.href,
                userAgent: navigator.userAgent,
                timestamp: new Date().toISOString()
            })
        })
        .catch(error => {
            console.error('Error logging error:', error);
        });
    }
    
    function initLazyLoading() {
        const lazyImages = document.querySelectorAll('img[loading="lazy"]');
        
        if ('IntersectionObserver' in window) {
            const imageObserver = new IntersectionObserver((entries, observer) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        const img = entry.target;
                        img.classList.add('loaded');
                        observer.unobserve(img);
                    }
                });
            });
            
            lazyImages.forEach(img => {
                imageObserver.observe(img);
            });
        } else {
            // Fallback for browsers that don't support IntersectionObserver
            lazyImages.forEach(img => {
                img.classList.add('loaded');
            });
        }
    }
    
    // Check for shared content
    const urlParams = new URLSearchParams(window.location.search);
    const sharedId = urlParams.get('shared');
    const sharedSource = urlParams.get('source');
    
    if (sharedId && sharedSource) {
        // Open shared content
        setTimeout(() => {
            openContent(sharedId, sharedSource);
        }, 1000);
    }
    
    // Add CSS for modal and notifications
    const style = document.createElement('style');
    style.textContent = `
        .content-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 1000;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .modal-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.8);
            z-index: 1;
        }
        
        .modal-container {
            position: relative;
            background-color: var(--surface-color);
            border-radius: 8px;
            width: 90%;
            max-width: 900px;
            max-height: 90vh;
            overflow: hidden;
            z-index: 2;
            display: flex;
            flex-direction: column;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.5);
        }
        
        .modal-header {
            padding: 1rem;
            border-bottom: 1px solid var(--border-color);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h3 {
            font-size: 1.2rem;
            font-weight: 600;
            color: var(--text-primary);
        }
        
        .modal-close {
            background: none;
            border: none;
            color: var(--text-secondary);
            font-size: 1.5rem;
            cursor: pointer;
            transition: color var(--transition-speed);
        }
        
        .modal-close:hover {
            color: var(--text-primary);
        }
        
        .modal-content {
            flex: 1;
            overflow-y: auto;
            padding: 1rem;
        }
        
        .video-container,
        .streaming-container {
            position: relative;
            padding-top: 56.25%;
            margin-bottom: 1rem;
        }
        
        .video-container iframe,
        .streaming-container iframe {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            border: none;
            border-radius: 4px;
        }
        
        .gallery-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }
        
        .gallery-item {
            border-radius: 4px;
            overflow: hidden;
        }
        
        .gallery-item img {
            width: 100%;
            height: 150px;
            object-fit: cover;
            display: block;
        }
        
        .gallery-item p {
            padding: 0.5rem;
            font-size: 0.9rem;
            color: var(--text-secondary);
        }
        
        .comic-container {
            margin-bottom: 1rem;
        }
        
        .comic-cover {
            width: 100%;
            max-height: 300px;
            object-fit: contain;
            display: block;
            margin-bottom: 1rem;
        }
        
        .comic-pages {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        
        .comic-page img {
            width: 100%;
            display: block;
            border-radius: 4px;
        }
        
        .content-details {
            margin-top: 1rem;
        }
        
        .content-details p {
            margin-bottom: 1rem;
            color: var(--text-secondary);
        }
        
        .notification {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background-color: var(--surface-color);
            color: var(--text-primary);
            padding: 1rem 1.5rem;
            border-radius: 4px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
            z-index: 1000;
            transform: translateY(100px);
            opacity: 0;
            transition: transform 0.3s, opacity 0.3s;
        }
        
        .notification.show {
            transform: translateY(0);
            opacity: 1;
        }
        
        .notification.success {
            border-left: 4px solid var(--success-color);
        }
        
        .notification.error {
            border-left: 4px solid var(--error-color);
        }
        
        .bookmark-btn.bookmarked svg {
            fill: var(--primary-color);
            stroke: var(--primary-color);
        }
        
        .no-content {
            text-align: center;
            padding: 3rem;
            color: var(--text-secondary);
        }
        
        .error-message {
            text-align: center;
            padding: 3rem;
            color: var(--error-color);
        }
        
        .lazy {
            opacity: 0;
            transition: opacity 0.3s;
        }
        
        .lazy.loaded {
            opacity: 1;
        }
    `;
    
    document.head.appendChild(style);
});