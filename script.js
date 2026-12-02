// Initialize on DOM load
document.addEventListener('DOMContentLoaded', function() {
    initializeDarkMode();
    initializeTabSystem();
    initializeFormHandling();
    initializeCopyFunctions();
    initializePreviews();
    autoFocusInput();
});

// Dark Mode Toggle
function initializeDarkMode() {
    const darkModeToggle = document.getElementById('darkModeToggle');
    const htmlElement = document.documentElement;
    
    // Check for saved preference or system preference
    let savedTheme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    try { savedTheme = localStorage.getItem('theme') || savedTheme; } catch (_) { /* Storage may be disabled. */ }
    
    if (savedTheme === 'dark') {
        htmlElement.setAttribute('data-theme', 'dark');
        if (darkModeToggle) darkModeToggle.classList.add('active');
    }
    
    if (darkModeToggle) {
        darkModeToggle.addEventListener('click', function() {
            const currentTheme = htmlElement.getAttribute('data-theme');
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
            
            htmlElement.setAttribute('data-theme', newTheme);
            try { localStorage.setItem('theme', newTheme); } catch (_) { /* Keep the in-memory preference. */ }
            darkModeToggle.classList.toggle('active');
        });
    }
}

// Tab System
function initializeTabSystem() {
    const tabButtons = document.querySelectorAll('.tab-btn');
    const tabContents = document.querySelectorAll('.tab-content');

    if (tabButtons.length) tabButtons[0].parentElement.setAttribute('role', 'tablist');
    tabButtons.forEach((button, index) => {
        const panel = document.getElementById(button.dataset.tab + '-tab');
        button.id = 'tab-' + button.dataset.tab;
        button.setAttribute('role', 'tab');
        button.setAttribute('aria-selected', String(button.classList.contains('active')));
        button.tabIndex = button.classList.contains('active') ? 0 : -1;
        if (panel) {
            button.setAttribute('aria-controls', panel.id);
            panel.setAttribute('role', 'tabpanel');
            panel.setAttribute('aria-labelledby', button.id);
        }
        button.addEventListener('keydown', event => {
            let next = index;
            if (event.key === 'ArrowRight') next = (index + 1) % tabButtons.length;
            else if (event.key === 'ArrowLeft') next = (index - 1 + tabButtons.length) % tabButtons.length;
            else if (event.key === 'Home') next = 0;
            else if (event.key === 'End') next = tabButtons.length - 1;
            else return;
            event.preventDefault();
            tabButtons[next].focus();
            tabButtons[next].click();
        });
    });
    
    tabButtons.forEach(button => {
        button.addEventListener('click', function() {
            const tabName = this.getAttribute('data-tab');
            
            // Remove active class from all buttons and contents
            tabButtons.forEach(btn => {
                btn.classList.remove('active');
                btn.setAttribute('aria-selected', 'false');
                btn.tabIndex = -1;
            });
            tabContents.forEach(content => content.classList.remove('active'));
            
            // Add active class to clicked button and corresponding content
            this.classList.add('active');
            this.setAttribute('aria-selected', 'true');
            this.tabIndex = 0;
            document.getElementById(tabName + '-tab').classList.add('active');
        });
    });
}

// Form Handling
function initializeFormHandling() {
    const metaForm = document.getElementById('metaForm');
    if (metaForm) {
        metaForm.addEventListener('submit', function(e) {
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn.disabled) { e.preventDefault(); return; }
            
            // Show loading state
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Analyzing...';
            submitBtn.disabled = true;
            this.setAttribute('aria-busy', 'true');
            showToast('Analyzing the page and robots.txt. This usually takes a few seconds.');
        });
        // A browser may restore the loading state from its back/forward cache.
        window.addEventListener('pageshow', () => {
            const button = metaForm.querySelector('button[type="submit"]');
            button.disabled = false;
            button.innerHTML = '<i class="fas fa-search"></i> Analyze';
            metaForm.removeAttribute('aria-busy');
        });
    }
}

// Copy Functions
function initializeCopyFunctions() {
    const copyRawBtn = document.getElementById('copyRaw');
    if (copyRawBtn) {
        copyRawBtn.addEventListener('click', copyRawMetaData);
    }
}

function copyRawMetaData() {
    const rawMeta = document.getElementById('rawMeta');
    if (!rawMeta) return;
    
    const text = rawMeta.textContent;
    if (!navigator.clipboard) { showToast('Clipboard access is unavailable', 'error'); return; }
    navigator.clipboard.writeText(text).then(() => {
        showToast('Raw meta data copied to clipboard!', 'success');
    }).catch(() => {
        showToast('Failed to copy data', 'error');
    });
}

function copyURL() {
    const urlElement = document.querySelector('.url-text');
    if (!urlElement) return;
    
    const url = urlElement.textContent;
    if (!navigator.clipboard) { showToast('Clipboard access is unavailable', 'error'); return; }
    navigator.clipboard.writeText(url).then(() => {
        showToast('URL copied to clipboard!', 'success');
    }).catch(() => {
        showToast('Failed to copy URL', 'error');
    });
}

// Export Functions
function exportJSON() {
    const rawMeta = document.getElementById('rawMeta');
    const urlElement = document.querySelector('.url-text');
    
    if (!rawMeta || !urlElement) return;
    
    let data;
    try { data = JSON.parse(rawMeta.textContent); }
    catch (_) { showToast('The audit data could not be exported', 'error'); return; }
    const url = urlElement.textContent;
    const timestamp = new Date().toISOString();
    
    const exportData = {
        url: url,
        timestamp: timestamp,
        seoAnalysis: data
    };
    
    const jsonString = JSON.stringify(exportData, null, 2);
    const blob = new Blob([jsonString], { type: 'application/json' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `seo-analysis-${Date.now()}.json`;
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 1000);
    
    showToast('JSON file downloaded successfully!', 'success');
}

function initializePreviews() {
    const fields = [
        ['previewTitle', 'searchPreviewTitle', 'No title found'],
        ['previewDescription', 'searchPreviewDescription', 'No description found'],
        ['socialTitle', 'socialPreviewTitle', 'No social title found'],
        ['socialDescription', 'socialPreviewDescription', 'No social description found']
    ];
    const updateCounts = () => {
        const title = document.getElementById('previewTitle');
        const description = document.getElementById('previewDescription');
        const counts = document.getElementById('previewCounts');
        if (title && description && counts) counts.textContent = `${Array.from(title.value).length} title characters · ${Array.from(description.value).length} description characters`;
    };
    fields.forEach(([inputId, outputId, fallback]) => {
        const input = document.getElementById(inputId);
        const output = document.getElementById(outputId);
        if (!input || !output) return;
        input.addEventListener('input', () => {
            output.textContent = input.value || fallback;
            updateCounts();
        });
    });
    updateCounts();
    const loadImage = document.getElementById('loadSocialImage');
    const image = document.getElementById('socialImagePreview');
    const placeholder = document.getElementById('socialImagePlaceholder');
    if (loadImage && image && placeholder) {
        loadImage.addEventListener('click', () => {
            image.onload = () => { image.hidden = false; placeholder.hidden = true; };
            image.onerror = () => { image.hidden = true; placeholder.hidden = false; placeholder.textContent = 'The sharing image could not be loaded.'; };
            image.src = loadImage.dataset.imageUrl;
            loadImage.disabled = true;
            loadImage.textContent = 'Image preview requested';
        });
    }
}

// Toast Notification
function showToast(message, type = 'success') {
    const toast = document.getElementById('toast');
    if (!toast) return;
    
    toast.textContent = message;
    toast.className = '';
    
    // Set background color based on type
    const colors = {
        success: '#10b981',
        error: '#ef4444',
        warning: '#f59e0b'
    };
    
    toast.style.backgroundColor = colors[type] || colors.success;
    toast.classList.add('show');
    
    // Hide after 3 seconds
    setTimeout(() => {
        toast.classList.remove('show');
    }, 3000);
}

// Auto-focus URL input
function autoFocusInput() {
    const urlInput = document.getElementById('url');
    if (urlInput && !urlInput.value) {
        urlInput.focus();
    }
}
