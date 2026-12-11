<style>
    .arsh-page-loader{position:fixed;inset:0;z-index:10000;display:grid;place-items:center;padding:24px;background:#100f0d;color:#dfc394;opacity:0;visibility:hidden;pointer-events:none;transition:opacity 240ms ease,visibility 240ms ease}
    .arsh-page-loader.is-visible{opacity:1;visibility:visible;pointer-events:auto}
    .arsh-loader-content{display:flex;flex-direction:column;align-items:center;text-align:center;gap:24px;width:min(100%,320px)}
    .arsh-page-loader .brand-lockup{display:flex;align-items:center;gap:12px}
    .arsh-page-loader .brand-symbol{width:40px;height:40px}
    .arsh-page-loader .brand-wordmark{font-family:Cormorant,Georgia,serif;font-size:48px;line-height:1;letter-spacing:.14em;color:#dfc394}
    .arsh-page-loader .brand-wordmark span{display:block;margin-top:10px;font-family:Montserrat,Arial,sans-serif;font-size:9px;letter-spacing:.2em}
    .arsh-loader-bottle{width:104px;height:144px;overflow:visible;color:#c8a56a}
    .arsh-loader-scent{animation:arsh-scent-rise 2s ease-in-out infinite;animation-play-state:paused;transform-origin:center}
    .arsh-loader-scent:nth-child(2){animation-delay:-.65s}.arsh-loader-scent:nth-child(3){animation-delay:-1.3s}
    .arsh-loader-status{margin:0;font:12px/1.6 Montserrat,Arial,sans-serif;color:#c6b79d;letter-spacing:.03em}
    .arsh-loader-track{height:2px;width:104px;overflow:hidden;background:#dfc39426}
    .arsh-loader-track:after{content:'';display:block;width:40%;height:100%;background:#dfc394;animation:arsh-loading-pass 1.4s ease-in-out infinite;animation-play-state:paused}
    .is-visible .arsh-loader-scent,.is-visible .arsh-loader-track:after{animation-play-state:running}
    @keyframes arsh-scent-rise{0%,100%{opacity:.15;transform:translateY(4px)}50%{opacity:.85;transform:translateY(-5px)}}
    @keyframes arsh-loading-pass{0%{transform:translateX(-100%)}100%{transform:translateX(350%)}}
    @media(max-width:480px){.arsh-loader-content{gap:20px}.arsh-page-loader .brand-wordmark{font-size:40px}.arsh-loader-bottle{width:88px;height:124px}}
    @media(prefers-reduced-motion:reduce){.arsh-page-loader{transition:none}.arsh-loader-scent,.arsh-loader-track:after{animation:none}.arsh-loader-track:after{width:100%;opacity:.5}}
</style>
<div class="arsh-page-loader" data-page-loader role="status" aria-live="polite" aria-hidden="true">
    <div class="arsh-loader-content">
        <x-brand-logo />
        <svg class="arsh-loader-bottle" viewBox="0 0 120 164" fill="none" aria-hidden="true">
            <g stroke="currentColor" stroke-width="1.4" stroke-linecap="round">
                <path class="arsh-loader-scent" d="M44 28c-9-10 9-13 0-23"/>
                <path class="arsh-loader-scent" d="M60 24c-9-10 9-13 0-23"/>
                <path class="arsh-loader-scent" d="M76 28c-9-10 9-13 0-23"/>
            </g>
            <rect x="43" y="38" width="34" height="14" rx="3" fill="#c8a56a"/>
            <path d="M50 52v12m20-12v12" stroke="currentColor" stroke-width="1.5"/>
            <rect x="32" y="64" width="56" height="78" rx="9" stroke="currentColor" stroke-width="1.5"/>
            <path d="M36 113q12-6 24 0t24 0v19a6 6 0 0 1-6 6H42a6 6 0 0 1-6-6Z" fill="#c8a56a" opacity=".22"/>
            <rect x="42" y="85" width="36" height="32" rx="2" fill="#100f0d" stroke="currentColor" stroke-opacity=".6"/>
            <text x="60" y="109" text-anchor="middle" fill="#dfc394" font-family="Georgia,serif" font-size="25" font-style="italic">A</text>
            <path d="M26 151h68" stroke="currentColor" stroke-opacity=".25"/>
        </svg>
        <p class="arsh-loader-status" data-loader-status>Loading Arsh</p>
        <span class="arsh-loader-track" aria-hidden="true"></span>
    </div>
</div>
<script>
(() => {
    const overlay = document.querySelector('[data-page-loader]');
    const status = overlay.querySelector('[data-loader-status]');
    let fallback;
    function hide() {
        clearTimeout(fallback);
        overlay.classList.remove('is-visible');
        overlay.setAttribute('aria-hidden', 'true');
    }
    function show(message = 'Loading Arsh') {
        clearTimeout(fallback);
        status.textContent = message;
        overlay.setAttribute('aria-hidden', 'false');
        overlay.classList.add('is-visible');
        fallback = setTimeout(hide, 8000);
    }
    window.arshLoader = { show, hide }; // reused by admin sidebar navigation (resources/js/admin.js)
    function internalUrl(value) {
        try {
            const url = new URL(value, window.location.href);
            return url.origin === window.location.origin && /^https?:$/.test(url.protocol) ? url : null;
        } catch { return null; }
    }
    document.addEventListener('click', event => {
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || link.hasAttribute('data-no-loader') || (link.target && link.target !== '_self')) return;
        const url = internalUrl(link.href);
        if (!url || /\/(export|invoice)\/?$/.test(url.pathname) || url.searchParams.has('export')) return;
        if (url.hash && url.pathname === window.location.pathname && url.search === window.location.search) return;
        if (link.getAttribute('href').startsWith('#')) return;
        queueMicrotask(() => { if (!event.defaultPrevented) show('Loading your next page'); });
    });
    document.addEventListener('submit', event => {
        const form = event.target;
        const target = event.submitter?.formTarget || form.target;
        if (form.hasAttribute('data-no-loader') || (target && target !== '_self') || form.method === 'dialog') return;
        const action = event.submitter?.hasAttribute('formaction') ? event.submitter.formAction : form.action;
        if (!internalUrl(action || window.location.href)) return;
        queueMicrotask(() => { if (!event.defaultPrevented) show('Please wait'); });
    });
    document.addEventListener('keydown', event => { if (event.key === 'Escape') hide(); });
    window.addEventListener('pageshow', event => { if (event.persisted) hide(); });
    if (document.readyState === 'loading') {
        show();
        document.addEventListener('DOMContentLoaded', hide, { once: true });
    }
})();
</script>
