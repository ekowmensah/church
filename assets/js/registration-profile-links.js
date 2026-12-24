(function () {
    'use strict';
    var root=document.querySelector('.content-wrapper .content');
    var base=document.querySelector('meta[name="base-url"]');
    if(!root||!base)return;
    var endpoint=base.content.replace(/\/$/,'')+'/views/registration_profile.php?identifier=';
    var pattern=/(^|[^A-Z0-9-])(FMC-[A-Z0-9]{1,12}-[A-Z0-9]{1,12})(?![A-Z0-9-])/gi;
    var excluded='a,button,input,textarea,select,option,label,script,style,code,pre,[contenteditable=""],[contenteditable="true"],[data-no-profile-links]';
    function linkText(node){
        if(!node.parentElement||node.parentElement.closest(excluded))return;
        var text=node.nodeValue, match, last=0, fragment=document.createDocumentFragment(), found=false;
        pattern.lastIndex=0;
        while((match=pattern.exec(text))!==null){
            var start=match.index+match[1].length, number=match[2];
            fragment.appendChild(document.createTextNode(text.slice(last,start)));
            var a=document.createElement('a');a.href=endpoint+encodeURIComponent(number);a.textContent=number;a.className='registration-profile-link';a.title='Open profile';
            fragment.appendChild(a);last=start+number.length;found=true;
        }
        if(found){fragment.appendChild(document.createTextNode(text.slice(last)));node.parentNode.replaceChild(fragment,node);}
    }
    function scan(node){
        if(node.nodeType===Node.TEXT_NODE){linkText(node);return;}
        if(node.nodeType!==Node.ELEMENT_NODE||node.matches(excluded)||node.closest(excluded))return;
        var walker=document.createTreeWalker(node,NodeFilter.SHOW_TEXT);var textNodes=[];while(walker.nextNode())textNodes.push(walker.currentNode);textNodes.forEach(linkText);
    }
    scan(root);
    new MutationObserver(function(mutations){mutations.forEach(function(mutation){mutation.addedNodes.forEach(scan);if(mutation.type==='characterData')scan(mutation.target);});}).observe(root,{subtree:true,childList:true,characterData:true});
})();
