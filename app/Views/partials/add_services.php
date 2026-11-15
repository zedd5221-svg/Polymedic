<?php
/* ------------------------------------------------------------------
   Choose the tests for a patient who booked without them.
   Shared by MedTech/view_request and Radiologist/view_examination.

   Expects:
     $action   POST url (…/add-services/{id})
     $catalog  active services of this department (service_name, charge)
     $what     'tests' | 'exam'  (wording)
     $patient  patient name
     $reason   what the patient wrote when booking (may be empty)
     $locked   true when the request is assigned to someone else
   Saving puts the tests on the request and sends an unpaid invoice to
   the front desk; the work unlocks once it is paid in full.
   ------------------------------------------------------------------ */
$catalog = $catalog ?? [];
$reason  = trim((string) ($reason ?? ''));
$locked  = !empty($locked);
$peso    = static fn ($n) => '₱' . number_format((float) $n, 2);
?>

<section class="asv" aria-labelledby="asvTitle">
    <header class="asv-head">
        <span class="asv-icon" aria-hidden="true"><i class="bi bi-clipboard2-plus"></i></span>
        <div>
            <h2 id="asvTitle">Choose the <?= esc($what) ?> for this patient</h2>
            <p><?= esc($patient) ?> booked without choosing. Pick what they need: an unpaid invoice goes to the front desk, and you can start once the patient has paid.</p>
        </div>
    </header>

    <?php if ($reason !== ''): ?>
        <div class="asv-reason">
            <span>Reason for visit (from the patient)</span>
            <p><?= nl2br(esc($reason)) ?></p>
        </div>
    <?php endif; ?>

    <?php if ($locked): ?>
        <p class="asv-note"><i class="bi bi-person-lock" aria-hidden="true"></i> This patient is assigned to another staff member, so only they can choose the <?= esc($what) ?>.</p>
    <?php elseif (!$catalog): ?>
        <p class="asv-note"><i class="bi bi-exclamation-circle" aria-hidden="true"></i> No active services in this department. Ask the admin to add them under Services.</p>
    <?php else: ?>
        <form action="<?= esc($action, 'attr') ?>" method="POST" class="asv-form" id="asvForm">
            <?= csrf_field() ?>

            <div class="asv-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <label for="asvSearch" class="visually-hidden">Search services</label>
                <input type="search" id="asvSearch" placeholder="Search, e.g. CBC or chest" autocomplete="off">
            </div>

            <ul class="asv-list" id="asvList">
                <?php foreach ($catalog as $i => $svc): $sid = 'asv' . $i; ?>
                    <li data-name="<?= esc(strtolower((string) $svc['service_name']), 'attr') ?>">
                        <label for="<?= $sid ?>">
                            <input type="checkbox" id="<?= $sid ?>" name="services[]"
                                   value="<?= esc($svc['service_name'], 'attr') ?>"
                                   data-price="<?= esc((string) (float) $svc['charge'], 'attr') ?>">
                            <span class="asv-name"><?= esc($svc['service_name']) ?></span>
                            <span class="asv-price"><?= $peso($svc['charge']) ?></span>
                        </label>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="asv-empty" id="asvEmpty" hidden>No matching services.</p>

            <div class="asv-foot">
                <div class="asv-total" aria-live="polite">
                    <span id="asvCount">Nothing chosen yet</span>
                    <strong id="asvSum"><?= $peso(0) ?></strong>
                </div>
                <button type="submit" class="asv-submit" id="asvSubmit" disabled>
                    <i class="bi bi-receipt" aria-hidden="true"></i>Add and send invoice
                </button>
            </div>
        </form>
    <?php endif; ?>
</section>

<style>
.asv {
    margin-bottom: 1rem; padding: 1.25rem; border-radius: 10px;
    background: var(--pm-surface, #fff); border: 1px solid var(--pm-line, #DDE4EC);
    box-shadow: inset 4px 0 0 var(--pm-accent, #175563);
    color: var(--pm-text, #10202E);
}
.asv-head { display: flex; gap: .85rem; align-items: flex-start; }
.asv-icon {
    display: grid; place-items: center; flex-shrink: 0; width: 40px; height: 40px; border-radius: 10px;
    background: var(--pm-accent-soft, #EBF2F4); color: var(--pm-accent, #175563); font-size: 1.15rem;
}
.asv-head h2 { margin: 0 0 .2rem; font-size: 1.05rem; font-weight: 700; color: var(--pm-text, #10202E); }
.asv-head p { margin: 0; font-size: .9rem; line-height: 1.5; color: var(--pm-text-muted, #5D6E80); }
.asv-reason { margin: 1rem 0 0; padding: .75rem .9rem; border-radius: 8px; background: var(--pm-subtle, #F4F7FA); }
.asv-reason span { display: block; margin-bottom: .2rem; font-size: .72rem; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--pm-text-muted, #5D6E80); }
.asv-reason p { margin: 0; font-size: .92rem; line-height: 1.5; overflow-wrap: anywhere; }
.asv-note { display: flex; gap: .5rem; margin: 1rem 0 0; font-size: .9rem; color: var(--pm-text-muted, #5D6E80); }
.asv-form { margin-top: 1rem; }
.asv-search { position: relative; margin-bottom: .6rem; }
.asv-search i { position: absolute; left: .8rem; top: 50%; transform: translateY(-50%); color: var(--pm-text-muted, #5D6E80); pointer-events: none; }
.asv-search input {
    width: 100%; min-height: 42px; padding: 0 .9rem 0 2.3rem; border-radius: 8px;
    border: 1px solid var(--pm-line-strong, #C3CFDB); background: var(--pm-surface, #fff); color: inherit; font: inherit; font-size: .95rem;
}
.asv-search input:focus { outline: none; border-color: var(--pm-accent, #175563); box-shadow: 0 0 0 3px var(--pm-accent-soft, #EBF2F4); }
.asv-list {
    display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 2px .75rem;
    max-height: 320px; overflow-y: auto; margin: 0; padding: .25rem; list-style: none;
    border: 1px solid var(--pm-line, #DDE4EC); border-radius: 8px;
}
.asv-list li[hidden] { display: none; }
.asv-list label { display: flex; align-items: center; gap: .6rem; min-height: 42px; padding: .4rem .55rem; border-radius: 6px; cursor: pointer; }
.asv-list label:hover { background: var(--pm-subtle, #F4F7FA); }
.asv-list input { width: 18px; height: 18px; flex-shrink: 0; accent-color: var(--pm-accent, #175563); }
.asv-name { flex: 1; min-width: 0; font-size: .92rem; overflow-wrap: anywhere; }
.asv-price { font-size: .85rem; font-weight: 600; color: var(--pm-text-muted, #5D6E80); font-variant-numeric: tabular-nums; white-space: nowrap; }
.asv-list input:checked ~ .asv-name { font-weight: 600; }
.asv-list input:checked ~ .asv-price { color: var(--pm-accent, #175563); }
.asv-empty { margin: .5rem 0 0; font-size: .9rem; color: var(--pm-text-muted, #5D6E80); }
.asv-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; margin-top: .85rem; }
.asv-total { display: flex; align-items: baseline; gap: .6rem; }
.asv-total span { font-size: .9rem; color: var(--pm-text-muted, #5D6E80); }
.asv-total strong { font-size: 1.15rem; font-variant-numeric: tabular-nums; }
.asv-submit {
    display: inline-flex; align-items: center; gap: .45rem; min-height: 42px; padding: 0 1.1rem;
    border: 1px solid var(--pm-accent, #175563); border-radius: 8px;
    background: var(--pm-accent, #175563); color: #fff; font: inherit; font-weight: 600; cursor: pointer;
}
.asv-submit:hover:not(:disabled) { background: var(--pm-accent-hover, #10404B); border-color: var(--pm-accent-hover, #10404B); }
.asv-submit:disabled { opacity: .5; cursor: not-allowed; }
.asv-submit:focus-visible, .asv-list input:focus-visible { outline: 3px solid var(--pm-accent-soft, #EBF2F4); outline-offset: 2px; }
@media (max-width: 575.98px) {
    .asv { padding: 1rem; }
    .asv-submit { width: 100%; justify-content: center; }
}
</style>

<script>
(function () {
    var form = document.getElementById('asvForm');
    if (!form) return;
    var boxes  = Array.prototype.slice.call(form.querySelectorAll('input[name="services[]"]'));
    var rows   = Array.prototype.slice.call(form.querySelectorAll('#asvList li'));
    var search = document.getElementById('asvSearch');
    var submit = document.getElementById('asvSubmit');
    var peso   = function (n) { return '₱' + Number(n).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); };

    function refresh() {
        var picked = boxes.filter(function (b) { return b.checked; });
        var sum = picked.reduce(function (t, b) { return t + (parseFloat(b.dataset.price) || 0); }, 0);
        document.getElementById('asvCount').textContent = picked.length
            ? picked.length + (picked.length === 1 ? ' service chosen' : ' services chosen')
            : 'Nothing chosen yet';
        document.getElementById('asvSum').textContent = peso(sum);
        submit.disabled = !picked.length;
        return { count: picked.length, sum: sum };
    }
    boxes.forEach(function (b) { b.addEventListener('change', refresh); });

    search.addEventListener('input', function () {
        var q = search.value.trim().toLowerCase();
        var shown = 0;
        rows.forEach(function (li) {
            var hit = !q || li.dataset.name.indexOf(q) !== -1;
            li.hidden = !hit;
            if (hit) shown++;
        });
        document.getElementById('asvEmpty').hidden = shown > 0;
    });
    search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

    // The tests can't be changed here afterwards (the front desk owns the invoice).
    form.addEventListener('submit', function (e) {
        var t = refresh();
        if (!t.count || !window.confirm('Add ' + t.count + (t.count === 1 ? ' service' : ' services') + ' and send an unpaid invoice of '
                + peso(t.sum) + ' to the front desk?\n\nYou can\'t change them here afterwards.')) {
            e.preventDefault();
            return;
        }
        submit.disabled = true;
    });
    refresh();
})();
</script>
