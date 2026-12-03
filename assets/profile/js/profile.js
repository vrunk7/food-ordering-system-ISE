// Sidebar toggle + light/dark theme toggle (shared by admin and profile pages)
document.addEventListener('DOMContentLoaded', function () {
    var body = document.body;
    var sidebarBtn = document.getElementById('sidebar-toggle');
    var themeBtn = document.getElementById('theme-toggle');

    if (sidebarBtn) {
        sidebarBtn.addEventListener('click', function () {
            if (window.innerWidth <= 900) {
                body.classList.toggle('sidebar-open');
            } else {
                body.classList.toggle('sidebar-collapsed');
            }
        });
    }

    function applyThemeIcon() {
        if (!themeBtn) return;
        var dark = document.documentElement.getAttribute('data-theme') === 'dark';
        themeBtn.innerHTML = dark ? '<i class="fas fa-sun"></i>' : '<i class="fas fa-moon"></i>';
    }
    applyThemeIcon();

    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            var dark = document.documentElement.getAttribute('data-theme') === 'dark';
            var next = dark ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', next);
            try { localStorage.setItem('theme', next); } catch (e) {}
            applyThemeIcon();
        });
    }

    // Highlight the current page in the sidebar (admin sidebar has no PHP "active" class)
    var here = window.location.pathname;
    document.querySelectorAll('.sidebar .menu-item').forEach(function (link) {
        if (link.classList.contains('active') || link.classList.contains('menu-item--danger')) return;
        try {
            if (new URL(link.href).pathname === here) link.classList.add('active');
        } catch (e) {}
    });
});
