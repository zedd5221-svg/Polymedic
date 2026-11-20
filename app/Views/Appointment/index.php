<?= $this->extend('Layouts/AppointmentLayout') ?>

<?= $this->section('AppointmentContent') ?>

<?php
/*
 * Test menu. Edit this array to add, remove or rename tests —
 * the services list, the search and the counts all update from it.
 */
$services = [
    'lab' => [
        'title'    => 'Clinical laboratory',
        'subtitle' => 'Blood chemistry, hematology, microscopy and serology',
        'groups'   => [
            ['name' => 'Clinical chemistry', 'tests' => ['Glucose (RBS / FBS)', 'HbA1c', 'Cholesterol', 'Triglycerides', 'HDL / LDL']],
            ['name' => 'Kidney function', 'tests' => ['Creatinine', 'Blood uric acid', 'Blood urea nitrogen (BUN)']],
            ['name' => 'Liver function', 'tests' => ['SGPT / ALT', 'SGOT / AST']],
            ['name' => 'Electrolytes', 'tests' => ['Sodium (Na)', 'Potassium (K)', 'Chloride (Cl)', 'Calcium (Ca)']],
            ['name' => 'Clinical microscopy', 'tests' => ['Urinalysis', 'Fecalysis', 'Semen analysis']],
            ['name' => 'Hematology', 'tests' => ['Complete blood count (CBC)', 'Platelet count', 'ESR', 'Hemoglobin (Hgb)', 'Hematocrit (Hct)', 'Blood typing']],
            ['name' => 'Thyroid panel', 'tests' => ['T3', 'T4', 'FT3', 'FT4', 'TSH']],
            ['name' => 'Rapid card tests', 'tests' => ['HBsAg (Hepatitis B)', 'hCG (Pregnancy test)', 'HIV (IgG / IgM)', 'Salmonella typhi IgG / IgM', 'Syphilis (T. pallidum)']],
        ],
    ],
    'xray' => [
        'title'    => 'X-ray and imaging',
        'subtitle' => 'Chest and full skeletal series',
        'groups'   => [
            ['name' => 'Chest', 'tests' => ['Chest AP', 'Chest APL', 'Thoracic bony cage (TBC)']],
            ['name' => 'Upper extremities', 'tests' => ['Shoulder AP / APL', 'Humerus AP / APL', 'Arm AP only', 'Elbow AP / APL', 'Forearm AP / APL', 'Radius / Ulna AP', 'Wrist AP / APL', 'Hand AP / Metacarpal only', 'Hand AP / Oblique / Hand APD', 'Finger']],
            ['name' => 'Skull and face', 'tests' => ['Skull AP / APL', 'Skull APL / Towne', 'Orbit AP / APL', 'Nasal AP / APL', 'Paranasal (Waters only)', 'Paranasal (Waters, lateral, Caldwell) / PNS', 'Neck / Cervical APL', 'Neck / Cervical APL / Oblique']],
            ['name' => 'Spine and pelvis', 'tests' => ['Cervical APL', 'Thoracic vertebrae AP / APL', 'Thoracolumbar AP / APL', 'Thoracolumbar spine APL / Thigh', 'Lumbosacral AP / APL', 'Lumbosacral APL / Lumbar vertebrae APL', 'Pelvis AP / APL', 'Frog-leg view', 'Whole spine APL']],
            ['name' => 'Lower extremities and abdomen', 'tests' => ['Leg APL / Knee', 'Knee APL', 'One foot AP', 'Foot APL', 'Ankle APL', 'Abdomen plain', 'Abdomen APL / Upright', 'Abdomen upright only']],
        ],
    ],
];

$bookUrl = site_url('appointment/book');
$mapUrl  = 'https://www.google.com/maps/place/Cotabato+Polymedic+and+Diagnostic+Center/@7.1978084,124.241251,17z/data=!3m1!4b1!4m6!3m5!1s0x32563a20c200452b:0x2ec643833068de46!8m2!3d7.1978031!4d124.2438313!16s%2Fg%2F1tltjwz7?entry=ttu&g_ep=EgoyMDI2MDcyNy4wIKXMDSoASAFQAw%3D%3D';

/*
 * Definition for a menu test, from the matching service in the database.
 * Names are compared without spaces/punctuation, then without the part in
 * brackets; ALIASES covers menu names that are spelled differently.
 */
helper('service_names');
$infoKey = static fn (string $s): string => preg_replace('/[^a-z0-9]/', '', strtolower($s));
$infoMap = [];
foreach ($serviceInfo ?? [] as $svcName => $desc) {
    $infoMap[$infoKey($svcName)] = $desc;
}
$aliases = [
    'hCG (Pregnancy test)'                         => 'HCV (Pregnancy Test)',
    'Hand AP / Oblique / Hand APD'                 => 'Hand APL/Oblique/Hand APD',
    'Skull APL / Towne'                            => 'Skull APL/Towner',
    'Nasal AP / APL'                               => 'Nasap AP / APL',
    'Paranasal (Waters only)'                      => 'Paranasal Water Only',
    'Paranasal (Waters, lateral, Caldwell) / PNS'  => 'Paranasal (Water Lateral Cardwell)/PNS',
    'Thoracic vertebrae AP / APL'                  => 'Thoracic Vert AP / APL',
];
$infoFor = static function (string $test) use ($infoMap, $infoKey, $aliases): string {
    foreach ([$test, $aliases[$test] ?? '', preg_replace('/\s*\(.*?\)\s*/', '', $test)] as $try) {
        if ($try !== '' && isset($infoMap[$infoKey($try)])) {
            return $infoMap[$infoKey($try)];
        }
    }
    return '';
};

$countTests = static function (array $panel): int {
    return array_sum(array_map(static fn ($g) => count($g['tests']), $panel['groups']));
};
?>

<link href="<?= base_url('assets/vendor/fonts/fonts.css') ?>" rel="stylesheet">

<style>
    /* =========================================================
       Design tokens — change colours here and the whole page follows
       ========================================================= */
    .pm {
        --pm-ink: #0a2b4e;          /* headings, footer */
        --pm-blue: #0148ca;         /* primary buttons, links, active states */
        --pm-blue-hover: #0139a3;
        --pm-blue-press: #012f86;
        --pm-blue-soft: #e8effc;    /* tinted backgrounds */
        --pm-teal: #04ccab;         /* accent only: bullets, highlights */
        --pm-teal-soft: #d8f7f0;
        --pm-text: #243b53;
        --pm-muted: #5b6b7f;
        --pm-line: #e3e8ef;
        --pm-page: #f5f7fa;
        --pm-white: #ffffff;
        --pm-radius: 8px;
        --pm-nav-h: 68px;
        --pm-bar-h: 76px;
        font-family: "Public Sans", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
        color: var(--pm-text);
        -webkit-font-smoothing: antialiased;
        -webkit-tap-highlight-color: transparent;
    }
    .pm *, .pm *::before, .pm *::after { box-sizing: border-box; }
    .pm { overflow-x: clip; }
    /* Same 16px side gutter on every phone (Bootstrap's default is 12px) */
    @media (max-width: 575.98px) { .pm .container { padding-left: 1rem; padding-right: 1rem; } }
    .pm img { max-width: 100%; height: auto; }
    .pm h1, .pm h2, .pm h3, .pm h4 { color: var(--pm-ink); }
    .pm a { color: var(--pm-blue); }
    @media (prefers-reduced-motion: no-preference) { html { scroll-behavior: smooth; } }
    @media (max-width: 767.98px) { .pm { --pm-nav-h: 60px; } }

    /* =========================================================
       Buttons
       primary  = solid brand blue (main action on light backgrounds)
       outline  = white with blue text (secondary on light backgrounds)
       inverse  = white with blue text (main action on the dark hero)
       ghost    = transparent white outline (secondary on the dark hero)
       ========================================================= */
    .pm .pm-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .5rem;
        min-height: 48px;
        padding: 0 1.375rem;
        border: 1px solid transparent;
        border-radius: var(--pm-radius);
        font-family: inherit;
        font-size: 1rem;
        font-weight: 600;
        line-height: 1;
        text-decoration: none;
        white-space: nowrap;
        cursor: pointer;
        user-select: none;
        transition: background-color .15s ease, border-color .15s ease, color .15s ease, box-shadow .15s ease;
    }
    .pm .pm-btn svg { width: 18px; height: 18px; flex-shrink: 0; }
    .pm .pm-btn:focus-visible { outline: 3px solid var(--pm-teal); outline-offset: 2px; }

    .pm .pm-btn-primary { background: var(--pm-blue); color: #fff; box-shadow: 0 1px 2px rgba(1,72,202,.25); }
    .pm .pm-btn-primary:hover { background: var(--pm-blue-hover); color: #fff; }
    .pm .pm-btn-primary:active { background: var(--pm-blue-press); }

    .pm .pm-btn-outline { background: var(--pm-white); color: var(--pm-blue); border-color: #c9d6ea; }
    .pm .pm-btn-outline:hover { background: var(--pm-blue-soft); border-color: var(--pm-blue); color: var(--pm-blue); }

    .pm .pm-btn-inverse { background: #fff; color: var(--pm-blue); }
    .pm .pm-btn-inverse:hover { background: var(--pm-blue-soft); color: var(--pm-blue-hover); }

    .pm .pm-btn-ghost { background: rgba(255,255,255,.06); color: #fff; border-color: rgba(255,255,255,.5); }
    .pm .pm-btn-ghost:hover { background: rgba(255,255,255,.14); border-color: #fff; color: #fff; }

    .pm .pm-btn-sm { min-height: 40px; padding: 0 1rem; font-size: .9375rem; }
    .pm .pm-btn-block { width: 100%; }

    .pm .pm-link {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        min-height: 44px;
        font-weight: 600;
        text-decoration: none;
    }
    .pm .pm-link:hover { text-decoration: underline; text-underline-offset: 4px; }
    .pm .pm-link svg { width: 16px; height: 16px; }

    /* =========================================================
       Navbar
       ========================================================= */
    .pm-nav {
        position: sticky;
        top: 0;
        z-index: 1030;
        background: rgba(255,255,255,.94);
        -webkit-backdrop-filter: saturate(180%) blur(10px);
        backdrop-filter: saturate(180%) blur(10px);
        border-bottom: 1px solid var(--pm-line);
    }
    .pm-nav .pm-nav-inner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 1rem;
        min-height: var(--pm-nav-h);
    }
    .pm-nav { transition: background-color .25s ease, border-color .25s ease, box-shadow .25s ease; }

    /* Menu links (desktop) */
    .pm-nav-menu { display: flex; align-items: center; gap: .25rem; margin: 0 auto; padding: 0; list-style: none; }
    .pm .pm-nav-menu a {
        display: inline-flex; align-items: center; min-height: 40px; padding: 0 .95rem;
        border-radius: 999px; font-size: .9375rem; font-weight: 500; color: var(--pm-text); text-decoration: none;
        transition: background-color .15s ease, color .15s ease;
    }
    .pm .pm-nav-menu a:hover { background: var(--pm-page); color: var(--pm-ink); }
    @media (max-width: 991.98px) { .pm-nav-menu { display: none; } }

    /* Over the hero photo (top of the page): clear background, white text.
       The hero slides up under it; once you scroll it becomes the white bar. */
    .pm-nav.is-over { margin-bottom: calc(-1 * var(--pm-nav-h)); }
    .pm-nav.is-over:not(.is-solid) {
        background: transparent;
        border-bottom-color: rgba(255,255,255,.14);
        -webkit-backdrop-filter: none; backdrop-filter: none;
    }
    .pm-nav.is-over:not(.is-solid) .pm-brand img { padding: 3px; border-radius: 50%; background: #fff; }
    .pm-nav.is-over:not(.is-solid) .pm-brand-name { color: #fff; }
    .pm-nav.is-over:not(.is-solid) .pm-brand-tag { color: rgba(255,255,255,.75); }
    .pm .pm-nav.is-over:not(.is-solid) .pm-nav-menu a { color: rgba(255,255,255,.9); }
    .pm .pm-nav.is-over:not(.is-solid) .pm-nav-menu a:hover { background: rgba(255,255,255,.12); color: #fff; }
    .pm-nav.is-over:not(.is-solid) .pm-nav-signin { color: #fff; }
    .pm-nav.is-over:not(.is-solid) .pm-nav-signin:hover { background: rgba(255,255,255,.12); }
    .pm-nav.is-over:not(.is-solid) .pm-btn-primary { box-shadow: 0 0 0 1px rgba(255,255,255,.22), 0 8px 18px -8px rgba(0,0,0,.45); }
    .pm-nav.is-solid { box-shadow: 0 6px 20px -16px rgba(10,43,78,.35); }
    .pm-nav.is-over ~ .pm-start .pm-start-band { padding-top: calc(var(--pm-nav-h) + clamp(3rem, 7vw, 5rem)); }
    .pm-nav .pm-brand {
        display: flex;
        align-items: center;
        gap: .75rem;
        min-width: 0;
        text-decoration: none;
    }
    .pm-nav .pm-brand img { width: 42px; height: 42px; object-fit: contain; flex-shrink: 0; }
    .pm-nav .pm-brand-name { display: block; font-size: 1.125rem; font-weight: 700; line-height: 1.2; color: var(--pm-ink); }
    .pm-nav .pm-brand-tag {
        display: block;
        font-size: .8125rem;
        line-height: 1.3;
        color: var(--pm-muted);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .pm-nav .pm-nav-links { display: flex; align-items: center; gap: .25rem; }
    .pm-nav .pm-nav-links a:not(.pm-btn) {
        display: inline-flex;
        align-items: center;
        min-height: 40px;
        padding: 0 .875rem;
        border-radius: var(--pm-radius);
        font-size: .9375rem;
        font-weight: 500;
        color: var(--pm-text);
        text-decoration: none;
    }
    .pm-nav .pm-nav-links a:not(.pm-btn):hover { background: var(--pm-page); color: var(--pm-ink); }
    .pm-nav .pm-nav-right { display: flex; align-items: center; gap: .5rem; min-width: 0; }
    .pm-nav .pm-nav-right .pm-btn { margin-left: .25rem; white-space: nowrap; }
    .pm-nav .pm-nav-signin {
        display: inline-flex; align-items: center; min-height: 40px; padding: 0 .875rem;
        border-radius: var(--pm-radius); font-size: .9375rem; font-weight: 600;
        color: var(--pm-blue); text-decoration: none; white-space: nowrap;
    }
    .pm-nav .pm-nav-signin:hover { background: var(--pm-blue-soft); }

    /* Signed-in patient */
    .pm-nav .pm-account {
        display: inline-flex; align-items: center; gap: .6rem; min-width: 0; max-width: 280px;
        margin-left: .25rem; padding: .3rem .85rem .3rem .3rem;
        border: 1px solid var(--pm-line); border-radius: 999px; background: var(--pm-white);
        color: var(--pm-ink); text-decoration: none; transition: border-color .12s ease, background-color .12s ease;
    }
    .pm-nav .pm-account:hover { border-color: var(--pm-blue); background: var(--pm-blue-soft); }
    .pm-nav .pm-account:focus-visible { outline: 3px solid var(--pm-teal); outline-offset: 2px; }
    .pm-account-avatar {
        display: grid; place-items: center; flex-shrink: 0; width: 32px; height: 32px; border-radius: 50%;
        background: var(--pm-blue); color: #fff; font-size: .875rem; font-weight: 700;
    }
    .pm-account-text { display: flex; flex-direction: column; min-width: 0; line-height: 1.2; }
    .pm-account-email { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: .875rem; font-weight: 600; }
    .pm-account-sub { font-size: .75rem; color: var(--pm-muted); }

    @media (max-width: 767.98px) {
        .pm-nav .pm-nav-links { display: none; }
        .pm-nav .pm-nav-inner { gap: .5rem; }
        .pm-nav .pm-brand { gap: .5rem; }
        .pm-nav .pm-brand img { width: 34px; height: 34px; }
        .pm-nav .pm-account { max-width: 190px; padding-right: .7rem; }
        .pm-account-sub { display: none; }
    }
    /* Phones: the name is enough; the tagline would squeeze the buttons */
    @media (max-width: 575.98px) {
        .pm-nav .pm-brand-tag { display: none; }
        .pm-nav .pm-nav-right { gap: .25rem; }
        .pm-nav .pm-nav-signin { padding: 0 .6rem; font-size: .875rem; }
        .pm-nav .pm-nav-right .pm-btn-sm { min-height: 38px; padding: 0 .8rem; font-size: .875rem; }
    }
    @media (max-width: 379.98px) {
        .pm-nav .pm-nav-signin { display: none; }
        .pm-nav .pm-account { padding: .25rem; border-color: transparent; }
        .pm-nav .pm-account .pm-account-text { display: none; }
    }

    /* =========================================================
       Hero
       ========================================================= */
    .pm-hero .pm-hero-inner {
        max-width: 660px;
        margin: 0 auto;
        padding: clamp(3rem, 10vw, 6rem) 0;
        text-align: center;
    }
    .pm-hero h1 {
        margin: 0 0 1rem;
        font-size: clamp(2rem, 5.5vw, 3.25rem);
        font-weight: 700;
        line-height: 1.1;
        letter-spacing: -.02em;
        color: #fff;
        text-wrap: balance;
    }
    .pm-hero .pm-hero-lead {
        margin: 0 auto 1.25rem;
        max-width: 34em;
        font-size: clamp(1rem, 2.2vw, 1.1875rem);
        line-height: 1.55;
        color: rgba(255,255,255,.85);
    }
    .pm-hero .pm-address {
        display: inline-flex;
        align-items: center;
        gap: .4rem;
        min-height: 44px;
        margin-bottom: 1.5rem;
        padding: 0 .875rem;
        border-radius: 999px;
        background: rgba(255,255,255,.1);
        font-size: .9375rem;
        color: #fff;
        text-decoration: none;
    }
    .pm-hero .pm-address:hover { background: rgba(255,255,255,.18); color: #fff; }
    .pm-hero .pm-address svg { width: 16px; height: 16px; }
    .pm-hero .pm-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: .75rem; }
    .pm-hero .pm-hero-link { margin-top: 1rem; }
    .pm-hero .pm-hero-link a { color: #fff; }
    @media (max-width: 575.98px) {
        .pm-hero .pm-hero-inner { padding: 2.25rem 0 2.5rem; }
        .pm-hero .pm-address { max-width: 100%; min-height: 40px; padding: .5rem .875rem; border-radius: 12px; font-size: .875rem; line-height: 1.35; text-align: left; }
        .pm-hero .pm-address svg { flex-shrink: 0; }
        .pm-hero .pm-actions { flex-direction: column; }
        .pm-hero .pm-actions .pm-btn { width: 100%; }
    }

    /* =========================================================
       Services
       ========================================================= */
    .pm-services {
        background: var(--pm-page);
        padding: clamp(3rem, 8vw, 5.5rem) 0;
        scroll-margin-top: var(--pm-nav-h);
    }
    .pm-section-head { max-width: 640px; margin-bottom: 1.75rem; }
    .pm-section-head h2 {
        margin: 0 0 .5rem;
        font-size: clamp(1.75rem, 4vw, 2.5rem);
        font-weight: 700;
        letter-spacing: -.015em;
        line-height: 1.15;
    }
    .pm-section-head p { margin: 0; font-size: 1.0625rem; line-height: 1.6; color: var(--pm-muted); }

    .pm-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: .75rem;
        margin: 0 -1rem 1rem;
        padding: .75rem 1rem;
        background: var(--pm-page);
    }
    @media (min-width: 768px) {
        .pm-toolbar {
            position: sticky;
            top: var(--pm-nav-h);
            z-index: 5;
        }
    }

    .pm-tabs {
        display: inline-flex;
        padding: 4px;
        gap: 4px;
        background: #e4eaf2;
        border-radius: 10px;
    }
    .pm-tab {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: .5rem;
        min-height: 42px;
        padding: 0 1.1rem;
        border: 0;
        border-radius: 7px;
        background: transparent;
        font: inherit;
        font-size: .9375rem;
        font-weight: 600;
        color: var(--pm-muted);
        cursor: pointer;
        transition: background-color .15s ease, color .15s ease;
    }
    .pm-tab:hover { color: var(--pm-ink); }
    .pm-tab[aria-selected="true"] { background: var(--pm-white); color: var(--pm-blue); box-shadow: 0 1px 3px rgba(10,43,78,.12); }
    .pm-tab:focus-visible { outline: 3px solid var(--pm-teal); outline-offset: 1px; }
    .pm-tab svg { width: 18px; height: 18px; }
    .pm-count {
        min-width: 1.75rem;
        padding: .15rem .45rem;
        border-radius: 999px;
        background: rgba(255,255,255,.7);
        font-size: .75rem;
        font-variant-numeric: tabular-nums;
        text-align: center;
    }
    .pm-tab[aria-selected="true"] .pm-count { background: var(--pm-blue-soft); }

    .pm-search { position: relative; flex: 0 1 340px; margin: 0; }
    .pm-search input {
        width: 100%;
        min-height: 48px;
        padding: 0 2.75rem;
        border: 1px solid #d3dce8;
        border-radius: var(--pm-radius);
        background: var(--pm-white);
        font: inherit;
        font-size: 1rem; /* 16px stops iOS from zooming on focus */
        color: var(--pm-ink);
        -webkit-appearance: none;
        appearance: none;
    }
    .pm-search input::-webkit-search-cancel-button { -webkit-appearance: none; }
    .pm-search input::placeholder { color: #8a97a8; }
    .pm-search input:focus { outline: none; border-color: var(--pm-blue); box-shadow: 0 0 0 3px var(--pm-blue-soft); }
    .pm-search .pm-search-icon {
        position: absolute; left: 1rem; top: 50%;
        width: 18px; height: 18px;
        transform: translateY(-50%);
        color: #8a97a8;
        pointer-events: none;
    }
    .pm-search .pm-search-clear {
        position: absolute; right: 4px; top: 50%;
        display: grid; place-items: center;
        width: 40px; height: 40px;
        transform: translateY(-50%);
        border: 0; border-radius: 6px;
        background: transparent;
        color: var(--pm-muted);
        cursor: pointer;
    }
    .pm-search .pm-search-clear:hover { background: var(--pm-page); color: var(--pm-ink); }
    .pm-search .pm-search-clear:focus-visible { outline: 3px solid var(--pm-teal); }
    .pm-search .pm-search-clear[hidden] { display: none; }
    .pm-search .pm-search-clear svg { width: 16px; height: 16px; }

    .pm-toolbar-end { display: flex; align-items: center; gap: .5rem; flex: 0 1 560px; justify-content: flex-end; }
    .pm-toolbar-end .pm-search { flex: 1 1 auto; }

    /* Services | Prices switch: same look as the department tabs */
    .pm-view { display: inline-flex; flex-shrink: 0; padding: 4px; gap: 4px; background: #e4eaf2; border-radius: 10px; }
    .pm-view-btn {
        display: inline-flex; align-items: center; justify-content: center; gap: .45rem;
        min-height: 40px; padding: 0 .9rem; border: 0; border-radius: 7px;
        background: transparent; font: inherit; font-size: .9375rem; font-weight: 600; color: var(--pm-muted);
        cursor: pointer; transition: background-color .15s ease, color .15s ease;
    }
    .pm-view-btn:hover { color: var(--pm-ink); }
    .pm-view-btn[aria-pressed="true"] { background: var(--pm-white); color: var(--pm-blue); box-shadow: 0 1px 3px rgba(10,43,78,.12); }
    .pm-view-btn:focus-visible { outline: 3px solid var(--pm-teal); outline-offset: 1px; }
    .pm-view-btn svg { width: 18px; height: 18px; }

    @media (max-width: 767.98px) {
        .pm-toolbar { flex-direction: column; align-items: stretch; margin: 0 0 .5rem; padding: 0; }
        .pm-tabs { display: flex; }
        .pm-tab { flex: 1; padding: 0 .5rem; }
        .pm-search { flex-basis: auto; }
        .pm-toolbar-end { flex: none; flex-direction: column; align-items: stretch; }
        .pm-view { display: flex; }
        .pm-view-btn { flex: 1; }
    }

    /* Prices view */
    .pm-price-table { width: 100%; border-collapse: collapse; font-size: .9375rem; }
    .pm-price-table th {
        padding: .625rem 1.5rem; border-bottom: 1px solid var(--pm-line); background: var(--pm-page);
        font-size: .75rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--pm-muted); text-align: left;
    }
    .pm-price-table td { padding: .75rem 1.5rem; border-bottom: 1px solid var(--pm-line); color: var(--pm-ink); vertical-align: top; }
    .pm-price-table tbody tr:last-child td { border-bottom: 0; }
    .pm-price-table tbody tr:hover td { background: #fafbfd; }
    .pm-price-table th:last-child, .pm-price-table td:last-child { width: 10rem; text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; font-weight: 600; }
    .pm-price-table th:last-child { font-weight: 600; }
    .pm-price-name { overflow-wrap: anywhere; }
    .pm-price-name mark { padding: 0 2px; border-radius: 3px; background: var(--pm-teal-soft); color: inherit; }
    .pm-price-table tr[hidden] { display: none; }
    @media (max-width: 575.98px) {
        .pm-price-table th, .pm-price-table td { padding-left: 1.125rem; padding-right: 1.125rem; }
        .pm-price-table th:last-child, .pm-price-table td:last-child { width: 7.5rem; padding-left: .5rem; }
    }
    [data-view-only][hidden] { display: none; }

    .pm-panel {
        background: var(--pm-white);
        border: 1px solid var(--pm-line);
        border-radius: 12px;
        overflow: hidden;
    }
    .pm-panel[hidden] { display: none; }
    .pm-panel-head {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .5rem 1rem;
        padding: 1.25rem 1.5rem;
        border-bottom: 1px solid var(--pm-line);
        background: linear-gradient(var(--pm-blue-soft), var(--pm-blue-soft)) left / 4px 100% no-repeat, var(--pm-white);
    }
    .pm-panel-head h3 { margin: 0 0 .125rem; font-size: 1.25rem; font-weight: 700; }
    .pm-panel-head p { margin: 0; font-size: .9375rem; color: var(--pm-muted); }
    .pm-panel-tools { display: none; }

    /* Category rows: label left, tests right on tablet/desktop */
    .pm-group {
        display: grid;
        grid-template-columns: 230px 1fr;
        gap: .75rem 2rem;
        padding: 1.25rem 1.5rem;
        border-top: 1px solid var(--pm-line);
    }
    .pm-panel-head + .pm-group { border-top: 0; }
    .pm-group[hidden] { display: none; }
    .pm-group h4 { margin: 0; font-size: 1rem; font-weight: 600; line-height: 1.4; }
    .pm-group-toggle {
        display: block;
        width: 100%;
        padding: 0;
        border: 0;
        background: none;
        font: inherit;
        color: inherit;
        text-align: left;
        cursor: default;
    }
    .pm-group-toggle .pm-group-count {
        display: block;
        margin-top: .125rem;
        font-size: .8125rem;
        font-weight: 400;
        color: var(--pm-muted);
        font-variant-numeric: tabular-nums;
    }
    .pm-group-toggle .pm-chevron { display: none; }

    .pm-tests {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
        gap: .5rem 1.5rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .pm-tests li { position: relative; padding-left: 1rem; font-size: .96875rem; line-height: 1.45; }
    .pm-tests li::before {
        content: "";
        position: absolute; left: 0; top: .6em;
        width: 6px; height: 6px;
        border-radius: 50%;
        background: var(--pm-teal);
    }
    .pm-tests li[hidden] { display: none; }

    /* Tests you can tap for a plain-language definition */
    .pm-test {
        display: inline; padding: 0; border: 0; background: none;
        font: inherit; color: inherit; text-align: left; cursor: pointer;
    }
    .pm-test svg { width: 15px; height: 15px; margin-left: .3rem; vertical-align: -2px; color: #a3b0c0; transition: color .12s ease; }
    .pm-test:hover .pm-test-label { color: var(--pm-blue); text-decoration: underline; text-underline-offset: 3px; }
    .pm-test:hover svg, .pm-test[aria-expanded="true"] svg { color: var(--pm-blue); }
    .pm-test[aria-expanded="true"] .pm-test-label { color: var(--pm-blue); font-weight: 600; }
    .pm-test:focus-visible { outline: 3px solid var(--pm-teal); outline-offset: 2px; border-radius: 4px; }
    /* Definition card: grows open (0fr -> 1fr rows), card fades and lifts in,
       a caret points at the test that was tapped. */
    .pm-def {
        grid-column: 2; display: grid; grid-template-rows: 0fr; opacity: 0;
        transition: grid-template-rows .32s cubic-bezier(.23, 1, .32, 1), opacity .2s ease;
    }
    .pm-def[hidden] { display: none; }
    .pm-def.is-open { grid-template-rows: 1fr; opacity: 1; }
    .pm-def-clip { min-height: 0; overflow: hidden; padding: 9px 2px 4px; margin: -9px -2px -4px; }
    .pm-def-card {
        position: relative; display: flex; align-items: flex-start; gap: .875rem;
        padding: 1rem 1rem 1.05rem; border: 1px solid #d6e2f8; border-radius: 12px;
        background: linear-gradient(180deg, #f3f7fe 0%, #fff 100%);
        box-shadow: 0 12px 28px -20px rgba(10, 43, 78, .45);
        transform: translateY(-6px); transition: transform .32s cubic-bezier(.23, 1, .32, 1);
    }
    .pm-def.is-open .pm-def-card { transform: none; }
    .pm-def-card::before {   /* caret */
        content: ""; position: absolute; top: -7px; left: var(--caret-x, 1.5rem);
        width: 12px; height: 12px; margin-left: -6px; transform: rotate(45deg);
        border: 1px solid #d6e2f8; border-right: 0; border-bottom: 0; border-radius: 3px 0 0 0;
        background: #f3f7fe; transition: left .28s cubic-bezier(.23, 1, .32, 1);
    }
    .pm-def-icon {
        display: grid; place-items: center; flex: none; width: 36px; height: 36px; border-radius: 10px;
        background: var(--pm-blue); color: #fff; box-shadow: 0 6px 14px -8px rgba(1, 72, 202, .8);
    }
    .pm-def-icon svg { width: 18px; height: 18px; }
    .pm-def-body { flex: 1; min-width: 0; }
    .pm-def-body.is-swap { animation: pmDefSwap .24s cubic-bezier(.23, 1, .32, 1); }
    .pm-def strong { display: block; color: var(--pm-ink); font-size: 1rem; font-weight: 700; line-height: 1.3; }
    .pm-def-full {
        display: block; margin-top: .15rem; font-size: .8125rem; font-weight: 600; letter-spacing: .01em;
        color: var(--pm-blue);
    }
    .pm-def-full:empty { display: none; }
    .pm-def p { margin: .5rem 0 0; font-size: .9375rem; line-height: 1.6; color: var(--pm-text); max-width: 68ch; }
    .pm-def-close {
        display: grid; place-items: center; flex-shrink: 0; width: 32px; height: 32px; margin: -.35rem -.4rem 0 0;
        border: 0; border-radius: 50%; background: transparent; color: var(--pm-muted); cursor: pointer;
        transition: background-color .15s ease, color .15s ease, transform .15s ease;
    }
    .pm-def-close:hover { background: rgba(1, 72, 202, .08); color: var(--pm-ink); }
    .pm-def-close:active { transform: scale(.92); }
    .pm-def-close:focus-visible { outline: 3px solid var(--pm-teal); outline-offset: 1px; }
    .pm-def-close svg { width: 16px; height: 16px; }
    @keyframes pmDefSwap { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }
    @media (prefers-reduced-motion: reduce) {
        .pm-def, .pm-def-card, .pm-def-card::before { transition: none; }
        .pm-def-card { transform: none; }
        .pm-def-body.is-swap { animation: none; }
    }
    .pm-tip {
        display: flex; gap: .625rem; align-items: flex-start; margin: 0 0 1rem;
        padding: .875rem 1rem; border-radius: var(--pm-radius); background: var(--pm-blue-soft);
        font-size: .9375rem; line-height: 1.5; color: var(--pm-text);
    }
    .pm-tip svg { width: 18px; height: 18px; flex-shrink: 0; margin-top: 2px; color: var(--pm-blue); }
    .pm-tip strong { color: var(--pm-ink); }
    .pm .pm-tel { color: inherit; font-weight: 600; white-space: nowrap; text-underline-offset: 2px; }
    @media (max-width: 767.98px) {
        .pm-def { margin: 0 1.125rem 1.125rem; }
        .pm-group.is-collapsed .pm-def { display: none; }
    }
    .pm-tests mark { padding: 0 2px; background: var(--pm-teal-soft); color: var(--pm-ink); border-radius: 3px; font-weight: 600; }

    /* Phones: categories become an accordion to cut scrolling */
    @media (max-width: 767.98px) {
        .pm-panel-head { padding: 1rem 1.125rem; }
        .pm-panel-tools { display: flex; gap: .25rem; }
        .pm-panel-tools button {
            min-height: 36px;
            padding: 0 .625rem;
            border: 0;
            border-radius: 6px;
            background: transparent;
            font: inherit;
            font-size: .875rem;
            font-weight: 600;
            color: var(--pm-blue);
            cursor: pointer;
        }
        .pm-panel-tools button:hover { background: var(--pm-blue-soft); }
        .pm-group { display: block; padding: 0; }
        .pm-group-toggle {
            display: flex;
            align-items: center;
            gap: .75rem;
            min-height: 56px;
            padding: .75rem 1.125rem;
            cursor: pointer;
        }
        .pm-group-toggle:focus-visible { outline: 3px solid var(--pm-teal); outline-offset: -3px; }
        .pm-group-toggle:active { background: var(--pm-page); }
        .pm-group-toggle .pm-group-name { flex: 1; }
        .pm-group-toggle .pm-group-count {
            display: inline-block;
            margin: 0;
            padding: .15rem .5rem;
            border-radius: 999px;
            background: var(--pm-page);
            font-size: .75rem;
        }
        .pm-group-toggle .pm-chevron {
            display: block;
            width: 18px; height: 18px;
            color: var(--pm-muted);
            transition: transform .2s ease;
        }
        .pm-group:not(.is-collapsed) .pm-chevron { transform: rotate(180deg); }
        .pm-tests {
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: .625rem 1rem;
            padding: 0 1.125rem 1.125rem;
        }
        .pm-group.is-collapsed .pm-tests { display: none; }
        .pm-panel.is-searching .pm-group.is-collapsed .pm-tests { display: grid; }
        .pm-panel.is-searching .pm-chevron { visibility: hidden; }
    }
    @media (max-width: 359.98px) {
        .pm-tests { grid-template-columns: 1fr; }
    }

    .pm-empty { padding: 2.5rem 1.5rem; text-align: center; color: var(--pm-muted); }
    .pm-empty[hidden] { display: none; }
    .pm-empty strong { display: block; margin-bottom: .25rem; font-size: 1.0625rem; color: var(--pm-ink); }
    .pm-empty p { margin: 0 0 1rem; }

    .pm-cta-band {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 1rem 1.5rem;
        margin-top: 1.5rem;
        padding: 1.25rem 1.5rem;
        border-radius: 12px;
        background: var(--pm-ink);
        color: rgba(255,255,255,.82);
    }
    .pm-cta-band strong { display: block; margin-bottom: .125rem; font-size: 1.0625rem; color: #fff; }
    .pm-cta-band p { margin: 0; max-width: 38em; font-size: .9375rem; line-height: 1.5; }
    @media (max-width: 575.98px) {
        .pm-cta-band { padding: 1.25rem; }
        .pm-cta-band .pm-btn { width: 100%; }
    }

    /* =========================================================
       Have an appointment with us: the clinic photo, a title, and a
       two-panel card that overlaps the photo (what you need on the
       left, the step-by-step on the right)
       ========================================================= */
    .pm-start { background: var(--pm-white); scroll-margin-top: var(--pm-nav-h); }
    .pm-start-band {
        position: relative;
        padding: clamp(3.5rem, 8vw, 5.5rem) 0 clamp(10rem, 18vw, 13.5rem);
        text-align: center;
        color: #fff;
        background:
            linear-gradient(180deg, rgba(10,43,78,.84) 0%, rgba(12,58,104,.76) 60%, rgba(1,72,202,.58) 100%),
            url('<?= base_url() ?>assets/images/bg.png') center 42% / cover no-repeat;
    }
    /* White sweep that rises to the right, behind the card */
    .pm-start-band::after {
        content: "";
        position: absolute; left: 0; right: 0; bottom: -1px;
        height: clamp(4.5rem, 10vw, 8rem);
        background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 1440 120' preserveAspectRatio='none'%3E%3Cpath fill='%23ffffff' d='M0 120V98C340 116 880 82 1440 6V120Z'/%3E%3C/svg%3E") center bottom / 100% 100% no-repeat;
        pointer-events: none;
    }
    .pm .pm-start-title {
        margin: 0 0 .85rem;
        font-size: clamp(2rem, 5vw, 3rem);
        font-weight: 700;
        line-height: 1.1;
        letter-spacing: -.025em;
        color: #fff;
        text-wrap: balance;
    }
    .pm .pm-start-link { display: inline-flex; align-items: center; gap: .35rem; min-height: 44px; margin-top: 1rem; font-weight: 600; color: #fff; text-decoration: underline; text-decoration-color: rgba(255,255,255,.45); text-underline-offset: 4px; }
    .pm .pm-start-link:hover { text-decoration-color: #fff; }
    .pm-start-link svg { width: 16px; height: 16px; }
    .pm-start-sub { margin: 0 auto; max-width: 34em; font-size: clamp(1rem, 2vw, 1.1875rem); line-height: 1.6; color: rgba(255,255,255,.88); }

    .pm-start-body { position: relative; z-index: 2; margin-top: calc(-1 * clamp(7rem, 13vw, 10rem)); padding-bottom: clamp(3.5rem, 8vw, 5.5rem); }
    .pm-start-card {
        display: grid;
        grid-template-columns: minmax(0, .8fr) minmax(0, 1.2fr);
        overflow: hidden;
        border-radius: 15px;
        background: var(--pm-white);
        box-shadow: 0 32px 70px -30px rgba(10,43,78,.4), 0 0 0 1px var(--pm-line);
    }
    .pm-start-aside { display: flex; flex-direction: column; padding: 0; background: var(--pm-page); }
    .pm-start-main  { padding: clamp(1.5rem, 3.2vw, 2.5rem); }
    .pm-start-card .pm-start-main h3 { margin-bottom: 1.25rem; }
    .pm-start-card h3 { margin: 0 0 .6rem; font-size: clamp(1.375rem, 2.4vw, 1.625rem); font-weight: 700; letter-spacing: -.015em; }
    .pm-start-lead { margin: 0 0 1.5rem; font-size: .9375rem; line-height: 1.6; color: var(--pm-muted); }

    /* Need any help? Three contact columns, then the photo + map */
    .pm-help { margin: 0; padding: clamp(1.5rem, 3.2vw, 2.5rem) clamp(1.5rem, 3.2vw, 2.5rem) 1.6rem; }
    .pm .pm-help-title { margin: 0 0 .4rem; font-size: clamp(1.375rem, 2.4vw, 1.625rem); font-weight: 700; letter-spacing: -.01em; color: var(--pm-ink); text-transform: none; }
    .pm-help-sub { margin: 0 0 1.15rem; font-size: .875rem; line-height: 1.55; color: var(--pm-muted); }
    .pm-help-cols { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.35fr) minmax(0, 1fr); gap: 1rem; margin: 0; padding: 0; list-style: none; }
    .pm-help-cols li { display: flex; flex-direction: column; align-items: flex-start; gap: .6rem; min-width: 0; }
    .pm-help-ic { display: grid; place-items: center; width: 2.5rem; height: 2.5rem; border-radius: 50%; background: var(--pm-blue); color: #fff; }
    .pm-help-ic svg { width: 18px; height: 18px; }
    .pm .pm-help-cols a { font-size: .8125rem; font-weight: 600; line-height: 1.45; color: var(--pm-text); text-decoration: none; overflow-wrap: break-word; }
    .pm .pm-help-cols a:hover { color: var(--pm-blue); text-decoration: underline; text-underline-offset: 3px; }

    /* Photo of the building stacked on the map, edge to edge, filling the rest of the column */
    .pm-place { position: relative; display: flex; flex-direction: column; flex: 1 1 auto; margin: 0; }
    .pm-place-photo {
        position: relative; margin: 0; aspect-ratio: 2 / 1; overflow: hidden;
        background: var(--pm-blue-soft);
    }
    .pm-place-photo img { display: block; width: 100%; height: 100%; object-fit: cover; object-position: 40% 60%; transition: transform .6s cubic-bezier(.23, 1, .32, 1); }
    .pm-place:hover .pm-place-photo img { transform: scale(1.03); }
    .pm-place-photo::after {   /* soft fade so the tag reads on any part of the photo */
        content: ""; position: absolute; inset: auto 0 0; height: 55%;
        background: linear-gradient(to top, rgba(10, 43, 78, .55), transparent);
    }
    .pm-place-photo figcaption { position: absolute; z-index: 1; left: .75rem; bottom: .7rem; right: .75rem; }
    .pm-place-tag {
        display: inline-flex; align-items: center; gap: .4rem; padding: .4rem .75rem .4rem .6rem;
        border-radius: 999px; background: rgba(255, 255, 255, .94); color: var(--pm-ink);
        font-size: .8125rem; font-weight: 600; box-shadow: 0 6px 16px -8px rgba(10, 43, 78, .5);
        backdrop-filter: blur(6px);
    }
    .pm-place-tag svg { width: 14px; height: 14px; color: #0f9c84; }
    .pm-place-hit { position: absolute; inset: 0; z-index: 2; }
    .pm-map {
        position: relative; flex: 1 1 auto; min-height: 240px; overflow: hidden;
        background: var(--pm-blue-soft);
    }
    @media (prefers-reduced-motion: reduce) { .pm-place-photo img { transition: none; } .pm-place:hover .pm-place-photo img { transform: none; } }
    .pm-map iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; pointer-events: none; }
    /* The whole map is one link to the clinic in Google Maps */
    .pm-map-link { position: absolute; inset: 0; z-index: 1; display: flex; align-items: flex-end; justify-content: flex-start; padding: .75rem; text-decoration: none; }
    .pm-map-link:focus-visible { outline: 3px solid var(--pm-teal); outline-offset: -3px; }
    .pm-map-chip {
        display: inline-flex; align-items: center; gap: .4rem;
        padding: .5rem .85rem; border-radius: 999px;
        background: #fff; color: var(--pm-ink); font-size: .8125rem; font-weight: 600;
        box-shadow: 0 6px 16px -6px rgba(10,43,78,.35);
        transition: background-color .15s ease, color .15s ease, transform .2s ease;
    }
    .pm-map-chip svg { width: 15px; height: 15px; color: var(--pm-blue); }
    .pm-map-link:hover .pm-map-chip { background: var(--pm-blue); color: #fff; transform: translateY(-1px); }
    .pm-map-link:hover .pm-map-chip svg { color: #fff; }
    @media (max-width: 420px) { .pm-help-cols { grid-template-columns: 1fr; } .pm-help-cols li { flex-direction: row; align-items: center; } }

    /* Step by step */
    .pm-st-signed { display: flex; gap: .6rem; align-items: flex-start; margin: 0 0 1.4rem; padding: .8rem 1rem; border-radius: 14px; background: var(--pm-teal-soft); color: #0f5e58; font-size: .9375rem; line-height: 1.5; }
    .pm-st-signed svg { width: 18px; height: 18px; flex: none; margin-top: 2px; stroke-width: 3; }
    .pm-st-group + .pm-st-group { margin-top: 1.6rem; }
    .pm .pm-st-group h4 { margin: 0 0 .95rem; font-size: .8125rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--pm-muted); }
    .pm-st { margin: 0; padding: 0; list-style: none; }
    .pm-st li { position: relative; display: grid; grid-template-columns: 2.25rem 1fr; gap: .9rem; padding-bottom: 1.2rem; }
    .pm-st li:last-child { padding-bottom: 0; }
    .pm-st li:not(:last-child)::after { content: ""; position: absolute; left: calc(1.125rem - 1px); top: 2.5rem; bottom: .35rem; width: 2px; background: var(--pm-line); }
    .pm-st-dot { display: grid; place-items: center; width: 2.25rem; height: 2.25rem; border-radius: 50%; background: var(--pm-blue-soft); color: var(--pm-blue); font-weight: 700; font-size: .9375rem; font-variant-numeric: tabular-nums; }
    .pm-st-group--first .pm-st-dot { background: var(--pm-blue); color: #fff; }
    .pm-st li.is-done .pm-st-dot { background: var(--pm-teal); color: var(--pm-ink); }
    .pm-st-dot svg { width: 16px; height: 16px; stroke-width: 3; }
    .pm-st b { display: block; margin-top: .3rem; font-size: 1rem; line-height: 1.35; color: var(--pm-ink); }
    .pm-st li > div > span { display: block; margin-top: .2rem; font-size: .9375rem; line-height: 1.6; color: var(--pm-muted); }
    .pm-st small { display: block; margin-top: .6rem; padding: .6rem .8rem; border-radius: 12px; background: var(--pm-teal-soft); font-size: .875rem; line-height: 1.5; color: #0f766e; }
    .pm-st-note { margin: 1.6rem 0 0; padding: .85rem 1rem; border-radius: 14px; background: var(--pm-page); font-size: .875rem; line-height: 1.6; color: var(--pm-text); }
    .pm-st-actions { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-top: 1.5rem; }

    @media (max-width: 991.98px) {
        .pm-start-card { grid-template-columns: 1fr; }
        .pm-start-main { order: -1; }
    }
    @media (max-width: 575.98px) {
        .pm-start-card { border-radius:10px}
        .pm-st-actions .pm-btn { width: 100%; }
    }

    /* =========================================================
       Footer
       ========================================================= */
    .pm-footer { padding: 2.5rem 0 1.5rem; background: var(--pm-ink); color: rgba(255,255,255,.75); font-size: .9375rem; }
    .pm-footer .pm-footer-grid {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 1.5rem 3rem;
        padding-bottom: 1.5rem;
        border-bottom: 1px solid rgba(255,255,255,.12);
    }
    .pm-footer .pm-footer-name { display: block; margin-bottom: .25rem; font-size: 1.0625rem; font-weight: 700; color: #fff; }
    .pm-footer a { color: #fff; text-decoration: none; }
    .pm-footer a:hover { text-decoration: underline; text-underline-offset: 3px; }
    .pm-footer ul { display: flex; flex-wrap: wrap; gap: .25rem 1.5rem; margin: 0; padding: 0; list-style: none; }
    .pm-footer ul a { display: inline-flex; align-items: center; min-height: 44px; }
    .pm-footer .pm-legal { margin: 1.25rem 0 0; font-size: .8125rem; color: rgba(255,255,255,.6); }

    /* =========================================================
       Mobile bottom booking bar
       ========================================================= */
    .pm-mobile-bar { display: none; }
    @media (max-width: 767.98px) {
        .pm { padding-bottom: calc(var(--pm-bar-h) + env(safe-area-inset-bottom, 0px)); }
        .pm-mobile-bar {
            position: fixed;
            left: 0; right: 0; bottom: 0;
            z-index: 1040;
            display: block;
            padding: .75rem 1rem calc(.75rem + env(safe-area-inset-bottom, 0px));
            background: rgba(255,255,255,.96);
            -webkit-backdrop-filter: blur(10px);
            backdrop-filter: blur(10px);
            border-top: 1px solid var(--pm-line);
            box-shadow: 0 -4px 16px rgba(10,43,78,.06);
            transition: transform .25s ease;
        }
        .pm-mobile-bar.is-hidden { transform: translateY(110%); }
    }

    @media (prefers-reduced-motion: reduce) {
        .pm *, .pm *::before, .pm *::after { transition: none !important; }
    }
</style>

<?php
/* Small inline icons so the page doesn't depend on an icon font version */
$icon = [
    'pin'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>',
    'cal'     => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>',
    'down'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>',
    'search'  => '<svg class="pm-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>',
    'x'       => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>',
    'flask'   => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 3h6M10 3v6L4.5 18.5A2 2 0 0 0 6.2 21.5h11.6a2 2 0 0 0 1.7-3L14 9V3"/><path d="M7 15h10"/></svg>',
    'scan'    => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><path d="M12 8v8M9 10h6M9 14h6"/></svg>',
];
$icon['info'] = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>';
$icon['tag'] = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>';
$icon['list'] = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 6h11M9 12h11M9 18h11M4.5 6h.01M4.5 12h.01M4.5 18h.01"/></svg>';
$peso     = static fn ($n) => '₱' . number_format((float) $n, 2);
$tabIcon  = ['lab' => $icon['flask'], 'xray' => $icon['scan']];
$tabLabel = ['lab' => 'Laboratory', 'xray' => 'X-ray'];
?>

<div class="pm">

    <!-- Navbar -->
    <nav class="pm-nav" id="pmNav" aria-label="Main">
        <div class="container pm-nav-inner">
            <a class="pm-brand" href="<?= base_url() ?>">
                <img src="<?= base_url() ?>assets/images/logo4.png" alt="">
                <span>
                    <span class="pm-brand-name">PolyMedic</span>
                    <span class="pm-brand-tag">Diagnostic &amp; Laboratory Center</span>
                </span>
            </a>
            <ul class="pm-nav-menu">
                <li><a href="#Tutorial">How to book</a></li>
                <li><a href="#Services">Tests &amp; prices</a></li>
                <li><a href="tel:<?= esc(preg_replace('/[^0-9+]/', '', config('Clinic')->phone), 'attr') ?>">Call us</a></li>
            </ul>
            <div class="pm-nav-right">
                <?php if (! empty($account)): ?>
                    <a class="pm-account" href="<?= site_url('appointment/my') ?>" title="My appointments">
                        <span class="pm-account-avatar" aria-hidden="true"><?= esc(mb_strtoupper(mb_substr($account['full_name'] ?: $account['email'], 0, 1))) ?></span>
                        <span class="pm-account-text">
                            <span class="pm-account-email"><?= esc($account['email']) ?></span>
                            <span class="pm-account-sub">My appointments</span>
                        </span>
                    </a>
                <?php else: ?>
                    <a class="pm-nav-signin" href="<?= site_url('appointment/account?tab=signin') ?>">Sign in</a>
                    <a class="pm-btn pm-btn-primary pm-btn-sm" href="<?= site_url('appointment/account') ?>">Create account</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>
    <script>
    /* Header sits clear over the photo at the top of the page, and turns into
       the solid white bar once you scroll. Without JS it simply stays solid. */
    (function () {
        var nav = document.getElementById('pmNav');
        if (!nav) return;
        nav.classList.add('is-over');
        var set = function () { nav.classList.toggle('is-solid', window.scrollY > 24); };
        window.addEventListener('scroll', set, { passive: true });
        set();
    })();
    </script>

    <!-- Have an appointment with us -->
    <?php
    $ps = static fn (string $d) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
    $sIc = [
        'mail'  => $ps('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>'),
        'phone' => $ps('<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>'),
        'id'    => $ps('<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.6-1.5 1.8-2 3-2s2.4.5 3 2M14 10h4M14 14h3"/>'),
        'check' => $ps('<path d="M20 6 9 17l-5-5"/>'),
    ];
    $signedIn = ! empty($account);
    $codeMins = (int) \App\Models\PatientAccountModel::CODE_TTL;
    $telRaw   = preg_replace('/[^0-9+]/', '', config('Clinic')->phone);
    $stepGroups = [
        [
            'title' => 'First, your account (only once)', 'first' => true, 'start' => 1, 'steps' => [
                ['Create your account', 'Tap Create account. Type your name, mobile number, Gmail address and a password.', ''],
                ['Verify with the code sent to your Gmail', 'We email you a 6-digit code. Open the email, then type the code on the screen. It works for ' . $codeMins . ' minutes.', 'No email yet? Check your Spam or Promotions folder, or tap Send a new code.'],
            ],
        ],
        [
            'title' => 'Then, your appointment', 'first' => false, 'start' => 3, 'steps' => [
                ['Choose your tests', 'Pick from the laboratory and X-ray lists. You can choose from both.', ''],
                ['Pick a date and time', 'Open times are shown. Full or closed ones are greyed out.', ''],
                ['Check and confirm', 'Review your details and the total, then confirm. You pay at the clinic, not online.', ''],
            ],
        ],
    ];
    ?>
    <section id="Tutorial" class="pm-start" aria-labelledby="pmStartTitle">
        <div class="pm-start-band">
            <div class="container">
                <h1 class="pm-start-title" id="pmStartTitle">Have An Appointment With Us</h1>
                <p class="pm-start-sub">Create a free account with your Gmail first, then book your lab test or <span style="white-space:nowrap">X-ray</span> in a few minutes.</p>
                <a class="pm-start-link" href="#Services">See all tests and prices<?= $icon['down'] ?></a>
            </div>
        </div>

        <div class="pm-start-body">
            <div class="container">
                <div class="pm-start-card">

                    <aside class="pm-start-aside" aria-labelledby="pmHelpTitle">
                        <div class="pm-help">
                            <h3 class="pm-help-title" id="pmHelpTitle">Need any help?</h3>
                            <p class="pm-help-sub">Call or message us, or drop by the clinic. We'll help you book.</p>
                            <ul class="pm-help-cols">
                                <li>
                                    <span class="pm-help-ic"><?= $sIc['phone'] ?></span>
                                    <a href="tel:<?= esc($telRaw, 'attr') ?>"><?= esc(config('Clinic')->phone) ?></a>
                                </li>
                                <li>
                                    <span class="pm-help-ic"><?= $sIc['mail'] ?></span>
                                    <a href="mailto:<?= esc(config('Clinic')->email, 'attr') ?>"><?= esc(config('Clinic')->email) ?></a>
                                </li>
                                <li>
                                    <span class="pm-help-ic"><?= $icon['pin'] ?></span>
                                    <a href="<?= $mapUrl ?>" target="_blank" rel="noopener">Gov. Gutierrez Ave, Cotabato City</a>
                                </li>
                            </ul>
                        </div>

                        <!-- Where we are: the building, then a live map (a click opens Google Maps) -->
                        <div class="pm-place">
                        <figure class="pm-place-photo">
                            <img src="<?= base_url('assets/images/clinic-front.jpg') ?>" width="1000" height="494" loading="lazy"
                                 alt="Front of the PolyMedic building, a mint-green three-storey building on Gov. Gutierrez Avenue">
                            <figcaption>
                                <span class="pm-place-tag"><?= $icon['pin'] ?>Look for the mint-green building</span>
                            </figcaption>
                            <a class="pm-place-hit" href="<?= $mapUrl ?>" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true"></a>
                        </figure>
                        <div class="pm-map">
                            <iframe title="Map showing PolyMedic on Governor Gutierrez Avenue, Cotabato City"
                                    src="https://www.google.com/maps?q=7.1978031,124.2438313&amp;z=16&amp;output=embed"
                                    loading="lazy" referrerpolicy="no-referrer-when-downgrade" tabindex="-1" aria-hidden="true"></iframe>
                            <a class="pm-map-link" href="<?= $mapUrl ?>" target="_blank" rel="noopener" aria-label="Open PolyMedic's location in Google Maps (opens in a new tab)">
                                <span class="pm-map-chip"><?= $icon['pin'] ?>Open in Google Maps</span>
                            </a>
                        </div>
                        </div>
                    </aside>

                    <div class="pm-start-main">
                        <h3>How to book, step by step</h3>

                        <?php if ($signedIn): ?>
                            <p class="pm-st-signed"><?= $sIc['check'] ?><span>You're signed in as <strong><?= esc($account['email']) ?></strong>. Your account is ready, so you can go straight to choosing your tests.</span></p>
                        <?php endif; ?>

                        <?php foreach ($stepGroups as $g): ?>
                            <div class="pm-st-group<?= $g['first'] ? ' pm-st-group--first' : '' ?>">
                                <h4><?= esc($g['title']) ?></h4>
                                <ol class="pm-st" start="<?= (int) $g['start'] ?>">
                                    <?php foreach ($g['steps'] as $i => $s):
                                        $n    = $g['start'] + $i;
                                        $done = $signedIn && $g['first'];
                                    ?>
                                        <li<?= $done ? ' class="is-done"' : '' ?>>
                                            <span class="pm-st-dot" aria-hidden="true"><?= $done ? $sIc['check'] : $n ?></span>
                                            <div>
                                                <b><?= esc($s[0]) ?><?= $done ? ' <span class="visually-hidden">(done)</span>' : '' ?></b>
                                                <span><?= esc($s[1]) ?></span>
                                                <?php if ($s[2] !== '' && ! $signedIn): ?><small><?= esc($s[2]) ?></small><?php endif; ?>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>
                            </div>
                        <?php endforeach; ?>

                        <p class="pm-st-note">You can hold one appointment at a time. After your visit, you can book again once your results are ready.</p>

                        <div class="pm-st-actions">
                            <?php if ($signedIn): ?>
                                <a class="pm-btn pm-btn-primary" href="<?= $bookUrl ?>"><?= $icon['cal'] ?>Book appointment</a>
                                <a class="pm-btn pm-btn-outline" href="<?= site_url('appointment/my') ?>">My appointments</a>
                            <?php else: ?>
                                <a class="pm-btn pm-btn-primary" href="<?= site_url('appointment/account') ?>"><?= $sIc['mail'] ?>Create account</a>
                                <a class="pm-btn pm-btn-outline" href="<?= site_url('appointment/account?tab=signin') ?>">I already have an account</a>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </section>

    <!-- Services -->
    <section id="Services" class="pm-services">
        <div class="container">
            <div class="pm-section-head">
                <h2>Tests and services</h2>
                <p>Every laboratory test and X-ray we offer. Search by name or abbreviation, like CBC or chest.</p>
            </div>

            <div class="pm-toolbar">
                <div class="pm-tabs" role="tablist" aria-label="Service type">
                    <?php $first = true; foreach ($services as $key => $panel): ?>
                        <button type="button" class="pm-tab" role="tab"
                                id="tab-<?= $key ?>"
                                aria-controls="panel-<?= $key ?>"
                                aria-selected="<?= $first ? 'true' : 'false' ?>"
                                tabindex="<?= $first ? '0' : '-1' ?>">
                            <?= $tabIcon[$key] ?>
                            <?= $tabLabel[$key] ?>
                            <span class="pm-count" data-count-for="<?= $key ?>"><?= $countTests($panel) ?></span>
                        </button>
                    <?php $first = false; endforeach; ?>
                </div>

                <div class="pm-toolbar-end">
                    <div class="pm-search">
                        <label for="pmTestSearch" class="visually-hidden">Search tests</label>
                        <?= $icon['search'] ?>
                        <input type="search" id="pmTestSearch" placeholder="Search tests" autocomplete="off" enterkeyhint="search">
                        <button type="button" class="pm-search-clear" aria-label="Clear search" hidden><?= $icon['x'] ?></button>
                    </div>
                    <div class="pm-view" role="group" aria-label="Show">
                        <button type="button" class="pm-view-btn" data-view="services" aria-pressed="true"><?= $icon['list'] ?>Services</button>
                        <button type="button" class="pm-view-btn" data-view="prices" aria-pressed="false"><?= $icon['tag'] ?>Prices</button>
                    </div>
                </div>
            </div>

            <p class="pm-tip" data-view-only="services">
                <?= $icon['info'] ?>
                <span><strong>Not sure which test you need?</strong> Tap a test to read what it is and what it's for. Follow your doctor's request, and do a little research first before choosing. Still unsure? Call us at <a class="pm-tel" href="tel:<?= esc(preg_replace('/[^0-9+]/', '', config('Clinic')->phone), 'attr') ?>"><?= esc(config('Clinic')->phone) ?></a>.</span>
            </p>

            <?php $first = true; foreach ($services as $key => $panel): ?>
                <div class="pm-panel" id="panel-<?= $key ?>" role="tabpanel" aria-labelledby="tab-<?= $key ?>" data-key="<?= $key ?>" <?= $first ? '' : 'hidden' ?>>
                    <div class="pm-panel-head">
                        <div>
                            <h3><?= esc($panel['title']) ?></h3>
                            <p><?= esc($panel['subtitle']) ?></p>
                        </div>
                        <div class="pm-panel-tools">
                            <button type="button" data-expand="all">Expand all</button>
                            <button type="button" data-expand="none">Collapse all</button>
                        </div>
                    </div>

                    <?php foreach ($panel['groups'] as $i => $group):
                        $gid = $key . '-g' . $i;
                        $n   = count($group['tests']); ?>
                        <div class="pm-group<?= $i === 0 ? '' : ' is-collapsed' ?>">
                            <h4>
                                <button type="button" class="pm-group-toggle" aria-controls="<?= $gid ?>">
                                    <span class="pm-group-name"><?= esc($group['name']) ?></span>
                                    <span class="pm-group-count" data-group-count><?= $n ?> <?= $n === 1 ? 'test' : 'tests' ?></span>
                                    <span class="pm-chevron"><?= $icon['down'] ?></span>
                                </button>
                            </h4>
                            <ul class="pm-tests" id="<?= $gid ?>">
                                <?php foreach ($group['tests'] as $test): $def = $infoFor($test); ?>
                                    <li data-name="<?= esc($test) ?>">
                                        <?php if ($def !== ''): ?>
                                            <button type="button" class="pm-test" aria-expanded="false" aria-controls="<?= $gid ?>-def"
                                                    data-def="<?= esc($def, 'attr') ?>"
                                                    data-full="<?= esc(service_full_name($test), 'attr') ?>"><span class="pm-test-label"><?= esc($test) ?></span><?= $icon['info'] ?></button>
                                        <?php else: ?>
                                            <span class="pm-test-label"><?= esc($test) ?></span>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <div class="pm-def" id="<?= $gid ?>-def" role="region" aria-live="polite" hidden>
                                <div class="pm-def-clip">
                                    <div class="pm-def-card">
                                        <span class="pm-def-icon"><?= $icon['info'] ?></span>
                                        <div class="pm-def-body">
                                            <strong data-def-title></strong>
                                            <span class="pm-def-full" data-def-full></span>
                                            <p data-def-text></p>
                                        </div>
                                        <button type="button" class="pm-def-close" aria-label="Close"><?= $icon['x'] ?></button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <div class="pm-empty" hidden>
                        <strong>No matching tests</strong>
                        <p>Check the spelling or try a shorter term.</p>
                        <button type="button" class="pm-btn pm-btn-outline pm-btn-sm pm-empty-switch" hidden></button>
                    </div>
                </div>
            <?php $first = false; endforeach; ?>

            <!-- Prices view: every active service and its price, from Admin > Services.
                 Same tabs and search as the services view; one view shows at a time. -->
            <?php foreach (array_keys($services) as $key): $rows = $priceList[$key] ?? []; ?>
                <div class="pm-panel pm-price-panel" id="prices-<?= $key ?>" role="tabpanel" aria-labelledby="tab-<?= $key ?>" data-key="<?= $key ?>" hidden>
                    <div class="pm-panel-head">
                        <div>
                            <h3><?= $tabLabel[$key] ?> prices</h3>
                            <p>Price per test. A <?= $peso(config('Clinic')->consultationFee) ?> consultation fee is added to every visit. Pay at the clinic.</p>
                        </div>
                    </div>

                    <?php if ($rows): ?>
                        <table class="pm-price-table">
                            <thead><tr><th scope="col">Service</th><th scope="col">Price</th></tr></thead>
                            <tbody>
                                <?php foreach ($rows as $row): ?>
                                    <tr data-name="<?= esc($row['name'], 'attr') ?>">
                                        <td class="pm-price-name"><?= esc($row['name']) ?></td>
                                        <td><?= $peso($row['charge']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>

                    <div class="pm-empty" <?= $rows ? 'hidden' : '' ?>>
                        <?php if ($rows): ?>
                            <strong>No matching services</strong>
                            <p>Check the spelling or try a shorter term.</p>
                            <button type="button" class="pm-btn pm-btn-outline pm-btn-sm pm-empty-switch" hidden></button>
                        <?php else: ?>
                            <strong>No <?= strtolower($tabLabel[$key]) ?> prices listed right now</strong>
                            <p>Please ask our front desk on your visit.</p>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="pm-cta-band">
                <div>
                    <strong>Don't see your test?</strong>
                    <p>Bring your doctor's request on your visit and our staff will confirm if we can run it.</p>
                </div>
                <a class="pm-btn pm-btn-inverse" href="<?= $bookUrl ?>"><?= $icon['cal'] ?>Book appointment</a>
            </div>
        </div>
    </section>


    <footer class="pm-footer">
        <div class="container">
            <div class="pm-footer-grid">
                <div>
                    <span class="pm-footer-name">PolyMedic</span>
                    Diagnostic &amp; Laboratory Center<br>
                    <a href="<?= $mapUrl ?>" target="_blank" rel="noopener">Governor Gutierrez Ave, Cotabato City 9600</a>
                </div>
                <ul>
                    <li><a href="#Services">Tests and services</a></li>
                    <li><a href="#Tutorial">How it works</a></li>
                    <li><a href="<?= $bookUrl ?>">Book appointment</a></li>
                </ul>
            </div>
            <p class="pm-legal">&copy; <?= date('Y') ?> PolyMedic Diagnostic &amp; Laboratory Center. All rights reserved.</p>
        </div>
    </footer>

    <!-- Phones only: booking button always within thumb reach -->
    <div class="pm-mobile-bar" id="pmMobileBar">
        <a class="pm-btn pm-btn-primary pm-btn-block" href="<?= $bookUrl ?>"><?= $icon['cal'] ?>Book appointment</a>
    </div>

</div>

<script>
(function () {
    var $  = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

    var tabs   = $$('.pm-tab');
    var panels = $$('.pm-panel:not(.pm-price-panel)');
    var pricePanels = $$('.pm-price-panel');
    var viewBtns = $$('.pm-view-btn');
    var search = $('#pmTestSearch');
    var clear  = $('.pm-search-clear');
    var mobile = window.matchMedia('(max-width: 767.98px)');
    var label  = { lab: 'Laboratory', xray: 'X-ray' };
    var view   = 'services';                    // 'services' | 'prices'
    var totals = { services: {}, prices: {} };  // search matches per department
    if (!tabs.length || !search) return;

    /* ---------- Tabs (the department tab shows that department in the current view) ---------- */
    function panelFor(key, v) {
        return document.getElementById((v === 'prices' ? 'prices-' : 'panel-') + key);
    }
    function selectTab(tab, focus) {
        tabs.forEach(function (t) {
            var on  = t === tab;
            var key = t.id.replace('tab-', '');
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
            t.setAttribute('aria-controls', panelFor(key, view).id);
            panelFor(key, 'services').hidden = !(on && view === 'services');
            panelFor(key, 'prices').hidden   = !(on && view === 'prices');
        });
        if (focus) tab.focus();
    }
    function currentTab() {
        return tabs.filter(function (t) { return t.getAttribute('aria-selected') === 'true'; })[0] || tabs[0];
    }

    /* ---------- Services | Prices switch: one view at a time ---------- */
    function setView(v) {
        view = v;
        viewBtns.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-view') === v ? 'true' : 'false'); });
        $$('[data-view-only]').forEach(function (el) { el.hidden = el.getAttribute('data-view-only') !== v; });
        closeDefs();
        selectTab(currentTab());
        updateCounts();
    }
    viewBtns.forEach(function (b) {
        b.addEventListener('click', function () { setView(b.getAttribute('data-view')); });
    });
    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () { selectTab(tab); });
        tab.addEventListener('keydown', function (e) {
            var next = null;
            if (e.key === 'ArrowRight') next = tabs[(i + 1) % tabs.length];
            if (e.key === 'ArrowLeft')  next = tabs[(i - 1 + tabs.length) % tabs.length];
            if (next) { e.preventDefault(); selectTab(next, true); }
        });
    });

    /* ---------- Accordion (phones only) ---------- */
    var groups = $$('.pm-group');
    function syncAccordion() {
        groups.forEach(function (g) {
            var btn = $('.pm-group-toggle', g);
            if (mobile.matches) {
                btn.removeAttribute('tabindex');
                btn.setAttribute('aria-expanded', g.classList.contains('is-collapsed') ? 'false' : 'true');
            } else {
                btn.setAttribute('tabindex', '-1');
                btn.removeAttribute('aria-expanded');
            }
        });
    }
    function setGroup(g, open) {
        g.classList.toggle('is-collapsed', !open);
        if (mobile.matches) $('.pm-group-toggle', g).setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    groups.forEach(function (g) {
        $('.pm-group-toggle', g).addEventListener('click', function () {
            if (!mobile.matches || search.value.trim()) return;
            setGroup(g, g.classList.contains('is-collapsed'));
        });
    });
    $$('[data-expand]').forEach(function (b) {
        b.addEventListener('click', function () {
            var open = b.getAttribute('data-expand') === 'all';
            $$('.pm-group', b.closest('.pm-panel')).forEach(function (g) { setGroup(g, open); });
        });
    });
    if (mobile.addEventListener) mobile.addEventListener('change', syncAccordion);
    else mobile.addListener(syncAccordion);
    syncAccordion();

    /* ---------- Search ---------- */
    function escapeHtml(s) {
        return s.replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function highlight(name, q, at) {
        return q
            ? escapeHtml(name.slice(0, at)) + '<mark>' + escapeHtml(name.slice(at, at + q.length)) + '</mark>' + escapeHtml(name.slice(at + q.length))
            : escapeHtml(name);
    }
    // Tab counts follow the view on screen.
    function updateCounts() {
        Object.keys(totals[view]).forEach(function (key) {
            $('[data-count-for="' + key + '"]').textContent = totals[view][key];
        });
    }
    // "No matches here, N in the other department" for one view's panels.
    function syncEmpty(list, counts) {
        list.forEach(function (panel) {
            var key   = panel.getAttribute('data-key');
            var empty = $('.pm-empty', panel);
            var sw    = $('.pm-empty-switch', panel);
            if (!sw) return; // department has nothing listed at all
            var other = Object.keys(counts).filter(function (k) { return k !== key && counts[k] > 0; })[0];
            empty.hidden = counts[key] !== 0;
            sw.hidden = !other;
            if (other) {
                sw.textContent = 'Show ' + counts[other] + ' ' + (counts[other] === 1 ? 'match' : 'matches') + ' in ' + label[other];
                sw.onclick = function () { selectTab(document.getElementById('tab-' + other), true); };
            }
        });
    }
    function filterPrices(q) {
        pricePanels.forEach(function (panel) {
            var rows  = $$('tbody tr', panel);
            var shown = 0;
            rows.forEach(function (tr) {
                var name = tr.getAttribute('data-name');
                var at   = name.toLowerCase().indexOf(q);
                var hit  = !q || at !== -1;
                tr.hidden = !hit;
                if (hit) {
                    shown++;
                    $('.pm-price-name', tr).innerHTML = highlight(name, q, at);
                }
            });
            var table = $('.pm-price-table', panel);
            if (table) table.hidden = shown === 0;
            totals.prices[panel.getAttribute('data-key')] = shown;
        });
        syncEmpty(pricePanels, totals.prices);
    }

    function filter() {
        var q = search.value.trim().toLowerCase();
        totals.services = {};
        clear.hidden = !search.value;
        filterPrices(q);

        panels.forEach(function (panel) {
            var total = 0;
            panel.classList.toggle('is-searching', !!q);
            $$('.pm-group', panel).forEach(function (g) {
                var shown = 0;
                $$('li', g).forEach(function (li) {
                    var name = li.getAttribute('data-name');
                    var at   = name.toLowerCase().indexOf(q);
                    var hit  = !q || at !== -1;
                    li.hidden = !hit;
                    if (hit) {
                        shown++;
                        $('.pm-test-label', li).innerHTML = highlight(name, q, at);
                    }
                });
                g.hidden = shown === 0;
                $('[data-group-count]', g).textContent = shown + (shown === 1 ? ' test' : ' tests');
                total += shown;
            });
            totals.services[panel.getAttribute('data-key')] = total;
        });

        syncEmpty(panels, totals.services);
        updateCounts();
    }
    search.addEventListener('input', filter);

    /* ---------- "What is this?" definitions (one open at a time) ---------- */
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function hideDef(box) {
        if (box.hidden || !box.classList.contains('is-open')) return;
        box.classList.remove('is-open');
        if (reduceMotion) { box.hidden = true; return; }
        clearTimeout(box._t);
        box._t = setTimeout(function () { if (!box.classList.contains('is-open')) box.hidden = true; }, 340);
    }
    function closeDefs(except) {
        $$('.pm-test[aria-expanded="true"]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
        $$('.pm-def').forEach(function (d) { if (d !== except) hideDef(d); });
    }
    function placeCaret(box, btn) {
        var card = $('.pm-def-card', box);
        var icon = btn.querySelector('svg') || btn;
        var r = icon.getBoundingClientRect(), c = card.getBoundingClientRect();
        var x = Math.max(18, Math.min(c.width - 18, r.left + r.width / 2 - c.left));
        card.style.setProperty('--caret-x', x + 'px');
    }
    function fillDef(box, btn) {
        $('[data-def-title]', box).textContent = btn.closest('li').getAttribute('data-name');
        $('[data-def-full]', box).textContent  = btn.getAttribute('data-full') || '';
        $('[data-def-text]', box).textContent  = btn.getAttribute('data-def');
    }
    function openDef(btn) {
        var box = document.getElementById(btn.getAttribute('aria-controls'));
        var wasShowing = box.classList.contains('is-open');
        closeDefs(box);
        clearTimeout(box._t);
        fillDef(box, btn);
        btn.setAttribute('aria-expanded', 'true');

        if (wasShowing) {               /* another test in the same group: swap the text */
            var body = $('.pm-def-body', box);
            body.classList.remove('is-swap');
            void body.offsetWidth;
            body.classList.add('is-swap');
            placeCaret(box, btn);
            return;
        }
        box.hidden = false;
        placeCaret(box, btn);
        void box.offsetHeight;          /* start from the closed state, then animate open */
        box.classList.add('is-open');
    }
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('.pm-test');
        if (btn) {
            if (btn.getAttribute('aria-expanded') === 'true') { closeDefs(); return; }
            openDef(btn);
            return;
        }
        if (e.target.closest('.pm-def-close')) {
            var open = $('.pm-test[aria-expanded="true"]');
            closeDefs();
            if (open) open.focus();
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var open = $('.pm-test[aria-expanded="true"]');
        if (open) { closeDefs(); open.focus(); }
    });
    search.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { search.value = ''; filter(); }
        if (e.key === 'Enter') search.blur(); /* closes the phone keyboard */
    });
    clear.addEventListener('click', function () { search.value = ''; filter(); search.focus(); });

    /* ---------- Mobile booking bar: hide while another Book button is on screen ---------- */
    var bar = $('#pmMobileBar');
    if (bar && 'IntersectionObserver' in window) {
        var visible = new Set();
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) { en.isIntersecting ? visible.add(en.target) : visible.delete(en.target); });
            bar.classList.toggle('is-hidden', visible.size > 0);
        });
        $$('.pm-hero .pm-btn-inverse, .pm-cta-band .pm-btn, .pm-start .pm-btn, .pm-footer').forEach(function (el) { io.observe(el); });
    }

    filter(); // fill the per-view counts
})();
</script>

<?= $this->endSection() ?>