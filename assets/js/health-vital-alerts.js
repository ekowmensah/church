(function () {
    'use strict';
    var form = document.getElementById('healthEncounterForm');
    var fields = document.getElementById('encounterFields');
    var urgent = document.getElementById('vitalAlert');
    var review = document.getElementById('vitalReview');
    if (!form || !fields || !urgent || !review) return;
    function adultAtEncounter() {
        var dob = fields.dataset.dob || '', encounter = (document.getElementById('recorded_at').value || '').slice(0, 10);
        if (!/^\d{4}-\d{2}-\d{2}$/.test(dob) || !/^\d{4}-\d{2}-\d{2}$/.test(encounter)) return false;
        var born = new Date(dob + 'T00:00:00Z'), at = new Date(encounter + 'T00:00:00Z');
        if (isNaN(born.getTime()) || isNaN(at.getTime()) || born > at || born.toISOString().slice(0,10) !== dob) return false;
        var age = at.getUTCFullYear() - born.getUTCFullYear();
        if (at.getUTCMonth() < born.getUTCMonth() || (at.getUTCMonth() === born.getUTCMonth() && at.getUTCDate() < born.getUTCDate())) age--;
        return age >= 18;
    }
    function numeric(input) { return input && input.value.trim() !== '' && Number.isFinite(Number(input.value)) ? Number(input.value) : null; }
    function obs(name) { return numeric(document.getElementById('obs_' + name)); }
    function draw() {
        urgent.classList.add('d-none'); review.classList.add('d-none'); urgent.textContent=''; review.textContent='';
        if (!adultAtEncounter()) {
            review.textContent = 'Adult vital-sign alert thresholds are not applied: age is under 18 or could not be verified for this encounter. Assess promptly using the appropriate clinical protocol.';
            review.classList.remove('d-none'); return;
        }
        var pairs = [[obs('blood_pressure_systolic'), obs('blood_pressure_diastolic'), 'Initial reading']];
        document.querySelectorAll('#bpRepeats .bp-repeat').forEach(function(row, i) {
            pairs.push([numeric(row.querySelector('input[name$="[systolic]"]')), numeric(row.querySelector('input[name$="[diastolic]"]')), 'Repeat reading ' + (i+1)]);
        });
        var severe = pairs.filter(function(pair){ return (pair[0] !== null && pair[0] > 180) || (pair[1] !== null && pair[1] > 120); });
        if (severe.length) {
            urgent.textContent = 'URGENT BLOOD PRESSURE REVIEW: ' + severe.map(function(pair){return pair[2];}).join(', ') + ' exceeds 180 systolic or 120 diastolic. Recheck promptly and obtain immediate qualified clinical assessment. If the person is unwell or has concerning symptoms, arrange emergency care. A high reading alone does not diagnose a hypertensive emergency.';
            urgent.classList.remove('d-none');
        }
        var flags = [];
        pairs.forEach(function(pair){ if ((pair[0] !== null && (pair[0] < 90 || pair[0] >= 140)) || (pair[1] !== null && (pair[1] < 60 || pair[1] >= 90))) flags.push(pair[2] + ' blood pressure'); });
        var checks=[['temperature','Temperature',v=>v<35||v>37.5],['pulse','Pulse',v=>v<50||v>120],['respiratory_rate','Respiratory rate',v=>v<10||v>24],['oxygen_saturation','Oxygen saturation',v=>v<94],['blood_glucose','Blood glucose',v=>v<3.9||v>11]];
        checks.forEach(function(check){ var value=obs(check[0]); if(value!==null&&check[2](value)) flags.push(check[1]); });
        if (flags.length) { review.textContent='Adult review thresholds exceeded: '+flags.join(', ')+'. Recheck and assess using local clinical guidance. These review flags do not grade urgency.'; review.classList.remove('d-none'); }
    }
    form.addEventListener('input',draw); form.addEventListener('change',draw);
    fields.addEventListener('health-person-change',draw);
    document.getElementById('bpRepeats').addEventListener('click',function(event){if(event.target.classList.contains('bp-remove')) setTimeout(draw,0);});
    draw();
})();
