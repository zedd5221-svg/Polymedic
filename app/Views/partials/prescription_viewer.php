<?php
/*
 * In-page viewer for the prescription photos a patient attached when
 * booking online. Used on the Med Tech and Radiologist worklists.
 *
 * Any element with data-rx-open opens it:
 *   data-rx-base   URL the photo number is appended to, e.g. .../prescription/12/
 *   data-rx-count  number of photos (1–3)
 *   data-rx-title  patient name
 *   data-rx-sub    accession / exam, shown under the name
 *
 * Built for reading handwriting: fit-to-screen or zoom (click / + −, drag
 * to pan), rotate (photos taken sideways), next / previous, thumbnails.
 * Keys: ← → photos · + − zoom · 0 fit · R rotate · Esc close.
 */
?>
<dialog class="rxv" id="rxViewer" aria-labelledby="rxvTitle">
    <div class="rxv-shell">
        <header class="rxv-head">
            <span class="rxv-ic" aria-hidden="true"><i class="bi bi-file-earmark-medical"></i></span>
            <div class="rxv-who">
                <h2 id="rxvTitle">Prescription</h2>
                <p id="rxvSub"></p>
            </div>
            <span class="rxv-count" id="rxvCount" aria-live="polite"></span>
            <button type="button" class="rxv-btn rxv-btn--icon" data-rxv="close" aria-label="Close (Esc)" title="Close (Esc)"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </header>

        <div class="rxv-stage" id="rxvStage">
            <button type="button" class="rxv-nav rxv-nav--prev" data-rxv="prev" aria-label="Previous photo (←)" title="Previous photo (←)"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
            <div class="rxv-canvas" id="rxvCanvas">
                <img id="rxvImg" alt="" draggable="false">
            </div>
            <div class="rxv-state" id="rxvLoading"><span class="rxv-spin" aria-hidden="true"></span>Loading photo…</div>
            <div class="rxv-state" id="rxvError" hidden><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>This photo could not be loaded.</div>
            <button type="button" class="rxv-nav rxv-nav--next" data-rxv="next" aria-label="Next photo (→)" title="Next photo (→)"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
        </div>

        <footer class="rxv-foot">
            <div class="rxv-thumbs" id="rxvThumbs" role="group" aria-label="Photos"></div>
            <div class="rxv-tools" role="group" aria-label="View">
                <button type="button" class="rxv-btn rxv-btn--icon" data-rxv="out" aria-label="Zoom out (−)" title="Zoom out (−)"><i class="bi bi-zoom-out" aria-hidden="true"></i></button>
                <button type="button" class="rxv-btn rxv-zoom" data-rxv="fit" id="rxvZoom" title="Fit to screen (0)">Fit</button>
                <button type="button" class="rxv-btn rxv-btn--icon" data-rxv="in" aria-label="Zoom in (+)" title="Zoom in (+)"><i class="bi bi-zoom-in" aria-hidden="true"></i></button>
                <span class="rxv-div" aria-hidden="true"></span>
                <button type="button" class="rxv-btn" data-rxv="rotate" title="Rotate (R)"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i><span>Rotate</span></button>
                <a class="rxv-btn" id="rxvOpen" href="#" target="_blank" rel="noopener" title="Open full size in a new tab"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span>Full size</span></a>
            </div>
        </footer>
        <p class="rxv-hint">Tip: click the photo to zoom, drag to move around. Keys: ← → · + − · R · Esc</p>
    </div>
</dialog>

<style>
.rxv {
    --rxv-ink: var(--pm-text, #10202E);
    --rxv-muted: var(--pm-text-muted, #5D6E80);
    --rxv-line: var(--pm-line, #E2E5EA);
    --rxv-surface: var(--pm-surface, #fff);
    --rxv-subtle: var(--pm-subtle, #EEF0F3);
    --rxv-accent: var(--pm-accent, #175563);
    width: min(1100px, calc(100vw - 2rem)); height: min(860px, calc(100dvh - 2rem));
    max-width: none; max-height: none; margin: auto; padding: 0;
    border: 0; border-radius: 14px; background: var(--rxv-surface); color: var(--rxv-ink);
    box-shadow: 0 24px 64px -16px rgba(8, 20, 40, .45);
}
.rxv::backdrop { background: rgba(8, 20, 30, .6); }
.rxv[open] { animation: rxvIn .18s cubic-bezier(.2, .8, .2, 1); }
@keyframes rxvIn { from { opacity: 0; transform: scale(.97); } to { opacity: 1; transform: none; } }
.rxv-shell { display: flex; flex-direction: column; height: 100%; }

.rxv-head { display: flex; align-items: center; gap: .75rem; padding: .85rem 1rem; border-bottom: 1px solid var(--rxv-line); }
.rxv-ic { display: grid; place-items: center; width: 36px; height: 36px; flex-shrink: 0; border-radius: 10px; background: var(--pm-accent-soft, #EBF2F4); color: var(--rxv-accent); font-size: 1.1rem; }
.rxv-who { min-width: 0; flex: 1; }
.rxv-who h2 { margin: 0; font-size: 1rem; font-weight: 700; color: var(--rxv-ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rxv-who p { margin: .1rem 0 0; font-size: .8rem; color: var(--rxv-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rxv-count { padding: .2rem .6rem; border-radius: 999px; background: var(--rxv-subtle); font-size: .78rem; font-weight: 600; color: var(--rxv-muted); white-space: nowrap; }

.rxv-stage { position: relative; flex: 1; min-height: 0; background: #0e1418; }
.rxv-canvas { position: absolute; inset: 0; overflow: hidden; cursor: zoom-in; touch-action: none; }
.rxv-canvas.is-zoomed { cursor: grab; }
.rxv-canvas.is-dragging { cursor: grabbing; }
.rxv-canvas img { position: absolute; left: 50%; top: 50%; max-width: none; max-height: none; user-select: none; transition: transform .18s ease; transform-origin: center center; background: #fff; box-shadow: 0 6px 24px rgba(0,0,0,.35); }
.rxv-canvas.is-dragging img { transition: none; }
.rxv-state { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; gap: .6rem; color: #cfd8de; font-size: .9rem; pointer-events: none; }
.rxv-state[hidden] { display: none; }
.rxv-spin { width: 18px; height: 18px; border: 2px solid rgba(255,255,255,.25); border-top-color: #fff; border-radius: 50%; animation: rxvSpin .7s linear infinite; }
@keyframes rxvSpin { to { transform: rotate(360deg); } }
.rxv-nav {
    position: absolute; top: 50%; z-index: 2; transform: translateY(-50%);
    display: grid; place-items: center; width: 44px; height: 44px; border: 0; border-radius: 50%;
    background: rgba(255,255,255,.92); color: #10202E; font-size: 1.2rem; cursor: pointer; box-shadow: 0 2px 10px rgba(0,0,0,.3);
}
.rxv-nav:hover { background: #fff; }
.rxv-nav[hidden] { display: none; }
.rxv-nav--prev { left: .75rem; }
.rxv-nav--next { right: .75rem; }

.rxv-foot { display: flex; align-items: center; justify-content: space-between; gap: 1rem; flex-wrap: wrap; padding: .7rem 1rem; border-top: 1px solid var(--rxv-line); }
.rxv-thumbs { display: flex; gap: .45rem; }
.rxv-thumb { width: 52px; height: 52px; padding: 0; overflow: hidden; border: 2px solid var(--rxv-line); border-radius: 8px; background: var(--rxv-subtle); cursor: pointer; }
.rxv-thumb img { width: 100%; height: 100%; object-fit: cover; }
.rxv-thumb[aria-current="true"] { border-color: var(--rxv-accent); box-shadow: 0 0 0 2px var(--pm-accent-soft, #EBF2F4); }
.rxv-tools { display: flex; align-items: center; gap: .35rem; margin-left: auto; }
.rxv-btn {
    display: inline-flex; align-items: center; gap: .4rem; height: 36px; padding: 0 .75rem;
    border: 1px solid var(--rxv-line); border-radius: 8px; background: var(--rxv-surface); color: var(--rxv-ink);
    font-size: .82rem; font-weight: 600; text-decoration: none; cursor: pointer; white-space: nowrap;
}
.rxv-btn:hover { background: var(--rxv-subtle); color: var(--rxv-ink); }
.rxv-btn--icon { width: 36px; padding: 0; justify-content: center; }
.rxv-head .rxv-btn--icon { border-color: transparent; }
.rxv-zoom { min-width: 62px; justify-content: center; font-variant-numeric: tabular-nums; }
.rxv-div { width: 1px; height: 22px; margin: 0 .2rem; background: var(--rxv-line); }
.rxv-hint { margin: 0; padding: 0 1rem .6rem; font-size: .74rem; color: var(--rxv-muted); }
.rxv :focus-visible { outline: 2px solid var(--rxv-accent); outline-offset: 2px; }
@media (max-width: 640px) {
    .rxv { width: 100vw; height: 100dvh; border-radius: 0; }
    .rxv-btn span { display: none; }
    .rxv-btn:not(.rxv-btn--icon):not(.rxv-zoom) { width: 36px; padding: 0; justify-content: center; }
    .rxv-hint { display: none; }
    .rxv-thumb { width: 44px; height: 44px; }
}
@media (prefers-reduced-motion: reduce) { .rxv[open], .rxv-canvas img { animation: none; transition: none; } }

/* Card trigger: "Prescription · 2 photos" */
.rx-chip {
    display: inline-flex; align-items: center; gap: .4rem; max-width: 100%;
    margin-top: .6rem; padding: .3rem .65rem .3rem .5rem;
    border: 1px solid var(--pm-accent-soft-line, #cfe0e4); border-radius: 999px;
    background: var(--pm-accent-soft, #EBF2F4); color: var(--pm-accent, #175563);
    font-size: .78rem; font-weight: 600; line-height: 1.2; cursor: pointer;
    transition: background-color .15s ease, border-color .15s ease;
}
.rx-chip:hover { border-color: var(--pm-accent, #175563); }
.rx-chip i { font-size: .9rem; }
.rx-chip small { font-weight: 500; opacity: .8; }
.dropdown-item.is-disabled { color: var(--pm-text-muted, #8a97a8); pointer-events: none; }
.dropdown-item.is-disabled small { margin-left: .25rem; font-size: .75rem; }
</style>

<script>
(function () {
    var dlg = document.getElementById('rxViewer');
    if (!dlg) return;
    var $ = function (id) { return document.getElementById(id); };
    var img = $('rxvImg'), canvas = $('rxvCanvas'), stage = $('rxvStage');
    var ZOOMS = [1, 1.5, 2, 3, 4];
    var st = { base: '', count: 0, i: 0, rot: 0, zoom: 0, x: 0, y: 0, fit: 1 };

    function url(i) { return st.base + (i + 1); }

    // Scale that fits the (rotated) photo inside the stage.
    function fitScale() {
        var w = img.naturalWidth || 1, h = img.naturalHeight || 1;
        if (st.rot % 180) { var t = w; w = h; h = t; }
        var sw = stage.clientWidth - 24, sh = stage.clientHeight - 24;
        return Math.min(sw / w, sh / h, 1.5);
    }
    function apply() {
        st.fit = fitScale();
        var scale = st.fit * ZOOMS[st.zoom];
        img.style.width = img.naturalWidth + 'px';
        img.style.transform = 'translate(-50%, -50%) translate(' + st.x + 'px,' + st.y + 'px) rotate(' + st.rot + 'deg) scale(' + scale + ')';
        canvas.classList.toggle('is-zoomed', st.zoom > 0);
        $('rxvZoom').textContent = st.zoom === 0 ? 'Fit' : Math.round(scale * 100) + '%';
    }
    function reset() { st.zoom = 0; st.x = 0; st.y = 0; }

    function show(i) {
        st.i = (i + st.count) % st.count;
        st.rot = 0; reset();
        $('rxvLoading').hidden = false; $('rxvError').hidden = true;
        img.style.visibility = 'hidden';
        img.alt = 'Prescription photo ' + (st.i + 1) + ' of ' + st.count;
        img.src = url(st.i);
        $('rxvOpen').href = url(st.i);
        $('rxvCount').textContent = st.count > 1 ? 'Photo ' + (st.i + 1) + ' of ' + st.count : '1 photo';
        dlg.querySelectorAll('[data-rxv="prev"], [data-rxv="next"]').forEach(function (b) { b.hidden = st.count < 2; });
        $('rxvThumbs').querySelectorAll('.rxv-thumb').forEach(function (t, k) { t.setAttribute('aria-current', k === st.i ? 'true' : 'false'); });
    }
    img.addEventListener('load', function () { $('rxvLoading').hidden = true; img.style.visibility = ''; apply(); });
    img.addEventListener('error', function () { $('rxvLoading').hidden = true; $('rxvError').hidden = false; });

    function open(btn) {
        st.base  = btn.getAttribute('data-rx-base');
        st.count = Math.max(1, parseInt(btn.getAttribute('data-rx-count'), 10) || 1);
        $('rxvTitle').textContent = btn.getAttribute('data-rx-title') || 'Prescription';
        $('rxvSub').textContent = 'Prescription' + (btn.getAttribute('data-rx-sub') ? ' · ' + btn.getAttribute('data-rx-sub') : '');
        var thumbs = '';
        if (st.count > 1) {
            for (var k = 0; k < st.count; k++) {
                thumbs += '<button type="button" class="rxv-thumb" data-rxv-thumb="' + k + '" aria-label="Photo ' + (k + 1) + '"><img src="' + url(k) + '" alt="" loading="lazy"></button>';
            }
        }
        $('rxvThumbs').innerHTML = thumbs;
        dlg._opener = btn;
        if (typeof dlg.showModal === 'function') dlg.showModal(); else dlg.setAttribute('open', '');
        show(0);
    }
    function close() {
        if (dlg.open) { if (typeof dlg.close === 'function') dlg.close(); else dlg.removeAttribute('open'); }
    }
    dlg.addEventListener('close', function () {
        img.removeAttribute('src');
        if (dlg._opener && document.contains(dlg._opener)) dlg._opener.focus();
    });

    function zoomBy(step) { st.zoom = Math.max(0, Math.min(ZOOMS.length - 1, st.zoom + step)); if (st.zoom === 0) { st.x = 0; st.y = 0; } apply(); }

    // Openers live in the swapped page content, so listen on the document once.
    if (!window.__rxViewerBound) {
        window.__rxViewerBound = true;
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-rx-open]');
            if (!btn) return;
            e.preventDefault();
            var v = document.getElementById('rxViewer');
            if (v && v._rxOpen) v._rxOpen(btn);
        });
    }
    dlg._rxOpen = open;

    dlg.addEventListener('click', function (e) {
        if (e.target === dlg) { close(); return; }          // backdrop
        var t = e.target.closest('[data-rxv], [data-rxv-thumb]');
        if (!t) return;
        if (t.hasAttribute('data-rxv-thumb')) { show(parseInt(t.getAttribute('data-rxv-thumb'), 10)); return; }
        switch (t.getAttribute('data-rxv')) {
            case 'close':  close(); break;
            case 'prev':   show(st.i - 1); break;
            case 'next':   show(st.i + 1); break;
            case 'in':     zoomBy(1); break;
            case 'out':    zoomBy(-1); break;
            case 'fit':    reset(); apply(); break;
            case 'rotate': st.rot = (st.rot + 90) % 360; reset(); apply(); break;
        }
    });

    dlg.addEventListener('keydown', function (e) {
        if (e.target.closest('input, textarea')) return;
        var k = e.key;
        if (k === 'ArrowRight' && st.count > 1) { show(st.i + 1); }
        else if (k === 'ArrowLeft' && st.count > 1) { show(st.i - 1); }
        else if (k === '+' || k === '=') { zoomBy(1); }
        else if (k === '-' || k === '_') { zoomBy(-1); }
        else if (k === '0') { reset(); apply(); }
        else if (k === 'r' || k === 'R') { st.rot = (st.rot + 90) % 360; reset(); apply(); }
        else return;
        e.preventDefault();
    });

    // Click to zoom in at 2×; drag to pan when zoomed; wheel zooms.
    var drag = null, moved = false;
    canvas.addEventListener('pointerdown', function (e) {
        if (st.zoom === 0 || e.button !== 0) return;
        drag = { x: e.clientX - st.x, y: e.clientY - st.y }; moved = false;
        canvas.setPointerCapture(e.pointerId); canvas.classList.add('is-dragging');
    });
    canvas.addEventListener('pointermove', function (e) {
        if (!drag) return;
        st.x = e.clientX - drag.x; st.y = e.clientY - drag.y; moved = true; apply();
    });
    canvas.addEventListener('pointerup', function () { drag = null; canvas.classList.remove('is-dragging'); });
    canvas.addEventListener('click', function () {
        if (moved) { moved = false; return; }
        if (st.zoom === 0) { st.zoom = 2; apply(); } else { reset(); apply(); }
    });
    canvas.addEventListener('wheel', function (e) { e.preventDefault(); zoomBy(e.deltaY < 0 ? 1 : -1); }, { passive: false });
    window.addEventListener('resize', function () { if (dlg.open && img.naturalWidth) apply(); });
})();
</script>
