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
.cmp-c-action { text-align: right !important; width: 1%; }
.cmp-patient { display: grid; gap: 2px; }
.cmp-patient > span { font-size: 12.5px; color: var(--pm-text-muted); }
.cmp-pill { display: inline-block; min-width: 24px; padding: 1px 8px; font-size: 12px; font-weight: 600; text-align: center; border-radius: 999px; background: var(--pm-accent-soft); color: var(--pm-accent-text); }

.cmp-empty { padding: 40px 16px; text-align: center; color: var(--pm-text-muted); font-size: 13.5px; }
.cmp-empty i { font-size: 26px; display: block; margin-bottom: 8px; }
.cmp-empty p { margin: 0 0 4px; }
.cmp-empty strong { color: var(--pm-text); }
.cmp-empty--inline { padding: 20px 16px; }

/* ---------- record picker ---------- */
.cmp-picks { list-style: none; margin: 0; padding: 14px 16px 4px; display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 10px; }
.cmp-pick {
    display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; margin: 0; height: 100%;
    border: 1px solid var(--pm-line); border-radius: var(--pm-radius-sm); cursor: pointer;
    transition: border-color .15s ease, background-color .15s ease;
}
.cmp-pick:hover { border-color: var(--pm-line-strong); }
.cmp-pick.is-on { border-color: var(--pm-accent); background: var(--pm-accent-soft); }
.cmp-pick input { margin-top: 3px; accent-color: var(--pm-accent); }
.cmp-pick input:disabled + .cmp-pick-body { opacity: .5; }
.cmp-pick-body { display: grid; gap: 2px; min-width: 0; font-size: 13.5px; }
.cmp-pick-meta { font-size: 12px; color: var(--pm-text-muted); overflow-wrap: anywhere; }
.cmp-picker-foot { display: flex; align-items: center; justify-content: flex-end; gap: 12px; padding: 12px 16px 14px; }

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
.cmp-range { color: var(--pm-text-soft); font-size: 12.5px; }
.cmp-unit { margin-left: 4px; color: var(--pm-text-muted); }
.cmp-val { font-variant-numeric: tabular-nums; font-weight: 500; }
.cmp-val--high, .cmp-val--critical { color: var(--cmp-hi); font-weight: 600; }
.cmp-val--low { color: var(--cmp-lo); font-weight: 600; }
.cmp-flag { display: inline-block; margin-left: 6px; padding: 0 6px; font-size: 11px; font-weight: 700; border-radius: 4px; vertical-align: 1px; }
.cmp-flag--high, .cmp-flag--critical { background: var(--cmp-hi-bg); color: var(--cmp-hi); }
.cmp-flag--low { background: var(--cmp-lo-bg); color: var(--cmp-lo); }
.cmp-delta { display: block; margin-top: 2px; font-size: 11.5px; color: var(--pm-text-muted); font-variant-numeric: tabular-nums; }

/* ---------- x-ray studies ---------- */
.cmp-studies { display: grid; grid-template-columns: repeat(var(--cols, 2), minmax(260px, 1fr)); gap: 16px; overflow-x: auto; padding-bottom: 4px; }
.cmp-study { display: flex; flex-direction: column; }
.cmp-study.is-now { border-color: var(--pm-accent-line); box-shadow: inset 0 3px 0 var(--pm-accent); }
.cmp-study-head { display: grid; gap: 2px; padding: 14px 16px; border-bottom: 1px solid var(--pm-line); font-size: 14px; }
.cmp-shots { display: grid; grid-template-columns: repeat(auto-fill, minmax(96px, 1fr)); gap: 6px; padding: 12px 16px; background: var(--pm-subtle); }
.cmp-shots--none { display: flex; align-items: center; justify-content: center; min-height: 96px; font-size: 12.5px; color: var(--pm-text-muted); }
.cmp-shot { display: block; aspect-ratio: 1; overflow: hidden; border-radius: var(--pm-radius-sm); background: #000; }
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
}
@media (prefers-reduced-motion: reduce) {
    .cmp-shot img, .cmp-tab, .cmp-pick, .cmp-btn { transition: none; }
}
</style>
