/* Unsupported workflow: no runtime sample records or simulated writes. */
(function(){
 'use strict';
 var main=document.querySelector('main .content-inner')||document.querySelector('main');
 if(!main)return;
 var card=document.createElement('section');card.className='card';
 var heading=document.createElement('h1');heading.textContent='Rental requests unavailable';
 var note=document.createElement('p');note.textContent='Approved rental lifecycle integration is not available. No accept or reject action is supported.';note.setAttribute('role','status');
 card.appendChild(heading);card.appendChild(note);main.replaceChildren(card);
 document.querySelectorAll('.modal').forEach(function(node){node.remove();});
})();
