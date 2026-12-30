(function () {
    'use strict';
    var modal=document.getElementById('communicationPosterPreview');
    if(!modal||!window.jQuery)return;
    var image=document.getElementById('communicationPosterPreviewImage');
    var title=document.getElementById('communicationPosterPreviewTitle');
    var expiryTimer=null;
    window.jQuery(modal).on('show.bs.modal',function(event){
        var trigger=event.relatedTarget;
        if(!trigger||!trigger.dataset.posterSrc){event.preventDefault();return;}
        title.textContent=trigger.dataset.posterTitle||'Poster preview';
        image.alt=title.textContent;
        image.src=trigger.dataset.posterSrc;
        clearInterval(expiryTimer);
        var expires=Number(trigger.dataset.posterExpires)||0;
        if(expires)expiryTimer=setInterval(function(){if(Date.now()>=expires*1000)window.jQuery(modal).modal('hide');},1000);
    }).on('hidden.bs.modal',function(){clearInterval(expiryTimer);image.removeAttribute('src');});

    var input=document.getElementById('attachment');
    var preview=document.getElementById('posterUploadPreview');
    if(!input||!preview)return;
    var button=preview.querySelector('button');
    var thumbnail=preview.querySelector('img');
    var objectUrl=null;
    input.addEventListener('change',function(){
        if(objectUrl){URL.revokeObjectURL(objectUrl);objectUrl=null;}
        preview.classList.add('d-none');
        thumbnail.removeAttribute('src');
        delete button.dataset.posterSrc;
        var file=input.files&&input.files[0];
        if(!file||!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>5*1024*1024)return;
        objectUrl=URL.createObjectURL(file);
        thumbnail.src=objectUrl;
        thumbnail.alt=file.name;
        button.dataset.posterSrc=objectUrl;
        button.dataset.posterTitle=file.name;
        preview.classList.remove('d-none');
    });
})();
