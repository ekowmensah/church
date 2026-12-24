<?php if ($extendedSection === 'titles'): ?>
<?php
$extended = member_extended_get($conn, (int) ($extendedMemberId ?? 0));
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $extended['nationality'] === '') {
    $extended['nationality'] = 'Ghana';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['extended_present'])) {
    $extended['nationality'] = is_string($_POST['nationality'] ?? null) ? $_POST['nationality'] : '';
    $extended['titles'] = array_values(array_filter((array) ($_POST['member_titles'] ?? []), 'is_string'));
    $extended['education'] = [];
    foreach ((array) ($_POST['education'] ?? []) as $row) if (is_array($row)) $extended['education'][] = ['qualification' => is_string($row['qualification'] ?? null) ? $row['qualification'] : '', 'institution' => is_string($row['institution'] ?? null) ? $row['institution'] : '', 'month' => is_string($row['month'] ?? null) ? $row['month'] : ''];
}
$nationalityOptions = json_decode(file_get_contents(__DIR__.'/../../helpers/member_nationalities.json'), true) ?: [];
$escapeExtended = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<input type="hidden" name="extended_present" value="1">
<input type="hidden" id="extendedExistingPhoto" value="<?= member_photo_exists((string) ($member['photo'] ?? '')) ? '1' : '0' ?>">
<div class="form-group">
<label for="extendedTitleChoice">Titles <span class="text-danger">*</span></label><p class="small text-muted mb-1">Add titles in the order they should appear.</p>
<div id="extendedTitles"><?php foreach ($extended['titles'] as $title): ?><div class="input-group mb-2"><input class="form-control" name="member_titles[]" value="<?= $escapeExtended($title) ?>" readonly><div class="input-group-append"><button type="button" class="btn btn-outline-danger extended-remove">Remove</button></div></div><?php endforeach; ?></div>
<div class="form-row mb-3"><div class="col-md-5"><select class="form-control" id="extendedTitleChoice"><option value="">Select a title</option><?php foreach (['Mr.','Mrs.','Miss','Ms.','Dr.','Prof.','Rev.','Very Rev.','Rt. Rev.','Most Rev.','Elder','Chief','Hon.','Ing'] as $title): ?><option><?= $escapeExtended($title) ?></option><?php endforeach; ?><option value="__other__">Other (type)</option></select></div><div class="col-md-4"><input class="form-control" id="extendedOtherTitle" maxlength="80" placeholder="Type other title" hidden></div><div class="col-md-3"><button type="button" class="btn btn-outline-primary" id="extendedAddTitle">Add title</button></div></div>
</div>
<?php elseif ($extendedSection === 'nationality'): ?>
<div class="form-group"><label for="extendedNationality">Nationality <span class="text-danger">*</span></label><select id="extendedNationality" name="nationality" class="form-control" required><option value="">Select nationality</option><?php foreach ($nationalityOptions as $option): ?><option value="<?= $escapeExtended($option) ?>" <?= $extended['nationality'] === $option ? 'selected' : '' ?>><?= $escapeExtended($option) ?></option><?php endforeach; ?></select></div>

<?php elseif ($extendedSection === 'education'): ?>
<div class="form-group">
<h6>Educational background</h6><div id="extendedEducation"><?php foreach ($extended['education'] as $index => $education): ?><div class="form-row extended-education-row mb-2"><div class="col-md-4"><input class="form-control" name="education[<?= $index ?>][qualification]" placeholder="Qualification" maxlength="200" value="<?= $escapeExtended($education['qualification']) ?>"></div><div class="col-md-4"><input class="form-control" name="education[<?= $index ?>][institution]" placeholder="School / institution" maxlength="200" value="<?= $escapeExtended($education['institution']) ?>"></div><div class="col-md-3"><input type="month" class="form-control" name="education[<?= $index ?>][month]" aria-label="Month and year" value="<?= $escapeExtended($education['month']) ?>"></div><div class="col-md-1"><button type="button" class="btn btn-outline-danger extended-remove" aria-label="Remove education">&times;</button></div></div><?php endforeach; ?></div><button type="button" class="btn btn-outline-primary btn-sm" id="extendedAddEducation">Add educational background</button>
</div>
<script>
(function(){
 var root=document.getElementById('extendedTitles').closest('form'), choice=document.getElementById('extendedTitleChoice'), other=document.getElementById('extendedOtherTitle'), titles=document.getElementById('extendedTitles'), education=document.getElementById('extendedEducation'), index=education.children.length;
 choice.addEventListener('change',function(){other.hidden=this.value!=='__other__';});
 document.getElementById('extendedAddTitle').addEventListener('click',function(){var value=(choice.value==='__other__'?other.value:choice.value).trim();if(!value)return; if(Array.from(titles.querySelectorAll('input')).some(function(el){return el.value.toLowerCase()===value.toLowerCase();})){alert('This title has already been added.');return;}var row=document.createElement('div');row.className='input-group mb-2';var input=document.createElement('input');input.name='member_titles[]';input.className='form-control';input.readOnly=true;input.value=value;var group=document.createElement('div');group.className='input-group-append';var button=document.createElement('button');button.type='button';button.className='btn btn-outline-danger extended-remove';button.textContent='Remove';group.appendChild(button);row.append(input,group);titles.appendChild(row);choice.value='';other.value='';other.hidden=true;});
 document.getElementById('extendedAddEducation').addEventListener('click',function(){var row=document.createElement('div');row.className='form-row extended-education-row mb-2';['qualification','institution','month'].forEach(function(field){var column=document.createElement('div'),input=document.createElement('input');column.className=field==='month'?'col-md-3':'col-md-4';input.className='form-control';input.name='education['+index+']['+field+']';input.type=field==='month'?'month':'text';input.placeholder=field==='qualification'?'Qualification':'School / institution';input.setAttribute('aria-label',field==='month'?'Month and year':input.placeholder);input.maxLength=200;column.appendChild(input);row.appendChild(column);});var col=document.createElement('div'),button=document.createElement('button');col.className='col-md-1';button.type='button';button.className='btn btn-outline-danger extended-remove';button.setAttribute('aria-label','Remove education');button.textContent='×';col.appendChild(button);row.appendChild(col);education.appendChild(row);index++;});
 root.addEventListener('submit',function(event){if(!titles.querySelector('input')){event.preventDefault();alert('Add at least one title.');choice.focus();return;}var photo=root.querySelector('[name=photo]'),camera=root.querySelector('[name=photo_data]'),existing=document.getElementById('extendedExistingPhoto');if((photo || camera) && existing && existing.value!=='1' && !(photo && photo.files && photo.files.length) && !(camera && camera.value)){event.preventDefault();alert('A member picture is required.');if(photo)photo.focus();}});
 root.addEventListener('click',function(event){if(event.target.classList.contains('extended-remove'))event.target.closest('.extended-education-row, .input-group').remove();});
})();
</script>

<?php endif; ?>
