<?php
/*
 * Skeleton loader shown while the next page is loading.
 *
 *   <?= view('partials/skeleton', ['variant' => 'staff']) ?>
 *
 * Variants
 *   staff       Inside a staff layout, placed just before .admin-content.
 *               Replaces the page body only; sidebar and header stay.
 *   patient     Whole-screen patient shell (top bar, brand band, card).
 *
 * Not used on the staff login page: it has its own "signing in" animation,
 * and a dashboard skeleton would also flash before a failed sign-in.
 *
 * When it shows
 *   - A normal navigation (link, form submit, reload, back/forward that
 *     is not served from the back-forward cache) that takes longer than
 *     DELAY ms. Fast pages never flash it.
 *   - Staff layouts: while the sidebar's in-place page swap is fetching
 *     (.admin-content gets .is-loading).
 * It is skipped for downloads/exports, new-tab links, mailto/tel links and
 * when the page asks "leave this page?" (unsaved changes). A fail-safe
 * hides it if the page is still here after FAILSAFE ms (e.g. a download
 * the URL check could not spot).
 *
 * Add data-no-skeleton to a link or form to opt it out.
 */
$variant = ($variant ?? 'staff') === 'patient' ? 'patient' : 'staff';

$rows = static function (int $n, string $cls = 'pm-skel-row'): string {
    $out = '';
    for ($i = 0; $i < $n; $i++) {
        $out .= '<div class="' . $cls . '"><span class="pm-sk pm-sk--circle"></span><span class="pm-sk pm-sk--line" style="width:' . [38, 52, 30, 46, 41, 34][$i % 6] . '%"></span><span class="pm-sk pm-sk--line pm-sk--sm"></span><span class="pm-sk pm-sk--pill"></span></div>';
    }
    return $out;
};

$staffBody = '
    <div class="pm-skel-head">
        <div><span class="pm-sk pm-sk--title"></span><span class="pm-sk pm-sk--line pm-sk--sub"></span></div>
        <span class="pm-sk pm-sk--btn"></span>
    </div>
    <div class="pm-skel-stats">
        <div class="pm-skel-card"><span class="pm-sk pm-sk--line pm-sk--sm"></span><span class="pm-sk pm-sk--num"></span></div>
        <div class="pm-skel-card"><span class="pm-sk pm-sk--line pm-sk--sm"></span><span class="pm-sk pm-sk--num"></span></div>
        <div class="pm-skel-card"><span class="pm-sk pm-sk--line pm-sk--sm"></span><span class="pm-sk pm-sk--num"></span></div>
        <div class="pm-skel-card"><span class="pm-sk pm-sk--line pm-sk--sm"></span><span class="pm-sk pm-sk--num"></span></div>
    </div>
    <div class="pm-skel-card pm-skel-table">
        <div class="pm-skel-toolbar"><span class="pm-sk pm-sk--input"></span><span class="pm-sk pm-sk--pill"></span><span class="pm-sk pm-sk--pill"></span></div>
        ' . $rows(6) . '
    </div>';
?>
<style>
.pm-skel { display: none; }
html.pm-skel-on .pm-skel { display: block; animation: pmSkelIn .2s ease both; }
html.pm-skel-on .pm-skel ~ .admin-content { display: none !important; }

.pm-skel {
    --sk-base: var(--pm-subtle, #EEF0F3);
    --sk-shine: var(--pm-surface, #FFFFFF);
    --sk-card: var(--pm-surface, #FFFFFF);
    --sk-line: var(--pm-line, #E2E5EA);
    --sk-canvas: var(--pm-canvas, #F6F7F9);
}
html[data-theme="dark"] .pm-skel { --sk-shine: #22303a; }

/* Shimmer blocks */
.pm-sk {
    display: block; border-radius: 6px;
    background: linear-gradient(90deg, var(--sk-base) 0%, var(--sk-shine) 45%, var(--sk-base) 90%) 0 0 / 220% 100%;
    animation: pmSkelShimmer 1.25s ease-in-out infinite;
}
.pm-sk--title  { width: 220px; max-width: 60vw; height: 22px; }
.pm-sk--sub    { width: 320px; max-width: 70vw; margin-top: .55rem; }
.pm-sk--line   { height: 12px; }
.pm-sk--sm     { width: 90px; height: 10px; }
.pm-sk--num    { width: 64px; height: 26px; margin-top: .75rem; }
.pm-sk--btn    { width: 120px; height: 36px; border-radius: 8px; flex-shrink: 0; }
.pm-sk--pill   { width: 72px; height: 22px; border-radius: 999px; flex-shrink: 0; }
.pm-sk--input  { flex: 1; max-width: 320px; height: 36px; border-radius: 8px; }
.pm-sk--circle { width: 32px; height: 32px; border-radius: 50%; flex-shrink: 0; }

/* Staff body */
.pm-skel--staff { padding: 1.5rem 2rem 2rem; }
.pm-skel-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; margin-bottom: 1.25rem; }
.pm-skel-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1.25rem; }
.pm-skel-card { padding: 1.1rem 1.15rem; border: 1px solid var(--sk-line); border-radius: 12px; background: var(--sk-card); }
.pm-skel-table { padding: 0; overflow: hidden; }
.pm-skel-toolbar { display: flex; align-items: center; gap: .75rem; padding: 1rem 1.15rem; border-bottom: 1px solid var(--sk-line); }
.pm-skel-row { display: flex; align-items: center; gap: 1rem; padding: .85rem 1.15rem; border-bottom: 1px solid var(--sk-line); }
.pm-skel-row:last-child { border-bottom: 0; }
.pm-skel-row .pm-sk--line { flex: 0 1 auto; }
.pm-skel-row .pm-sk--sm { margin-left: auto; }
@media (max-width: 992px) { .pm-skel-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 768px) { .pm-skel--staff { padding: .75rem; } .pm-skel-row .pm-sk--sm { display: none; } }

/* Whole-screen shells */
.pm-skel--full { position: fixed; inset: 0; z-index: 2000; overflow: hidden; background: var(--sk-canvas); }

.pm-skel--patient { background: #f5f7fa; }
.pm-skel-ptop { display: flex; align-items: center; justify-content: space-between; height: 64px; padding: 0 max(1rem, calc((100vw - 1140px) / 2)); background: #0a2b4e; }
.pm-skel-ptop .pm-sk, .pm-skel-phero .pm-sk { --sk-base: rgba(255,255,255,.1); --sk-shine: rgba(255,255,255,.22); }
.pm-skel-ptop .pm-sk--line { width: 150px; height: 16px; }
.pm-skel-phero { padding: 2rem max(1rem, calc((100vw - 1140px) / 2)) 6rem; background: #0148ca; }
.pm-skel-phero .pm-sk--title { width: 340px; height: 28px; }
.pm-skel-phero .pm-sk--sub { width: 480px; }
.pm-skel-pcard { position: relative; max-width: 1140px; margin: -4.5rem auto 0; padding: 1.5rem; border-radius: 16px; background: #fff; box-shadow: 0 10px 30px -12px rgba(10,43,78,.25); }
@media (max-width: 1172px) { .pm-skel-pcard { margin-left: 1rem; margin-right: 1rem; } }
.pm-skel-pcard .pm-sk { --sk-base: #eef1f5; --sk-shine: #ffffff; }
.pm-skel-pcard .pm-skel-row { padding-left: 0; padding-right: 0; border-color: #e3e8ef; }
.pm-skel-fields { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; margin-bottom: 1.25rem; }
.pm-skel-fields .pm-sk { height: 44px; border-radius: 10px; }

@keyframes pmSkelShimmer { from { background-position: 100% 0; } to { background-position: -120% 0; } }
@keyframes pmSkelIn { from { opacity: 0; } to { opacity: 1; } }
@media (prefers-reduced-motion: reduce) {
    .pm-sk { animation: none; }
    html.pm-skel-on .pm-skel { animation: none; }
}
@media print { .pm-skel { display: none !important; } }
</style>

<?php if ($variant === 'staff'): ?>
    <div class="pm-skel pm-skel--staff" aria-hidden="true"><?= $staffBody ?></div>
<?php else: ?>
    <div class="pm-skel pm-skel--full pm-skel--patient" aria-hidden="true">
        <div class="pm-skel-ptop"><span class="pm-sk pm-sk--line"></span><span class="pm-sk pm-sk--pill"></span></div>
        <div class="pm-skel-phero"><span class="pm-sk pm-sk--title"></span><span class="pm-sk pm-sk--line pm-sk--sub"></span></div>
        <div class="pm-skel-pcard">
            <div class="pm-skel-fields"><span class="pm-sk"></span><span class="pm-sk"></span></div>
            <?= $rows(5) ?>
        </div>
    </div>
<?php endif; ?>
<div class="pm-sr-only" id="pmSkelStatus" role="status" aria-live="polite" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap"></div>

<script>
(function () {
    if (window.pmSkeleton) return;

    var DELAY    = 150;     // ms before it appears (fast pages never flash it)
    var FAILSAFE = 15000;   // ms: hide if the page is somehow still here
    var root     = document.documentElement;
    var status   = document.getElementById('pmSkelStatus');
    var showTimer = null, safeTimer = null;
    var skipNext  = false;  // the navigation that is starting is a download / new tab

    function on() {
        root.classList.add('pm-skel-on');
        root.setAttribute('aria-busy', 'true');
        if (status) status.textContent = 'Loading…';
    }
    function show() {
        clearTimeout(showTimer);
        showTimer = setTimeout(on, DELAY);
        clearTimeout(safeTimer);
        safeTimer = setTimeout(hide, FAILSAFE);
    }
    function hide() {
        clearTimeout(showTimer); clearTimeout(safeTimer);
        root.classList.remove('pm-skel-on');
        root.removeAttribute('aria-busy');
        if (status) status.textContent = '';
    }
    window.pmSkeleton = { show: show, hide: hide };

    // Destinations that do not replace this page.
    var DOWNLOADISH = /(\/export\b|\/download\b|[?&](export|download)=|\.(csv|xlsx?|pdf|zip)(\?|#|$))/i;
    function leavesPage(url, target, el) {
        if (el && el.closest('[data-no-skeleton]')) return false;
        if (target && target !== '_self' && target !== '_top' && target !== '_parent') return false;
        if (!/^https?:/i.test(url)) return false;          // mailto:, tel:, javascript:
        if (DOWNLOADISH.test(url)) return false;
        var here = location.href.split('#')[0];
        var to   = url.split('#')[0];
        if (to === here && url.indexOf('#') !== -1) return false;   // in-page anchor
        return true;
    }

    // Remember what started the navigation, so beforeunload can tell a
    // page change from a download.
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a) return;
        skipNext = a.hasAttribute('download') || !leavesPage(a.href, a.getAttribute('target'), a);
    }, true);
    document.addEventListener('submit', function (e) {
        var f = e.target;
        var action = f.getAttribute('action') ? f.action : location.href;
        skipNext = !leavesPage(action, f.getAttribute('target'), f);
    }, true);

    // Every real navigation passes through here (links, forms, form.submit(),
    // location changes, reload). Decide one tick later, after any "unsaved
    // changes?" prompt has had its say.
    window.addEventListener('beforeunload', function (e) {
        var skip = skipNext;
        skipNext = false;
        setTimeout(function () {
            var prompted = e.defaultPrevented || (typeof e.returnValue === 'string' && e.returnValue !== '');
            if (skip || prompted) return;
            show();
        }, 0);
    });

    // Back/forward from the cache: the old page comes back as it was.
    window.addEventListener('pageshow', function (e) { if (e.persisted) hide(); });
    window.addEventListener('pagehide', function () { clearTimeout(showTimer); });

    // Staff layouts: the sidebar swaps pages in place and marks
    // .admin-content with .is-loading while it fetches.
    function watchContent() {
        var content = document.querySelector('.admin-content');
        if (!content || !window.MutationObserver) return;
        var loading = false;
        new MutationObserver(function () {
            var now = content.classList.contains('is-loading');
            if (now === loading) return;
            loading = now;
            if (now) show(); else hide();
        }).observe(content, { attributes: true, attributeFilter: ['class'] });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watchContent);
    else watchContent();
})();
</script>
