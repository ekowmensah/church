(function () {
    'use strict';
    var base=document.querySelector('meta[name="base-url"]');
    if(!base)return;
    function refresh(){
        if(document.hidden)return;
        fetch(base.content.replace(/\/$/,'')+'/views/communication_counts.php',{headers:{'Accept':'application/json'},cache:'no-store'})
            .then(function(r){if(!r.ok)throw new Error('unavailable');return r.json();})
            .then(function(data){if(!data.success)return;document.querySelectorAll('[data-communication-count]').forEach(function(el){var value=data.counts[el.dataset.communicationCount];if(typeof value==='number'){el.textContent=value;el.setAttribute('aria-label',value+' '+el.title);}});})
            .catch(function(){});
    }
    function removeExpired(){
        document.querySelectorAll('[data-communication-expires]').forEach(function(el){
            if(Number(el.dataset.communicationExpires)*1000>Date.now())return;
            if(el.classList.contains('modal')&&el.classList.contains('show')&&window.jQuery){
                window.jQuery(el).one('hidden.bs.modal',function(){el.remove();}).modal('hide');
            }else el.remove();
        });
        document.querySelectorAll('[data-communication-empty]').forEach(function(el){
            var parent=el.parentElement;
            el.classList.toggle('d-none',!!parent.querySelector('.pinned-poster,.announcement-paper'));
        });
    }
    setInterval(removeExpired,1000);
    setInterval(refresh,60000);
    document.addEventListener('visibilitychange',function(){if(!document.hidden){removeExpired();refresh();}});
})();
