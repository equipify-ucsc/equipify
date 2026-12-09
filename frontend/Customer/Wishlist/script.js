/* Approved customer-only database wishlist. No browser-local record store. */
(function(){
  'use strict';
  var grid=document.getElementById('wishlist-grid'),notice=document.getElementById('wishlist-announcer'),count=document.getElementById('wishlist-count');
  if(!grid)return;
  var epoch=EquipifyApi.sessionVersion(),stopped=false,countVersion=0;
  function alive(){return !stopped && !document.hidden && epoch===EquipifyApi.sessionVersion() && document.contains(grid);}
  function stop(){stopped=true;countVersion++;grid.textContent='';notice.textContent='';count.textContent='';}
  EquipifyApi.onSessionChange(stop);window.addEventListener('pagehide',stop);
  document.addEventListener('visibilitychange',function(){if(document.hidden)stop();});
  function el(tag,className,text){var n=document.createElement(tag);if(className)n.className=className;if(text!==undefined)n.textContent=text;return n;}
  function card(item){
    var row=el('article','card wishlist-card');row.dataset.equipmentId=item.equipment_id;
    var content=el('div','wishlist-card__body');
    content.appendChild(el('h2','wishlist-card__title',item.title));
    content.appendChild(el('p','',item.type_name+' - '+item.district));
    content.appendChild(el('p','',item.status_label));
    content.appendChild(el('p','','Daily rate: LKR '+Number(item.daily_rate_lkr).toLocaleString('en-LK',{minimumFractionDigits:2,maximumFractionDigits:2})));
    var link=el('a','btn-outline','View Equipment');link.href='../Detailed page/index.html?id='+encodeURIComponent(item.equipment_id);content.appendChild(link);
    var remove=el('button','btn-outline','Remove');remove.type='button';remove.dataset.remove=String(item.equipment_id);
    remove.addEventListener('click',function(){
      if(!alive() || remove.disabled)return;remove.disabled=true;notice.textContent='Removing saved equipment...';
      EquipifyApi.del('/customer/wishlist/'+encodeURIComponent(item.equipment_id)).then(function(res){
        if(!alive() || !document.contains(remove))return;remove.disabled=false;
        if(!res.ok){notice.textContent=res.error;return;}
        notice.textContent='Removed from your wishlist.';list.reload();
      });
    });
    content.appendChild(remove);row.appendChild(content);return row;
  }
  var list=EquipifyList.create({endpoint:'/customer/wishlist',sessionScoped:true,container:grid,
    source:function(params){var version=++countVersion;count.textContent='Loading...';return EquipifyApi.query('/customer/wishlist',params).then(function(res){if(alive() && version===countVersion)count.textContent=res.ok?res.data.total+' visible saved listings':'Count unavailable';return res;});},
    renderItem:card,searchInput:document.getElementById('wishlist-search'),filters:{sort:document.getElementById('wishlist-sort')},
    pager:document.getElementById('wishlist-pager'),perPage:8,
    emptyMessage:'No saved equipment is currently visible, or none matches this search.'});
  document.getElementById('wishlist-refresh').addEventListener('click',function(){if(alive())list.reload();});
})();
