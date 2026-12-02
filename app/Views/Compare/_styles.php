<style>
/* Result comparison pages. Colours come from pm-theme.css tokens,
   so light and dark themes follow automatically. */
.cmp {
    --cmp-hi:      var(--pm-danger);
    --cmp-lo:      #175CD3;
    --cmp-hi-bg:   var(--pm-tint-red);
    --cmp-lo-bg:   var(--pm-tint-blue);
    max-width: 1180px;
    margin: 0 auto;
    padding: 4px 0 40px;
    font-family: var(--pm-font);
    color: var(--pm-text);
    display: grid;
    gap: 16px;
}
:root[data-theme="dark"] .cmp { --cmp-lo: #84ADFF; --cmp-hi-bg: rgba(249,112,102,.12); --cmp-lo-bg: rgba(132,173,255,.12); }
@media (prefers-color-scheme: dark) {
    :root:not([data-theme="light"]) .cmp { --cmp-lo: #84ADFF; --cmp-hi-bg: rgba(249,112,102,.12); --cmp-lo-bg: rgba(132,173,255,.12); }
}

.cmp-back {
    display: inline-flex; align-items: center; gap: 6px;
    font-size: 13px; color: var(--pm-text-muted); text-decoration: none; width: fit-content;
}
.cmp-back:hover { color: var(--pm-accent); }

.cmp-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px 24px; }
.cmp-title { font-size: 22px; font-weight: 600; margin: 0; letter-spacing: -0.01em; }
.cmp-who { display: flex; align-items: center; gap: 14px; min-width: 0; }
.cmp-avatar {
    flex: none; display: grid; place-items: center; width: 48px; height: 48px; border-radius: 50%;
    background: var(--pm-accent-soft); color: var(--pm-accent-text); font-size: 19px; font-weight: 600;
}
.cmp-chips { display: flex; flex-wrap: wrap; gap: 6px; margin: 6px 0 0; }
.cmp-chip {
    display: inline-flex; align-items: center; gap: 5px; padding: 2px 9px; font-size: 12.5px;
    color: var(--pm-text-soft); background: var(--pm-subtle); border: 1px solid var(--pm-line); border-radius: 999px;
}
.cmp-chip--accent { color: var(--pm-accent-text); background: var(--pm-accent-soft); border-color: var(--pm-accent-line); font-weight: 500; }
.cmp-chip--warn { color: var(--pm-warning); background: var(--pm-tint-amber); border-color: transparent; font-weight: 500; }
.cmp-warn-text { color: var(--pm-warning); }
.cmp-small { font-size: 12px; }
.cmp-sub { margin: 4px 0 0; font-size: 13.5px; color: var(--pm-text-muted); max-width: 62ch; }
.cmp-mono { font-family: var(--pm-mono); font-size: 12px; }
.cmp-muted { color: var(--pm-text-muted); }

.cmp-tabs { display: inline-flex; padding: 3px; gap: 2px; background: var(--pm-subtle); border: 1px solid var(--pm-line); border-radius: var(--pm-radius); }
.cmp-tab {
    display: inline-flex; align-items: center; gap: 6px; padding: 6px 14px;
    font-size: 13px; font-weight: 500; color: var(--pm-text-soft); text-decoration: none;
    border-radius: var(--pm-radius-sm); transition: background-color .15s ease, color .15s ease;
}
.cmp-tab:hover { color: var(--pm-text); }
.cmp-tab.is-active { background: var(--pm-surface); color: var(--pm-accent-text); box-shadow: 0 1px 2px rgba(16,24,40,.08); }

.cmp-card { background: var(--pm-surface); border: 1px solid var(--pm-line); border-radius: var(--pm-radius); min-width: 0; }
.cmp-card-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--pm-line); }
.cmp-card-head h2 { font-size: 15px; font-weight: 600; margin: 0; }
.cmp-card-sub { margin: 3px 0 0; font-size: 12.5px; color: var(--pm-text-muted); }
.cmp-quick { display: flex; gap: 14px; flex: none; }
.cmp-hint { font-size: 12.5px; color: var(--pm-text-muted); }
.cmp-note { margin: 0; padding: 18px 16px; font-size: 13.5px; color: var(--pm-text-muted); }
.cmp-foot-note { margin: 0; padding: 10px 16px 14px; font-size: 12px; color: var(--pm-text-muted); border-top: 1px solid var(--pm-line); }

.cmp-btn {
    display: inline-flex; align-items: center; gap: 6px; padding: 7px 12px;
    font-size: 13px; font-weight: 500; color: var(--pm-text); text-decoration: none; white-space: nowrap;
    background: var(--pm-surface); border: 1px solid var(--pm-line-strong); border-radius: var(--pm-radius-sm);
    cursor: pointer; transition: background-color .15s ease, border-color .15s ease;
}
.cmp-btn:hover { background: var(--pm-subtle); color: var(--pm-text); }
.cmp-btn--primary { background: var(--pm-accent); border-color: var(--pm-accent); color: #fff; }
.cmp-btn--primary:hover { background: var(--pm-accent-hover); color: #fff; }

/* ---------- patient list ---------- */
.cmp-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; border-bottom: 1px solid var(--pm-line); }
.cmp-search { position: relative; flex: 1; max-width: 340px; margin: 0; }
.cmp-search i { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: var(--pm-text-muted); font-size: 13px; }
.cmp-search input {
    width: 100%; padding: 7px 10px 7px 30px; font: inherit; font-size: 13.5px; color: var(--pm-text);
    background: var(--pm-surface); border: 1px solid var(--pm-line-strong); border-radius: var(--pm-radius-sm);
}
.cmp-search input:focus { outline: 2px solid var(--pm-accent-line); outline-offset: 0; border-color: var(--pm-accent); }
.cmp-count { font-size: 12.5px; color: var(--pm-text-muted); white-space: nowrap; }

.cmp-table-wrap { overflow-x: auto; }
.cmp-table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
.cmp-table th, .cmp-table td { padding: 10px 16px; text-align: left; border-bottom: 1px solid var(--pm-line); vertical-align: top; }
.cmp-table thead th { background: var(--pm-table-head); font-size: 11.5px; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--pm-text-muted); }
.cmp-table tbody tr:last-child > * { border-bottom: 0; }
.cmp-table tbody tr:hover > * { background: var(--pm-table-hover); }
.cmp-table tr[hidden] { display: none !important; }
.cmp-c-action { text-align: right !important; width: 1%; }
#cmpPatients tbody tr { cursor: pointer; }
.cmp-patient { display: grid; gap: 2px; }
.cmp-patient > span { font-size: 12.5px; color: var(--pm-text-muted); }
.cmp-pill { display: inline-block; min-width: 24px; padding: 1px 8px; font-size: 12px; font-weight: 600; text-align: center; border-radius: 999px; background: var(--pm-accent-soft); color: var(--pm-accent-text); }

/* ---------- comparison status ---------- */
.cmp {
    --cmp-ready: #B54708;   --cmp-ready-bg: var(--pm-tint-amber);
    --cmp-saved: #175CD3;   --cmp-saved-bg: var(--pm-tint-blue);
    --cmp-done:  #067647;   --cmp-done-bg:  var(--pm-tint-green);
    --cmp-wait:  #475467;   --cmp-wait-bg:  rgba(102, 112, 133, .12);
}
:root[data-theme="dark"] .cmp { --cmp-ready: #FDB022; --cmp-saved: #84ADFF; --cmp-done: #47CD89; --cmp-wait: #98A2B3; --cmp-wait-bg: rgba(152, 162, 179, .14); }
@media (prefers-color-scheme: dark) {
    :root:not([data-theme="light"]) .cmp { --cmp-ready: #FDB022; --cmp-saved: #84ADFF; --cmp-done: #47CD89; --cmp-wait: #98A2B3; --cmp-wait-bg: rgba(152, 162, 179, .14); }
}
.cmp-status {
    display: inline-flex; align-items: center; gap: 6px; padding: 2px 10px 2px 8px; white-space: nowrap;
    font-size: 12.5px; font-weight: 600; border-radius: 999px;
}
.cmp-status--ready    { color: var(--cmp-ready); background: var(--cmp-ready-bg); }
.cmp-status--saved    { color: var(--cmp-saved); background: var(--cmp-saved-bg); }
.cmp-status--released { color: var(--cmp-done);  background: var(--cmp-done-bg); }
.cmp-status--pending  { color: var(--cmp-wait);  background: var(--cmp-wait-bg); }
.cmp-status-note { display: block; margin-top: 3px; font-size: 12px; color: var(--pm-text-muted); }
.cmp-dot { width: 7px; height: 7px; flex: none; border-radius: 50%; background: currentColor; }
.cmp-dot--ready    { background: var(--cmp-ready); }
.cmp-dot--saved    { background: var(--cmp-saved); }
.cmp-dot--released { background: var(--cmp-done); }
.cmp-dot--pending  { background: var(--cmp-wait); }

.cmp-filters { display: flex; flex-wrap: wrap; gap: 6px; padding: 12px 16px 0; }
.cmp-filter {
    display: inline-flex; align-items: center; gap: 7px; padding: 6px 12px;
    font: inherit; font-size: 13px; font-weight: 500; color: var(--pm-text-soft);
    background: var(--pm-surface); border: 1px solid var(--pm-line-strong); border-radius: 999px; cursor: pointer;
    transition: border-color .15s ease, background-color .15s ease;
}
.cmp-filter:hover { color: var(--pm-text); }
.cmp-filter.is-active { color: var(--pm-accent-text); background: var(--pm-accent-soft); border-color: var(--pm-accent); }
.cmp-filter:focus-visible { outline: 2px solid var(--pm-accent); outline-offset: 2px; }
.cmp-filter-count {
    min-width: 20px; padding: 0 6px; font-size: 11.5px; font-weight: 600; text-align: center;
    color: var(--pm-text-muted); background: var(--pm-subtle); border-radius: 999px;
}
.cmp-filter.is-active .cmp-filter-count { color: var(--pm-accent-text); background: var(--pm-surface); }

.cmp-empty { padding: 40px 16px; text-align: center; color: var(--pm-text-muted); font-size: 13.5px; }
.cmp-empty i { font-size: 26px; display: block; margin-bottom: 8px; }
.cmp-empty p { margin: 0 0 4px; }
.cmp-empty strong { color: var(--pm-text); }
.cmp-empty--inline { padding: 20px 16px; }

/* ---------- record picker ---------- */
.cmp-picks { list-style: none; margin: 0; padding: 12px 16px 0; display: flex; flex-wrap: wrap; gap: 8px; }
.cmp-pick {
    position: relative; display: flex; gap: 10px; align-items: flex-start; padding: 8px 14px 8px 10px; margin: 0; height: 100%; min-width: 170px;
    border: 1px solid var(--pm-line); border-radius: var(--pm-radius-sm); cursor: pointer; user-select: none;
    transition: border-color .15s ease, background-color .15s ease;
}
.cmp-pick:hover { border-color: var(--pm-accent-line); }
.cmp-pick.is-on { border-color: var(--pm-accent); background: var(--pm-accent-soft); }
.cmp-pick.is-full { cursor: not-allowed; opacity: .55; }
.cmp-pick.is-full:hover { border-color: var(--pm-line); }
/* The real checkbox stays for keyboard and screen readers; the icon shows its state. */
.cmp-pick input { position: absolute; opacity: 0; width: 1px; height: 1px; }
.cmp-pick:has(input:focus-visible) { outline: 2px solid var(--pm-accent); outline-offset: 2px; }
.cmp-pick-icon { flex: none; margin-top: 1px; font-size: 17px; color: var(--pm-text-muted); }
.cmp-pick.is-on .cmp-pick-icon { color: var(--pm-accent); }
.cmp-pick-body { display: grid; gap: 1px; min-width: 0; font-size: 13.5px; }
.cmp-pick-meta { font-size: 12px; color: var(--pm-text-muted); overflow-wrap: anywhere; }
.cmp-pick-services { display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; }
.cmp-picker-foot { display: flex; align-items: center; justify-content: flex-end; gap: 12px; padding: 8px 16px 12px; }
#cmpPicker.is-loading .cmp-picks { opacity: .6; pointer-events: none; }

/* ---------- lab summary tiles (also the table filter) ---------- */
.cmp-summary { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 8px; padding: 14px 16px; border-bottom: 1px solid var(--pm-line); }
.cmp-tile {
    display: grid; gap: 2px; padding: 10px 12px; text-align: left; font: inherit; color: var(--pm-text);
    background: var(--pm-surface); border: 1px solid var(--pm-line); border-radius: var(--pm-radius-sm);
    cursor: pointer; transition: border-color .15s ease, background-color .15s ease;
}
.cmp-tile:hover:not(:disabled) { border-color: var(--pm-line-strong); }
.cmp-tile:disabled { cursor: default; opacity: .55; }
.cmp-tile-num { font-size: 22px; font-weight: 600; line-height: 1.1; font-variant-numeric: tabular-nums; }
.cmp-tile-label { font-size: 12px; color: var(--pm-text-muted); }
.cmp-tile--out .cmp-tile-num, .cmp-tile--worse .cmp-tile-num { color: var(--cmp-hi); }
.cmp-tile--better .cmp-tile-num { color: var(--pm-success); }
.cmp-tile.is-active { border-color: var(--pm-accent); background: var(--pm-accent-soft); box-shadow: inset 0 0 0 1px var(--pm-accent); }
.cmp-tile:focus-visible { outline: 2px solid var(--pm-accent); outline-offset: 2px; }

/* ---------- lab matrix ---------- */
.cmp-matrix th, .cmp-matrix td { white-space: nowrap; }
.cmp-matrix .cmp-c-test { position: sticky; left: 0; z-index: 1; background: var(--pm-surface); font-weight: 500; white-space: normal; min-width: 160px; }
.cmp-matrix thead .cmp-c-test { background: var(--pm-table-head); }
.cmp-matrix tbody tr:hover .cmp-c-test { background: var(--pm-table-hover); }
.cmp-matrix thead th { text-transform: none; letter-spacing: 0; font-size: 12.5px; }
.cmp-matrix td.cmp-c-now, .cmp-matrix th.cmp-c-now { background: var(--pm-accent-soft); }
.cmp-col-label { display: block; font-size: 11px; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; color: var(--pm-text-muted); }
.cmp-col-date { display: block; color: var(--pm-text); font-weight: 600; }
.cmp-col-status { display: inline-block; margin-top: 2px; font-size: 11px; font-weight: 500; color: var(--pm-warning); }
.cmp-range { display: block; margin-top: 1px; color: var(--pm-text-muted); font-size: 12px; font-weight: 400; }
.cmp-th-sub { display: block; font-size: 11px; font-weight: 400; color: var(--pm-text-muted); }
.cmp-matrix tbody td, .cmp-matrix tbody th { vertical-align: middle; }
.cmp-matrix td.cmp-c-now .cmp-val { font-size: 15px; }
.cmp-matrix .cmp-c-change { border-right: 1px solid var(--pm-line); }
.cmp-chg {
    display: inline-flex; align-items: center; gap: 3px; padding: 1px 8px 1px 4px; font-size: 12.5px; font-weight: 600;
    font-variant-numeric: tabular-nums; color: var(--pm-text-soft); background: var(--pm-subtle); border-radius: 999px;
}
.cmp-chg .bi { font-size: 15px; line-height: 1; }
.cmp-chg-pct { font-weight: 400; opacity: .8; margin-left: 2px; }
.cmp-chg--better { color: var(--pm-success); background: var(--pm-tint-green); }
.cmp-chg--worse { color: var(--cmp-hi); background: var(--cmp-hi-bg); }
.cmp-chg--same { font-weight: 500; color: var(--pm-text-muted); padding-left: 6px; }
.cmp-chg-word { display: block; margin-top: 3px; font-size: 11.5px; font-weight: 500; }
.cmp-chg-word--better { color: var(--pm-success); }
.cmp-chg-word--worse { color: var(--cmp-hi); }
.cmp-legend { display: flex; flex-wrap: wrap; gap: 6px 18px; padding: 12px 16px 14px; font-size: 12px; color: var(--pm-text-muted); border-top: 1px solid var(--pm-line); }
.cmp-legend > span { display: inline-flex; align-items: center; gap: 6px; }
.cmp-legend .cmp-flag { margin-left: 0; }
.cmp-legend .cmp-chg { padding: 0 6px; font-size: 10px; }
.cmp-legend-note { flex-basis: 100%; }
.cmp-val { font-variant-numeric: tabular-nums; font-weight: 500; }
.cmp-val--high, .cmp-val--critical { color: var(--cmp-hi); font-weight: 600; }
.cmp-val--low { color: var(--cmp-lo); font-weight: 600; }
.cmp-flag { display: inline-block; margin-left: 6px; padding: 0 6px; font-size: 11px; font-weight: 700; border-radius: 4px; vertical-align: 1px; }
.cmp-flag--high, .cmp-flag--critical { background: var(--cmp-hi-bg); color: var(--cmp-hi); }
.cmp-flag--low { background: var(--cmp-lo-bg); color: var(--cmp-lo); }
.cmp-delta { display: block; margin-top: 2px; font-size: 11.5px; color: var(--pm-text-muted); font-variant-numeric: tabular-nums; }
.cmp-delta--better { color: var(--pm-success, #15803D); }
.cmp-delta--worse { color: var(--cmp-hi); }
.cmp-delta-word { margin-left: 4px; }
.cmp-own { display: block; margin-top: 2px; font-size: 11px; color: var(--pm-text-muted); }
.cmp-own--warn { color: var(--pm-warning, #B45309); }

/* ---------- x-ray side by side ---------- */
.cmp-hero { overflow: hidden; border-color: var(--pm-line-strong); box-shadow: 0 1px 3px rgba(16,24,40,.06); }
.cmp-verdict { display: flex; align-items: center; gap: 14px; padding: 14px 18px; border-bottom: 1px solid var(--pm-line); background: var(--pm-subtle); }
.cmp-verdict > .bi { flex: none; display: grid; place-items: center; width: 40px; height: 40px; font-size: 20px; border-radius: 50%; background: var(--pm-surface); color: var(--pm-text-muted); }
.cmp-verdict > div { display: grid; gap: 2px; min-width: 0; flex: 1; }
.cmp-verdict strong { font-size: 17px; font-weight: 600; }
.cmp-verdict span { font-size: 13px; color: var(--pm-text-soft); overflow-wrap: anywhere; }
.cmp-verdict-note { flex: none; align-self: flex-start; font-size: 11px !important; color: var(--pm-text-muted) !important; }
.cmp-verdict--worse  { background: var(--cmp-hi-bg); }
.cmp-verdict--worse  > .bi, .cmp-verdict--worse strong { color: var(--cmp-hi); }
.cmp-verdict--better { background: var(--pm-tint-green); }
.cmp-verdict--better > .bi, .cmp-verdict--better strong { color: var(--pm-success); }
.cmp-verdict--same   { background: var(--pm-tint-blue); }
.cmp-verdict--same   > .bi, .cmp-verdict--same strong { color: var(--cmp-lo); }
.cmp-verdict--open   > .bi { color: var(--pm-accent); }

.cmp-sbs { display: grid; grid-template-columns: 1fr 1fr; }
.cmp-sbs.is-single { grid-template-columns: minmax(0, 560px); justify-content: center; }
.cmp-pane { display: flex; flex-direction: column; min-width: 0; padding: 14px 16px 16px; }
.cmp-pane + .cmp-pane { border-left: 1px solid var(--pm-line); }
.cmp-pane.is-now { background: linear-gradient(var(--pm-accent-soft), transparent 120px); }
.cmp-pane-head { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; min-height: 30px; margin-bottom: 4px; }
.cmp-pane-head strong { font-size: 15px; }
.cmp-pane-tag {
    padding: 2px 8px; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase;
    color: #fff; background: var(--pm-accent); border-radius: 4px;
}
.cmp-pane-tag--then { color: var(--pm-text-soft); background: var(--pm-subtle); border: 1px solid var(--pm-line-strong); }
.cmp-pane-meta { font-size: 12.5px; color: var(--pm-text-muted); }
.cmp-pane-meta--row { display: block; margin-bottom: 8px; }
.cmp-pane.is-now .cmp-pane-head { margin-bottom: 8px; }
.cmp-prior-tabs { display: inline-flex; flex-wrap: wrap; gap: 4px; }
.cmp-prior-tab {
    padding: 3px 10px; font: inherit; font-size: 13px; font-weight: 500; color: var(--pm-text-soft);
    background: var(--pm-surface); border: 1px solid var(--pm-line-strong); border-radius: 999px; cursor: pointer;
}
.cmp-prior-tab:hover { color: var(--pm-text); }
.cmp-prior-tab.is-active { color: var(--pm-accent-text); background: var(--pm-accent-soft); border-color: var(--pm-accent); font-weight: 600; }
.cmp-prior[hidden] { display: none; }

.cmp-big-wrap { display: grid; gap: 8px; }
.cmp-big {
    position: relative; display: block; width: 100%; aspect-ratio: 4 / 3; padding: 0; overflow: hidden;
    background: #000; border: 0; border-radius: var(--pm-radius-sm); cursor: zoom-in;
}
.cmp-big img { width: 100%; height: 100%; object-fit: contain; }
.cmp-big-zoom {
    position: absolute; right: 8px; bottom: 8px; display: grid; place-items: center; width: 32px; height: 32px;
    color: #fff; background: rgba(0,0,0,.55); border-radius: 50%; opacity: .8; transition: opacity .15s ease;
}
.cmp-big:hover .cmp-big-zoom { opacity: 1; }
.cmp-big--none { place-items: center; aspect-ratio: 4 / 3; gap: 6px; align-content: center; color: var(--pm-text-muted); font-size: 13px; background: var(--pm-subtle); border: 1px dashed var(--pm-line-strong); border-radius: var(--pm-radius-sm); }
.cmp-big--none .bi { font-size: 26px; }
.cmp-thumbs { display: flex; gap: 6px; overflow-x: auto; }
.cmp-thumb { flex: none; width: 56px; height: 56px; padding: 0; overflow: hidden; background: #000; border: 2px solid transparent; border-radius: 6px; cursor: pointer; opacity: .65; }
.cmp-thumb img { width: 100%; height: 100%; object-fit: cover; }
.cmp-thumb:hover { opacity: 1; }
.cmp-thumb.is-active { border-color: var(--pm-accent); opacity: 1; }
.cmp-pane-report { margin-top: 14px; }
.cmp-pane-report h3 { margin: 0 0 4px; font-size: 11.5px; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; color: var(--pm-text-muted); }
.cmp-pane-report p { margin: 0; font-size: 15px; line-height: 1.55; overflow-wrap: anywhere; }
.cmp-pane-report .cmp-pane-cmp { margin-top: 8px; font-size: 12.5px; color: var(--pm-text-muted); }

.cmp-open { margin-left: auto; font-size: 12.5px; font-weight: 500; color: var(--pm-accent); text-decoration: none; white-space: nowrap; }
.cmp-open:hover { text-decoration: underline; color: var(--pm-accent-hover); }
.cmp-pane-meta--row .cmp-open { float: right; margin-left: 12px; }
.cmp-study.is-link { cursor: pointer; transition: border-color .15s ease, box-shadow .15s ease; }
.cmp-study.is-link:hover { border-color: var(--pm-accent-line); box-shadow: 0 2px 8px rgba(16,24,40,.08); }
.cmp-study-link { color: inherit; text-decoration: none; }
.cmp-study.is-link:hover .cmp-study-link { color: var(--pm-accent); text-decoration: underline; }
a.cmp-col-date { color: var(--pm-text); text-decoration: none; }
a.cmp-col-date:hover { color: var(--pm-accent); text-decoration: underline; }
.cmp-section-title { display: flex; align-items: baseline; gap: 10px; margin: 8px 0 -6px; font-size: 15px; font-weight: 600; }
.cmp-studies--hidden { display: none; }

/* ---------- x-ray studies ---------- */
.cmp-studies { display: grid; grid-template-columns: repeat(var(--cols, 2), minmax(260px, 1fr)); gap: 16px; overflow-x: auto; padding-bottom: 4px; }
.cmp-study { display: flex; flex-direction: column; }
.cmp-study.is-now { border-color: var(--pm-accent-line); box-shadow: inset 0 3px 0 var(--pm-accent); }
.cmp-study-head { display: grid; gap: 2px; padding: 14px 16px; border-bottom: 1px solid var(--pm-line); font-size: 14px; }
.cmp-shots { display: grid; grid-template-columns: repeat(auto-fill, minmax(96px, 1fr)); gap: 6px; padding: 12px 16px; background: var(--pm-subtle); }
.cmp-shots--none { display: flex; align-items: center; justify-content: center; min-height: 96px; font-size: 12.5px; color: var(--pm-text-muted); }
.cmp-shot { display: block; aspect-ratio: 1; overflow: hidden; border-radius: var(--pm-radius-sm); background: #000; cursor: zoom-in; }

/* ---------- image viewer ---------- */
.cmp-viewer { width: min(1100px, 96vw); height: min(860px, 92vh); padding: 0; border: 0; border-radius: var(--pm-radius); background: #0B0F14; color: #fff; overflow: hidden; }
.cmp-viewer[open] { display: flex; flex-direction: column; }
.cmp-viewer::backdrop { background: rgba(0,0,0,.7); }
.cmp-viewer-bar { display: flex; align-items: center; gap: 8px; padding: 10px 12px 10px 16px; border-bottom: 1px solid rgba(255,255,255,.1); }
.cmp-viewer-cap { flex: 1; min-width: 0; font-size: 13.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.cmp-viewer-btn, .cmp-viewer-nav {
    display: grid; place-items: center; width: 36px; height: 36px; padding: 0; font-size: 16px;
    color: #fff; background: rgba(255,255,255,.08); border: 0; border-radius: 50%; cursor: pointer; text-decoration: none;
}
.cmp-viewer-btn:hover, .cmp-viewer-nav:hover { background: rgba(255,255,255,.18); color: #fff; }
.cmp-viewer-stage { position: relative; flex: 1; min-height: 0; display: flex; align-items: center; justify-content: center; gap: 8px; padding: 12px; }
.cmp-viewer-stage img { flex: 1; min-width: 0; max-height: 100%; object-fit: contain; }
.cmp-viewer-nav { flex: none; width: 42px; height: 42px; font-size: 18px; }
.cmp-shot img { width: 100%; height: 100%; object-fit: cover; transition: transform .2s ease; }
.cmp-shot:hover img { transform: scale(1.04); }
.cmp-report { padding: 14px 16px 16px; }
.cmp-report h3 { margin: 0 0 4px; font-size: 11.5px; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; color: var(--pm-text-muted); }
.cmp-report p { margin: 0 0 12px; font-size: 14px; line-height: 1.55; overflow-wrap: anywhere; }
.cmp-report p:last-child { margin-bottom: 0; }

.cmp-report-meta { font-size: 13px !important; color: var(--pm-text-soft); }

/* ---------- radiologist report panel ---------- */
.cmp-write { padding: 14px 16px 0; display: grid; gap: 14px; }
.cmp-write .cmp-picker-foot { padding: 0 0 14px; flex-wrap: wrap; }
.cmp-write .cmp-picker-foot .cmp-link { margin-right: auto; }
.cmp-field { display: grid; gap: 6px; }
.cmp-field label { font-size: 13px; font-weight: 600; margin: 0; }
.cmp-field-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; }
.cmp-field input, .cmp-field textarea {
    width: 100%; padding: 8px 10px; font: inherit; font-size: 14px; line-height: 1.5; color: var(--pm-text);
    background: var(--pm-surface); border: 1px solid var(--pm-line-strong); border-radius: var(--pm-radius-sm); resize: vertical;
}
.cmp-field input:focus, .cmp-field textarea:focus { outline: 2px solid var(--pm-accent-line); outline-offset: 0; border-color: var(--pm-accent); }
.cmp-field input[readonly] { color: var(--pm-text-muted); background: var(--pm-subtle); cursor: default; }
.cmp-field-hint { margin: 0; font-size: 12px; color: var(--pm-text-muted); }
.cmp-link { padding: 0; background: none; border: 0; font: inherit; font-size: 12.5px; font-weight: 500; color: var(--pm-accent); text-decoration: none; cursor: pointer; }
.cmp-link:hover { text-decoration: underline; color: var(--pm-accent-hover); }
.cmp-btn:disabled { opacity: .5; cursor: not-allowed; }
p.cmp-card { padding: 14px 16px; }

@media (max-width: 640px) {
    .cmp-title { font-size: 19px; }
    .cmp-toolbar { flex-wrap: wrap; }
    .cmp-search { max-width: none; }
    .cmp-table:not(.cmp-matrix) thead { display: none; }
    .cmp-table:not(.cmp-matrix) tr { display: grid; grid-template-columns: 1fr auto; padding: 10px 16px; border-bottom: 1px solid var(--pm-line); }
    .cmp-table:not(.cmp-matrix) td { padding: 2px 0; border: 0; font-size: 12.5px; }
    .cmp-table:not(.cmp-matrix) td[data-label="Patient"] { grid-column: 1 / -1; font-size: 13.5px; }
    .cmp-table:not(.cmp-matrix) td[data-label]:not([data-label="Patient"])::before { content: attr(data-label) ": "; color: var(--pm-text-muted); }
    .cmp-table:not(.cmp-matrix) .cmp-c-action { grid-column: 2; grid-row: 2 / span 3; align-self: center; }
    .cmp-studies { grid-template-columns: repeat(var(--cols, 2), minmax(240px, 85%)); }
    .cmp-avatar { width: 40px; height: 40px; font-size: 16px; }
    .cmp-card-head { flex-wrap: wrap; }
    .cmp-pick { min-width: 0; flex: 1 1 calc(50% - 8px); }
    .cmp-sbs { grid-template-columns: 1fr; }
    .cmp-pane + .cmp-pane { border-left: 0; border-top: 1px solid var(--pm-line); }
    .cmp-verdict { padding: 12px 14px; }
    .cmp-verdict strong { font-size: 15px; }
    .cmp-summary { grid-template-columns: 1fr 1fr; }
    .cmp-matrix th, .cmp-matrix td { padding: 9px 10px; }
    .cmp-matrix .cmp-c-test { min-width: 120px; }
}
@media (prefers-reduced-motion: reduce) {
    .cmp-shot img, .cmp-tab, .cmp-pick, .cmp-btn, .cmp-tile { transition: none; }
}
</style>
