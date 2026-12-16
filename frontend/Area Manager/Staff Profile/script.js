(function () {
  'use strict';
  var host=document.getElementById('staffProfile'), refresh=document.getElementById('staffRetry');
  var params=new URLSearchParams(location.search), type=params.get('type'), id=params.get('id');
  var valid=['delivery-personnel','technicians'].includes(type) && /^[1-9][0-9]{0,9}$/.test(id || '') && Number(id)<=2147483647;
  var generation=0, stopped=false;
  var back=document.getElementById('staffBack');
  back.href=type==='technicians'?'../Maintenance Technicians/index.html':'../Delivery Personnel/index.html';
  function node(tag,text,className){var el=document.createElement(tag);if(text!==undefined)el.textContent=text;if(className)el.className=className;return el;}
  function active(epoch){return !stopped && !document.hidden && epoch===EquipifyApi.sessionVersion() && document.contains(host);}
  function clear(){generation++;host.replaceChildren();host.setAttribute('aria-busy','false');refresh.disabled=true;}
  EquipifyApi.onSessionChange(function(){stopped=true;clear();});
  window.addEventListener('pagehide',function(){stopped=true;clear();});
  function section(title){var box=node('section',undefined,'card staff-section');box.append(node('h2',title));host.append(box);return box;}
  function details(box,fields,data){var dl=node('dl',undefined,'staff-details');Object.keys(fields).forEach(function(key){dl.append(node('dt',fields[key]),node('dd',data[key]===null || data[key]===undefined || data[key]===''?'Not provided':String(data[key])));});box.append(dl);}
  function render(data,epoch){
    host.replaceChildren();
    var identity=section(type==='technicians'?'Maintenance technician':'Delivery personnel');
    var avatar=node('div',undefined,'staff-photo'), fallback=node('span','No profile photo');avatar.append(fallback);identity.prepend(avatar);
    if(data.has_profile_photo){var img=document.createElement('img');img.alt='Staff profile photo';img.width=112;img.height=112;
      img.onload=function(){if(!active(epoch)){img.remove();return;}fallback.hidden=true;};
      img.onerror=function(){img.remove();fallback.hidden=false;};
      img.src=EquipifyApi.url('/area-manager/'+type+'/'+id+'/photo');avatar.append(img);}
    details(identity,{user_id:'Staff ID',full_name:'Full name',phone:'Contact number',email:'Email',area_name:'Assigned area',account_status:'Account status',availability_status:'Availability',created_at:'Account registered at (Sri Lanka time)'},data);
    if(type==='delivery-personnel'){
      var toggle=node('button',data.availability_status==='available'?'Set unavailable':'Set available','btn-outline');toggle.type='button';toggle.id='staffAvailability';
      var feedback=node('p','', 'staff-unavailable');feedback.id='staffAvailabilityFeedback';feedback.setAttribute('role','status');
      var eligible=data.account_status==='active' && ['available','unavailable'].includes(data.availability_status) && data.delivery_activity && data.delivery_activity.current_total===0;
      toggle.disabled=!eligible;
      if(!eligible)feedback.textContent='Availability changes require an active driver with no outstanding reservations or trips. Busy status cannot be overridden.';
      toggle.addEventListener('click',function(){toggle.disabled=true;feedback.textContent='Saving availability...';
        EquipifyApi.put('/area-manager/delivery-personnel/'+id+'/availability',{availability_status:data.availability_status==='available'?'unavailable':'available',expected_status:data.availability_status}).then(function(res){
          if(!active(epoch))return;
          if(!res.ok){toggle.disabled=false;feedback.textContent=res.error;feedback.setAttribute('role','alert');return;}
          load();
        });
      });identity.append(toggle,feedback);
    }else identity.append(node('p','Availability changes are unavailable until the maintenance assignment policy is integrated.','staff-unavailable'));
    if(type==='delivery-personnel'){
      var licence=section('Driving licence');details(licence,{driving_license_no:'Licence number',license_class:'Licence class',license_expiry:'Licence expiry'},data);
      var activity=data.delivery_activity;
      var history=section('Delivery history in this area');
      if(!activity || !activity.available){history.append(node('p','Unavailable'));return;}
      details(history,{delivered:'Delivered records',cancelled:'Cancelled records'},activity.counts);
      history.append(node('p','Counts describe stored delivery records in this area. They are not rental completion or performance ratings.'));
      var current=section('Current delivery assignments and vehicles');
      current.append(node('p',activity.current_total+' current reservation(s) or trip(s). Vehicles belong to delivery assignments, not permanently to this staff member.'));
      if(!activity.current_items.length)current.append(node('p','No current delivery assignments.'));
      activity.current_items.forEach(function(item){var card=node('article',undefined,'staff-delivery');card.append(node('h3','Delivery #'+item.delivery_id));details(card,{related_reference:'Reference',status:'Status',scheduled_at:'Scheduled start (Sri Lanka time)',vehicle_plate:'Vehicle plate'},item);current.append(card);});
      if(activity.current_total>activity.limit)current.append(node('p','Showing the first '+activity.limit+' records. The delivery board provides the complete area list.'));
      var link=node('a','Open delivery board','btn-outline');link.href='../Delivery Assignments/index.html';current.append(link);
    }else{
      var expertise=section('Technical details');details(expertise,{specialization:'Specialization',years_experience:'Years of experience',bio:'Profile description'},data);
      var categories=(data.service_categories || []).map(function(c){return c.name+(Number(c.is_active)?'':' (inactive category)');});
      expertise.append(node('p','Registered service categories: '+(categories.length?categories.join(', '):'Not provided')));
      expertise.append(node('p','Qualifications: unavailable; no qualification records are supported.'));
      var maintenance=section('Maintenance assignments and history');maintenance.append(node('p','Unavailable: authoritative maintenance assignment and history workflows are not integrated.','staff-unavailable'));
    }
  }
  function load(){
    var request=++generation,epoch=EquipifyApi.sessionVersion();
    if(!valid){host.replaceChildren(node('p','Invalid or missing staff profile reference.'));host.setAttribute('aria-busy','false');refresh.disabled=true;return;}
    refresh.disabled=true;host.replaceChildren(node('p','Loading profile...'));host.setAttribute('aria-busy','true');
    EquipifyApi.get('/area-manager/'+type+'/'+id).then(function(res){
      if(!active(epoch) || request!==generation)return;
      host.setAttribute('aria-busy','false');refresh.disabled=false;
      if(!res.ok){var title=res.status===404?'Profile not found':res.status===401?'Sign in required':res.status===403?'Access denied':'Could not load profile';var error=node('div',undefined,'card staff-section');error.setAttribute('role','alert');error.append(node('h2',title),node('p',res.error));host.replaceChildren(error);return;}
      render(res.data,epoch);
    });
  }
  refresh.addEventListener('click',load);load();
})();
