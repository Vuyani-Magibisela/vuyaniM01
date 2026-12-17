// Keep the original page-specific colours and controls in sync with public-theme.js.
document.addEventListener("DOMContentLoaded", () => {
    const themeToggle = document.getElementById('theme-toggle');
    if (!themeToggle) return;

    function refreshTheme() {
        const dark = document.documentElement.dataset.theme === 'dark';
        themeToggle.textContent = dark ? "🌙" : "🌞";
        document.querySelector('.dark-mode-btn')?.classList.toggle('active', dark);
        document.querySelector('.light-mode-btn')?.classList.toggle('active', !dark);
        updateElementColors();
    }

    document.addEventListener('portfolio-theme', refreshTheme);
    refreshTheme();

    function updateElementColors() {
        // Update the colors of various elements based on theme
        const isDark = document.body.classList.contains('dark-mode');
        
        // Update desktop navigation links
        const desktopNavLinks = document.querySelectorAll('.desktop-navigation a:not(.active)');
        desktopNavLinks.forEach(link => {
            if (!link.classList.contains('light-mode')) {
                link.style.color = isDark ? "#f9f9f9" : "#000000";
            }
        });
        
        // Update text elements
        const textElements = document.querySelectorAll('.service-description, .about-text, .connect-intro, .social-description, .role-description, .expertise-content p');
        textElements.forEach(el => {
            el.style.color = isDark ? "#ccc" : "#666";
        });
        
        // Update card elements
        const cardElements = document.querySelectorAll('.social-link, .client-card, .expertise-card');
        cardElements.forEach(card => {
            if (isDark) {
                card.style.backgroundColor = card.classList.contains('expertise-card') ? "#3a3a3a" : "#444";
                card.style.borderColor = "#555";
                card.style.color = "#f9f9f9";
            } else {
                card.style.backgroundColor = card.classList.contains('expertise-card') ? "#fff" : "";
                card.style.borderColor = "#ddd";
                card.style.color = "#333";
            }
        });
        
        // Update tag elements
        const tagElements = document.querySelectorAll('.expertise-tag');
        tagElements.forEach(tag => {
            tag.style.backgroundColor = isDark ? "#444" : "#f5f5f5";
            tag.style.color = isDark ? "#ddd" : "#555";
        });
    }
});
