/* Unsupported workflow: no runtime sample records or simulated writes. */
(function(){
 'use strict';
 var main=document.querySelector('main .content-inner')||document.querySelector('main');
 if(!main)return;
 var card=document.createElement('section');card.className='card';
 var heading=document.createElement('h1');heading.textContent='Maintenance appointments unavailable';
 var note=document.createElement('p');note.textContent='Authoritative maintenance ownership and scheduling are not integrated. No appointment status can be changed.';note.setAttribute('role','status');
 card.appendChild(heading);card.appendChild(note);main.replaceChildren(card);
 document.querySelectorAll('.modal').forEach(function(node){node.remove();});
})();
