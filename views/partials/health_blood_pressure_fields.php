<?php
$bpFieldOptions = ['arm'=>[''=>'Not recorded','left'=>'Left','right'=>'Right'], 'position'=>[''=>'Not recorded','seated'=>'Seated','standing'=>'Standing','lying'=>'Lying'], 'method'=>[''=>'Not recorded','automatic'=>'Automatic','manual'=>'Manual','other'=>'Other'], 'cuff_size'=>[''=>'Not recorded','adult'=>'Adult','large_adult'=>'Large adult','small_adult'=>'Small adult','child'=>'Child','infant'=>'Infant','other'=>'Other']];
$bpEscape = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$renderBpDetails = static function ($prefix, array $row) use ($bpFieldOptions, $bpEscape) {
    $time = (string)($row['observed_at'] ?? '');
    if ($time !== '' && strpos($time, ' ') !== false) $time = str_replace(' ', 'T', substr($time, 0, 16));
    ?>
    <div class="row mt-2"><div class="col-md-4 form-group"><label class="small font-weight-bold">Reading time<?= $prefix === 'bp_primary' ? ' (optional)' : '' ?></label><input type="datetime-local" class="form-control form-control-sm" name="<?= $bpEscape($prefix) ?>[observed_at]" value="<?= $bpEscape($time) ?>" max="<?= date('Y-m-d\TH:i') ?>"></div>
    <?php foreach ($bpFieldOptions as $key=>$options): ?><div class="col-md-2 form-group"><label class="small font-weight-bold"><?= $bpEscape(ucwords(str_replace('_',' ',$key))) ?></label><select class="form-control form-control-sm" name="<?= $bpEscape($prefix) ?>[<?= $key ?>]"><?php foreach ($options as $value=>$label): ?><option value="<?= $bpEscape($value) ?>" <?= ($row[$key] ?? '') === $value ? 'selected' : '' ?>><?= $bpEscape($label) ?></option><?php endforeach; ?></select></div><?php endforeach; ?></div>
    <label class="small"><input type="checkbox" name="<?= $bpEscape($prefix) ?>[unusual_confirmed]" value="1" <?= !empty($row['unusual_confirmed']) ? 'checked' : '' ?>> I rechecked this reading if systolic is not greater than diastolic.</label>
    <?php
};
?>
<div class="metric-card mb-3" id="bloodPressurePanel">
<input type="hidden" name="bp_details_present" value="1">
<div class="d-flex flex-wrap justify-content-between align-items-start"><div><h3 class="h6 font-weight-bold mb-1">Blood pressure</h3><p class="small text-muted mb-2">Record systolic (top) and diastolic (bottom) together. Repeat when appropriate; recheck unusual values using local clinical guidance.</p></div><div class="font-weight-bold text-info" id="bpPrimaryPreview" aria-live="polite">— / — mmHg</div></div>
<div class="row"><div class="col-md-4 form-group"><label for="obs_blood_pressure_systolic" class="font-weight-bold">Systolic (top)</label><div class="input-unit"><input type="number" class="form-control" id="obs_blood_pressure_systolic" name="observations[blood_pressure_systolic]" min="40" max="300" step="1" value="<?= $bpEscape($values['blood_pressure_systolic']) ?>"><span>mmHg</span></div></div><div class="col-md-4 form-group"><label for="obs_blood_pressure_diastolic" class="font-weight-bold">Diastolic (bottom)</label><div class="input-unit"><input type="number" class="form-control" id="obs_blood_pressure_diastolic" name="observations[blood_pressure_diastolic]" min="20" max="200" step="1" value="<?= $bpEscape($values['blood_pressure_diastolic']) ?>"><span>mmHg</span></div></div></div>
<?php $renderBpDetails('bp_primary', is_array($bpPrimary) ? $bpPrimary : []); ?>
<div class="alert alert-info small mt-2" id="bpAverage" aria-live="polite">Average: no complete readings yet.</div>
<div id="bpRepeats"><?php foreach ($bpRepeats as $index=>$row): if (!is_array($row)) continue; ?><div class="border rounded p-3 mb-3 bp-repeat"><div class="d-flex justify-content-between"><strong>Repeat reading</strong><button type="button" class="btn btn-sm btn-outline-danger bp-remove">Remove</button></div><div class="row mt-2"><div class="col-md-4 form-group"><label class="small font-weight-bold">Systolic (mmHg)</label><input type="number" class="form-control" name="bp_repeat[<?= (int)$index ?>][systolic]" min="40" max="300" step="1" value="<?= $bpEscape($row['systolic'] ?? '') ?>"></div><div class="col-md-4 form-group"><label class="small font-weight-bold">Diastolic (mmHg)</label><input type="number" class="form-control" name="bp_repeat[<?= (int)$index ?>][diastolic]" min="20" max="200" step="1" value="<?= $bpEscape($row['diastolic'] ?? '') ?>"></div></div><?php $renderBpDetails('bp_repeat['.(int)$index.']', $row); ?></div><?php endforeach; ?></div>
<button type="button" class="btn btn-sm btn-outline-info" id="addBpReading"><i class="fas fa-plus mr-1"></i>Add repeat reading</button>
<template id="bpRepeatTemplate"><div class="border rounded p-3 mb-3 bp-repeat"><div class="d-flex justify-content-between"><strong>Repeat reading</strong><button type="button" class="btn btn-sm btn-outline-danger bp-remove">Remove</button></div><div class="row mt-2"><div class="col-md-4 form-group"><label class="small font-weight-bold">Systolic (mmHg)</label><input type="number" class="form-control" name="bp_repeat[__INDEX__][systolic]" min="40" max="300" step="1"></div><div class="col-md-4 form-group"><label class="small font-weight-bold">Diastolic (mmHg)</label><input type="number" class="form-control" name="bp_repeat[__INDEX__][diastolic]" min="20" max="200" step="1"></div></div><?php $renderBpDetails('bp_repeat[__INDEX__]', []); ?></div></template>
</div>
<script>
(function(){
    var panel=document.getElementById('bloodPressurePanel'), rows=document.getElementById('bpRepeats'), add=document.getElementById('addBpReading'), template=document.getElementById('bpRepeatTemplate'), next=<?= $bpRepeats ? max(array_map('intval', array_keys($bpRepeats))) + 1 : 0 ?>, sys=document.getElementById('obs_blood_pressure_systolic'), dia=document.getElementById('obs_blood_pressure_diastolic'), preview=document.getElementById('bpPrimaryPreview'), average=document.getElementById('bpAverage');
    function update(){
        preview.textContent=(sys.value||'?')+' / '+(dia.value||'?')+' mmHg';
        var pairs=[[sys,dia]], sumSys=0, sumDia=0, count=0;
        rows.querySelectorAll('.bp-repeat').forEach(function(row){ pairs.push([row.querySelector('input[name$="[systolic]"]'),row.querySelector('input[name$="[diastolic]"]')]); });
        pairs.forEach(function(pair){ var a=pair[0], b=pair[1]; if(a && b && a.value!=='' && b.value!=='' && a.validity.valid && b.validity.valid){sumSys+=Number(a.value);sumDia+=Number(b.value);count++;} });
        average.textContent=count ? 'Average of '+count+' complete reading'+(count===1?'':'s')+': '+(sumSys/count).toFixed(1)+' / '+(sumDia/count).toFixed(1)+' mmHg (rounded to one decimal place).' : 'Average: no complete readings yet.';
    }
    panel.addEventListener('input',update); update();
    add.addEventListener('click',function(){if(rows.children.length>=9){alert('A maximum of ten readings is allowed.');return;}var holder=document.createElement('div');holder.innerHTML=template.innerHTML.replace(/__INDEX__/g,String(next++));rows.appendChild(holder.firstElementChild);update();});
    panel.addEventListener('click',function(e){if(e.target.classList.contains('bp-remove')){e.target.closest('.bp-repeat').remove();update();}});
})();
</script>
