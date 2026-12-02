<?php
/**
 * Patient name as four fields: Last name, First name, M.I. (optional),
 * Suffix (optional). The server builds the stored name from them with
 * App\Libraries\PatientName, which is also what matches a patient's
 * visits for the result comparison, so the name is always entered the
 * same way.
 *
 * Expects:
 *   $id          id of the Last name input (pages focus it)
 *   $legacy      name of the old single field ("full_name" / "patient_name");
 *                a hidden input of that name keeps the joined name, for
 *                page scripts and older handlers. Its id is "{$id}Full".
 *   $value       stored name to fill the fields from (optional)
 *   $inputClass  e.g. "dx-input" / "bk-input"; $selectClass for the suffix
 *   $labelClass  e.g. "dx-label" / "bk-label" (optional)
 *   $required    default true
 *   $hint        line under the fields (optional)
 */
use App\Libraries\PatientName;

$required    = $required ?? true;
$labelClass  = $labelClass ?? '';
$selectClass = $selectClass ?? $inputClass;
$parts       = PatientName::split((string) ($value ?? ''));
$val = static fn (string $field, string $part) => (string) (old($field) ?? $parts[$part]);
$suffixNow = $val('suffix', 'suffix');
?>
<?php if (!defined('PM_NAME_FIELDS_ASSETS')): define('PM_NAME_FIELDS_ASSETS', true); ?>
<style>
/* The layout follows the width of the box the fields sit in (a narrow
   sign-up card on a wide screen still needs the two-row layout). */
.nf-box { grid-column: 1 / -1; min-width: 0; container-type: inline-size; }
/* Wide: Last | First | M.I. | Suffix on one row. */
.nf {
    display: grid; gap: 10px 12px; min-width: 0;
    grid-template-columns: minmax(0, 1.3fr) minmax(0, 1.3fr) 90px 120px;
    grid-template-areas: "last first mi suffix" "hint hint hint hint";
}
.nf-last   { grid-area: last; }
.nf-first  { grid-area: first; }
.nf-mi     { grid-area: mi; }
.nf-suffix { grid-area: suffix; }
.nf-hint   { grid-area: hint; }
.nf-cell { display: grid; gap: 6px; min-width: 0; align-content: start; }
.nf-cell > label { margin: 0; }
.nf-req { color: var(--pm-danger, #D92D20); }
.nf-opt { font-weight: 400; color: var(--pm-text-muted, #667085); font-size: .9em; }
.nf-hint { margin: -2px 0 0; font-size: 12.5px; color: var(--pm-text-muted, #667085); }
.nf-mi input { text-transform: uppercase; }
/* Narrow (sign-up card, phones): Last name + Suffix, then First name + M.I. */
@container (max-width: 640px) {
    .nf {
        grid-template-columns: minmax(0, 1fr) 128px;
        grid-template-areas: "last suffix" "first mi" "hint hint";
        gap: 14px 14px;
    }
}
/* Very narrow: one field per row. */
@container (max-width: 300px) {
    .nf { grid-template-columns: minmax(0, 1fr); grid-template-areas: "last" "suffix" "first" "mi" "hint"; }
}
/* Browsers without container queries fall back to the screen width. */
@supports not (container-type: inline-size) {
    @media (max-width: 640px) {
        .nf { grid-template-columns: minmax(0, 1fr) 128px; grid-template-areas: "last suffix" "first mi" "hint hint"; }
    }
}
</style>
<script>
/* Keep the hidden full-name field in step with the four boxes. */
window.pmNameFields = window.pmNameFields || (function () {
    function tidy(s) {
        return s.replace(/\s+/g, ' ').trim().toLowerCase()
                .replace(/(^|[\s\-'])(\S)/g, function (m, a, b) { return a + b.toUpperCase(); });
    }
    function compose(box) {
        var get = function (n) { var el = box.querySelector('[name="' + n + '"]'); return el ? el.value : ''; };
        var mi = get('middle_initial').replace(/[^A-Za-zÀ-ÿÑñ]/g, '').slice(0, 1).toUpperCase();
        return [tidy(get('first_name')), mi ? mi + '.' : '', tidy(get('last_name')), get('suffix')]
            .filter(Boolean).join(' ');
    }
    function bind(box) {
        var full = box.querySelector('[data-nf-full]');
        var mi   = box.querySelector('[name="middle_initial"]');
        var sync = function () {
            full.value = compose(box);
            full.dispatchEvent(new Event('change', { bubbles: true }));
        };
        box.addEventListener('input', sync);
        box.addEventListener('change', function (e) { if (e.target !== full) sync(); });
        // One letter only; a typed "P." keeps just the P.
        mi.addEventListener('input', function () {
            var v = mi.value.replace(/[^A-Za-zÀ-ÿÑñ]/g, '').slice(0, 1).toUpperCase();
            if (mi.value !== v) mi.value = v;
        });
        sync();
    }
    function init(root) { (root || document).querySelectorAll('[data-nf]:not([data-nf-ready])').forEach(function (b) { b.setAttribute('data-nf-ready', ''); bind(b); }); }
    /* Fill the four boxes from a full name (for "pick an existing patient" helpers). */
    function fill(box, parts) {
        ['last_name', 'first_name', 'middle_initial', 'suffix'].forEach(function (n, i) {
            var el = box.querySelector('[name="' + n + '"]');
            if (el) el.value = parts[['last', 'first', 'mi', 'suffix'][i]] || '';
        });
        box.dispatchEvent(new Event('input', { bubbles: true }));
    }
    return { init: init, compose: compose, fill: fill };
})();
document.addEventListener('DOMContentLoaded', function () { window.pmNameFields.init(); });
</script>
<?php endif; ?>
<div class="nf-box">
<div class="nf" data-nf>
    <div class="nf-cell nf-last">
        <label class="<?= esc($labelClass, 'attr') ?>" for="<?= esc($id, 'attr') ?>">Last name<?= $required ? ' <span class="nf-req" aria-hidden="true">*</span>' : '' ?></label>
        <input type="text" class="<?= esc($inputClass, 'attr') ?>" id="<?= esc($id, 'attr') ?>" name="last_name"
               value="<?= esc($val('last_name', 'last'), 'attr') ?>" placeholder="e.g. Dela Cruz" maxlength="60"
               autocomplete="family-name" autocapitalize="words" spellcheck="false" <?= $required ? 'required' : '' ?>>
    </div>
    <div class="nf-cell nf-first">
        <label class="<?= esc($labelClass, 'attr') ?>" for="<?= esc($id, 'attr') ?>First">First name<?= $required ? ' <span class="nf-req" aria-hidden="true">*</span>' : '' ?></label>
        <input type="text" class="<?= esc($inputClass, 'attr') ?>" id="<?= esc($id, 'attr') ?>First" name="first_name"
               value="<?= esc($val('first_name', 'first'), 'attr') ?>" placeholder="e.g. Juan" maxlength="60"
               autocomplete="given-name" autocapitalize="words" spellcheck="false" <?= $required ? 'required' : '' ?>>
    </div>
    <div class="nf-cell nf-mi">
        <label class="<?= esc($labelClass, 'attr') ?>" for="<?= esc($id, 'attr') ?>Mi" title="Middle initial">M.I. <span class="nf-opt">Optional</span></label>
        <input type="text" class="<?= esc($inputClass, 'attr') ?>" id="<?= esc($id, 'attr') ?>Mi" name="middle_initial"
               value="<?= esc($val('middle_initial', 'mi'), 'attr') ?>" placeholder="P" maxlength="2"
               autocomplete="off" aria-label="Middle initial (optional)">
    </div>
    <div class="nf-cell nf-suffix">
        <label class="<?= esc($labelClass, 'attr') ?>" for="<?= esc($id, 'attr') ?>Suffix">Suffix <span class="nf-opt">Optional</span></label>
        <select class="<?= esc($selectClass, 'attr') ?>" id="<?= esc($id, 'attr') ?>Suffix" name="suffix" aria-label="Suffix (optional)">
            <option value="">None</option>
            <?php foreach (PatientName::SUFFIXES as $s): ?>
                <option value="<?= esc($s, 'attr') ?>"<?= $suffixNow === $s ? ' selected' : '' ?>><?= esc($s) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <p class="nf-hint"><?= esc($hint ?? 'Enter the name exactly as it appears on a valid ID.') ?></p>
    <input type="hidden" name="<?= esc($legacy, 'attr') ?>" id="<?= esc($id, 'attr') ?>Full" data-nf-full
           value="<?= esc((string) ($value ?? ''), 'attr') ?>">
</div>
</div>
