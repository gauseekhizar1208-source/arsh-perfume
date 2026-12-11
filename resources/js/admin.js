import Chart from 'chart.js/auto';
window.Chart = Chart;

function initAdminNavigation() {
    const nav = document.querySelector('.admin-nav');
    if (!nav) return;

    const storageKey = 'arsh.admin.navigation.scroll';
    const savePosition = () => {
        if (!nav.clientHeight) return;
        try { sessionStorage.setItem(storageKey, String(nav.scrollTop)); } catch { /* Storage may be disabled. */ }
    };
    const restorePosition = () => {
        // Alpine hides the mobile drawer until it opens. Restore only once it
        // has dimensions, otherwise the browser clamps its scroll position to 0.
        if (!nav.clientHeight) return;
        try {
            const saved = Number(sessionStorage.getItem(storageKey));
            if (Number.isFinite(saved) && saved >= 0) nav.scrollTop = saved;
        } catch { /* Navigation also works without browser storage. */ }

        const active = nav.querySelector('[aria-current="page"]');
        if (active) {
            const bounds = nav.getBoundingClientRect();
            const item = active.getBoundingClientRect();
            if (item.top < bounds.top) nav.scrollTop -= bounds.top - item.top;
            else if (item.bottom > bounds.bottom) nav.scrollTop += item.bottom - bounds.bottom;
        }
        savePosition();
    };

    // Run after Alpine applies its initial drawer visibility.
    requestAnimationFrame(restorePosition);
    new ResizeObserver(restorePosition).observe(nav);
    nav.addEventListener('scroll', savePosition, { passive: true });
    nav.addEventListener('click', savePosition);
    window.addEventListener('pagehide', savePosition);
    window.addEventListener('pageshow', restorePosition);
}

function initAdminChart() {
    const canvas = document.getElementById('salesChart');
    if (!canvas) return;
    const theme = getComputedStyle(document.body);
    const accent = theme.getPropertyValue('--color-gold').trim() || '#dcb477';
    const muted = theme.getPropertyValue('--color-muted').trim() || '#b2aa9b';
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    const currency = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 2 });
    const chart = new Chart(canvas, {
        type: 'line',
        data: {
            labels: JSON.parse(canvas.dataset.labels || '[]'),
            datasets: [
                {
                    label: 'Net revenue',
                    data: JSON.parse(canvas.dataset.revenue || '[]'),
                    borderColor: accent,
                    backgroundColor: context => {
                        const { ctx, chartArea } = context.chart;
                        if (!chartArea) return 'rgba(220,180,119,0.08)';
                        const gradient = ctx.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
                        gradient.addColorStop(0, 'rgba(220,180,119,0.28)');
                        gradient.addColorStop(1, 'rgba(220,180,119,0.01)');
                        return gradient;
                    },
                    fill: true, tension: 0.35, borderWidth: 2, pointRadius: 0, pointHoverRadius: 4, pointHitRadius: 12, yAxisID: 'y',
                },
                {
                    label: 'Revenue orders',
                    data: JSON.parse(canvas.dataset.orders || '[]'),
                    borderColor: '#b9c4aa', borderDash: [4, 5], tension: 0.3, borderWidth: 1.5, pointRadius: 0, pointHoverRadius: 4, pointHitRadius: 12, yAxisID: 'y1',
                },
            ],
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            animation: reduced.matches ? false : { duration: 700 },
            interaction: { mode: 'index', intersect: false },
            font: { family: 'Montserrat, system-ui, sans-serif' },
            plugins: {
                legend: { position: 'bottom', align: 'start', labels: { color: muted, usePointStyle: true, pointStyle: 'circle', boxWidth: 6, boxHeight: 6, padding: 20, font: { family: 'Montserrat, system-ui, sans-serif', size: 9 } } },
                tooltip: { backgroundColor: '#17140f', borderColor: '#8e6d3c', borderWidth: 1, titleColor: '#f1dfc1', bodyColor: '#d7c29e', padding: 12, displayColors: true, callbacks: { label: context => `${context.dataset.label}: ${context.dataset.yAxisID === 'y' ? currency.format(context.parsed.y) : context.parsed.y}` } },
            },
            scales: {
                x: { ticks: { color: muted, maxTicksLimit: 6, maxRotation: 0, font: { size: 9 } }, grid: { display: false }, border: { color: '#50402b' } },
                y: { ticks: { color: muted, maxTicksLimit: 5, font: { size: 9 }, callback: value => currency.format(value) }, grid: { color: '#c3a26712' }, border: { display: false }, beginAtZero: true },
                y1: { position: 'right', ticks: { color: '#b9c4aa', precision: 0, maxTicksLimit: 5, font: { size: 9 } }, grid: { display: false }, border: { display: false }, beginAtZero: true },
            },
        },
    });
    reduced.addEventListener('change', () => { chart.options.animation = reduced.matches ? false : { duration: 700 }; chart.stop(); chart.update('none'); });
}
// Sidebar links swap only the page content (main area, heading, title) so the sidebar
// and its scroll position stay put. Anything unexpected falls back to a full page load.
function initAdminPartialNavigation() {
    const nav = document.querySelector('.admin-nav');
    const main = document.getElementById('admin-main');
    if (!nav || !main || !window.fetch || !window.history.pushState) return;

    let controller;
    let leaving = false; // full-page fallback in progress: keep the loader up until the browser navigates
    const fullLoad = url => { leaving = true; window.location.href = url; };

    // Arsh loader over the content area only: the sidebar stays visible and usable.
    const overlay = document.querySelector('[data-page-loader]');
    const showLoader = () => {
        if (!overlay || !window.arshLoader) return;
        overlay.style.left = `${main.closest('.admin-content')?.getBoundingClientRect().left ?? 0}px`;
        window.arshLoader.show('Loading your next page');
    };
    const hideLoader = () => {
        window.arshLoader?.hide();
        if (overlay) setTimeout(() => { overlay.style.left = ''; }, 260); // after the fade-out
    };
    const minimumLoaderTime = 350; // long enough to read as a loader, not a flicker

    async function load(url, push) {
        controller?.abort();
        const current = controller = new AbortController();
        const started = performance.now();
        main.setAttribute('aria-busy', 'true');
        main.classList.add('is-loading');
        showLoader();
        try {
            const response = await fetch(url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: current.signal });
            await new Promise(resolve => setTimeout(resolve, Math.max(0, minimumLoaderTime - (performance.now() - started))));
            if (current.signal.aborted) return;
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const nextMain = doc.getElementById('admin-main');
            const nextNav = doc.querySelector('.admin-nav');
            // login redirect, error page, or content that needs its own scripts: let the browser handle it
            if (!response.ok || !nextMain || !nextNav || nextMain.querySelector('script')) return fullLoad(response.url || url);

            main.replaceChildren(...doc.adoptNode(nextMain).childNodes);
            const heading = document.querySelector('.admin-breadcrumb h1');
            const nextHeading = doc.querySelector('.admin-breadcrumb h1');
            if (heading && nextHeading) heading.textContent = nextHeading.textContent;
            document.title = doc.title;
            const links = nav.querySelectorAll('a.admin-nav-link');
            const nextLinks = nextNav.querySelectorAll('a.admin-nav-link');
            if (links.length === nextLinks.length) links.forEach((link, i) => link.replaceWith(doc.adoptNode(nextLinks[i])));

            if (push) history.pushState({ adminPartial: true }, '', response.url || url);
            window.scrollTo(0, 0);
            main.focus({ preventScroll: true });
            initAdminChart();
        } catch (error) {
            if (error.name !== 'AbortError') fullLoad(url);
        } finally {
            if (current === controller && !leaving) { // a newer click owns the loader otherwise
                main.removeAttribute('aria-busy');
                main.classList.remove('is-loading');
                hideLoader();
            }
        }
    }

    // Registered on the nav, so it runs before the page-loader's document listener sees the click.
    nav.addEventListener('click', event => {
        const link = event.target.closest('a.admin-nav-link');
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href, window.location.href);
        if (url.origin !== window.location.origin) return;
        event.preventDefault();
        if (window.Alpine) window.Alpine.$data(document.body).nav = false; // close the mobile drawer
        load(url.href, true);
    });

    history.replaceState({ adminPartial: true }, '');
    window.addEventListener('popstate', event => { if (event.state?.adminPartial) load(window.location.href, false); });
}

function initAdmin() {
    initAdminNavigation();
    initAdminChart();
    initAdminPartialNavigation();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initAdmin, { once: true });
else initAdmin();
