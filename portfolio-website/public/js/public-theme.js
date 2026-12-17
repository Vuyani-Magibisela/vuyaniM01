// Apply the public theme before first paint. Both header designs use the same
// preference as the existing login and admin pages.
(() => {
    const root = document.documentElement;
    const system = window.matchMedia('(prefers-color-scheme: dark)');
    const themeColor = document.querySelector('meta[name="theme-color"]');

    function readPreference() {
        let saved;
        try {
            saved = localStorage.getItem('theme');
        } catch { /* The browser may only allow cookies. */ }
        saved ||= document.cookie.match(/(?:^|; *)theme=(dark|light)(?:;|$)/)?.[1];
        return saved === 'light' || saved === 'dark' ? saved : 'system';
    }

    let preference = readPreference();

    function apply() {
        const dark = preference === 'system' ? system.matches : preference === 'dark';
        root.dataset.theme = dark ? 'dark' : 'light';
        root.dataset.preference = preference;
        root.classList.toggle('dark-mode', dark);
        document.body?.classList.toggle('dark-mode', dark);
        if (themeColor) themeColor.content = dark ? '#090a0f' : '#f7f9fc';
        const picker = document.getElementById('theme');
        if (picker) picker.value = preference;
        document.dispatchEvent(new Event('portfolio-theme'));
    }

    function select(value) {
        preference = value;
        apply();
        try {
            if (value === 'system') localStorage.removeItem('theme');
            else localStorage.setItem('theme', value);
        } catch { /* Keep in-memory changes when storage is unavailable. */ }
        document.cookie = 'theme=' + value + '; Max-Age=' + (value === 'system' ? 0 : 31536000) + '; Path=/; SameSite=Lax';
    }

    apply();
    system.addEventListener('change', () => {
        if (preference === 'system') apply();
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            preference = readPreference();
            apply();
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        apply();
        document.getElementById('theme')?.addEventListener('change', event => select(event.target.value));
        document.getElementById('theme-toggle')?.addEventListener('click', event => {
            event.preventDefault();
            select(root.dataset.theme === 'dark' ? 'light' : 'dark');
        });
        for (const mode of ['light', 'dark']) {
            document.querySelector('.' + mode + '-mode-btn')?.addEventListener('click', event => {
                event.preventDefault();
                select(mode);
            });
        }
    });
})();
