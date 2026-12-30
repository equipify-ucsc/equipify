/* Shared complaint UI. Uses session-authenticated JSON APIs and the existing list helper. */
(function () {
  'use strict';
  var table = document.getElementById('complaintTable');
  if (!table) return;
  var role = document.body.dataset.requireAuth;
  var reviewer = role === 'admin' || role === 'area_manager';
  var endpoint = role === 'freelance_worker' ? '/freelancer/complaints' : '/complaints';
  var roles = { customer: 'Customer', renting_party: 'Renting Party', freelance_worker: 'Freelance Worker',
    maintenance_tech: 'Maintenance Technician', delivery_personnel: 'Delivery Personnel' };
  var statuses = { open: 'Open', under_review: 'Under Review', resolved: 'Resolved', dismissed: 'Dismissed', escalated: 'Escalated' };
  var form = document.getElementById('complaintForm');
  var message = document.getElementById('complaintMessage');
  var lastFocus;
  var severityLabels = { low: 'Low', medium: 'Medium', high: 'High', critical: 'Critical' };
  var priorityLabels = { P1: 'P1: Urgent', P2: 'P2: High', P3: 'P3: Normal', P4: 'P4: Low' };
  var sessionPaused = false;
  if (role === 'area_manager') {
    var revision = 0;
    function refreshArea() {
      var current = ++revision;
      table.tBodies[0].replaceChildren();
      message.textContent = '';
      if (sessionPaused || document.hidden) return;
      EquipifyApi.get('/area-manager/complaints').then(function (result) {
        if (current !== revision) return;
        message.textContent = result.ok ? result.data.length + ' routed complaints' : result.error;
        if (result.ok) result.data.forEach(function (item) {
          var tr = element('tr');
          ['complaint_id','category','subject','status','created_at'].forEach(function (key) {
            tr.appendChild(element('td', item[key]));
          });
          table.tBodies[0].appendChild(tr);
        });
      });
    }
    EquipifyApi.onSessionChange(function () { sessionPaused = true; refreshArea(); });
    document.addEventListener('visibilitychange', refreshArea);
    refreshArea();
    return;
  }

  function element(tag, text, className) {
    var node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
  }
  function notify(text, error) {
    message.textContent = text;
    message.className = error ? 'form-error' : 'complaint-success';
    message.hidden = false;
  }
  function errorText(res) {
    var fields = Object.values(res.fields || {});
    return fields.length ? fields.join(' ') : res.error;
  }
  function openModal(id) {
    var modal = document.getElementById(id);
    // Reloading a stale dialog must retain the original table focus target.
    if (!modal.classList.contains('is-open')) lastFocus = document.activeElement;
    modal.classList.add('is-open');
    modal.querySelector('button, select, input').focus();
  }
  function closeModal(modal) {
    modal.classList.remove('is-open');
    if (modal.id === 'complaintDetailsModal') {
      detailsVersion++;
      document.getElementById('complaintDetailsContent').textContent = '';
    }
    if (lastFocus) lastFocus.focus();
  }
  document.querySelectorAll('[data-complaint-open]').forEach(function (button) {
    button.addEventListener('click', function () {
      openModal(button.dataset.complaintOpen);
      if (form) loadTargets();
    });
  });
  document.querySelectorAll('[data-complaint-close]').forEach(function (button) {
    button.addEventListener('click', function () { closeModal(button.closest('.modal-backdrop')); });
  });
  document.querySelectorAll('[data-complaint-modal]').forEach(function (modal) {
    modal.addEventListener('click', function (event) { if (event.target === modal) closeModal(modal); });
    modal.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeModal(modal);
      if (event.key !== 'Tab') return;
      var controls = Array.from(modal.querySelectorAll('button:not(:disabled), input:not(:disabled), select:not(:disabled), textarea:not(:disabled), a[href]'));
      var first = controls[0], last = controls[controls.length - 1];
      if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
      if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
  });

  function row(item) {
    var tr = element('tr');
    var fields = ['complaint_id'];
    if (reviewer) fields.push('complainant_name', 'complainant_role');
    fields.push('against_name');
    if (reviewer) fields.push('against_role');
    fields.push('category', 'subject', 'created_at', 'status');
    if (role === 'admin') fields.push('severity', 'priority');
    fields.forEach(function (key) {
      var value = item[key];
      if (key === 'severity') value = severityLabels[value] || 'Unclassified';
      if (key === 'priority') value = priorityLabels[value] || 'Unclassified';
      if (key.indexOf('_role') !== -1) value = roles[value] || value;
      if (key === 'against_name' && !value) value = 'Deleted user';
      var cell = element('td', key === 'status' ? '' : value);
      if (key === 'status') cell.appendChild(element('span', statuses[value] || value,
        'badge-status ' + (value === 'resolved' ? 'badge-status--active' : 'badge-status--pending')));
      tr.appendChild(cell);
    });
    var action = element('td');
    var button = element('button', 'View Details', 'btn-outline btn-sm');
    button.type = 'button';
    button.addEventListener('click', function () { showDetails(item.complaint_id); });
    action.appendChild(button);
    tr.appendChild(action);
    return tr;
  }
  var list = EquipifyList.create({
    endpoint: endpoint, container: table.tBodies[0], searchInput: document.getElementById('complaintSearch'),
    filters: { status: document.getElementById('statusFilter'), category: document.getElementById('categoryFilter'),
      severity: document.getElementById('severityFilter'), priority: document.getElementById('priorityFilter') },
    pager: document.getElementById('complaintPager'), countLabel: document.getElementById('complaintCount'),
    columns: role === 'admin' ? 12 : 7, perPage: reviewer ? 3 : 10, sessionScoped: true,
    emptyMessage: reviewer ? 'No complaints match these filters.' : 'No complaints submitted yet.', renderItem: row
  });
  table.querySelectorAll('[data-complaint-sort]').forEach(function (button) {
    button.addEventListener('click', function () {
      var direction = button.dataset.direction === 'asc' ? 'desc' : 'asc';
      table.querySelectorAll('[data-complaint-sort]').forEach(function (other) {
        other.removeAttribute('data-direction');
        other.closest('th').setAttribute('aria-sort', 'none');
      });
      button.dataset.direction = direction;
      button.closest('th').setAttribute('aria-sort', direction === 'asc' ? 'ascending' : 'descending');
      list.setParam('sort', button.dataset.complaintSort, true);
      list.setParam('direction', direction);
    });
  });

  var detailsVersion = 0;
  function clearPrivateContent() {
    detailsVersion++;
    document.querySelectorAll('[data-complaint-modal]').forEach(function (modal) { modal.classList.remove('is-open'); });
    document.getElementById('complaintDetailsContent').textContent = '';
    if (form) { form.reset(); form.elements.against_user_id.textContent = ''; }
    message.textContent = ''; message.hidden = true;
  }
  EquipifyApi.onSessionChange(function () { sessionPaused = true; clearPrivateContent(); });
  document.addEventListener('visibilitychange', function () { if (document.hidden) clearPrivateContent(); });
  window.addEventListener('pagehide', clearPrivateContent);
  function showDetails(id) {
    if (sessionPaused) return;
    var version = ++detailsVersion;
    var content = document.getElementById('complaintDetailsContent');
    content.textContent = 'Loading complaint...';
    openModal('complaintDetailsModal');
    EquipifyApi.get('/complaints/' + id).then(function (res) {
      if (version !== detailsVersion) return;
      content.textContent = '';
      if (!res.ok) { content.appendChild(element('p', res.error, 'form-error')); return; }
      var item = res.data;
      var fields = { complaint_id: 'Complaint ID', complainant_name: 'Complainant', complainant_role: 'Complainant Role',
        against_name: 'Against', against_role: 'Against Role', category: 'Category', subject: 'Subject',
        description: 'Description', created_at: 'Submitted Date', status: 'Status' };
      var dl = element('dl', undefined, 'complaint-details');
      Object.keys(fields).forEach(function (key) {
        var value = item[key];
        if (key.indexOf('_role') !== -1) value = roles[value] || value;
        if (key === 'status') value = statuses[value] || value;
        if (key === 'against_name' && !value) value = 'Deleted user';
        dl.appendChild(element('dt', fields[key]));
        dl.appendChild(element('dd', value));
      });
      content.appendChild(dl);
      if (item.resolution_outcome) {
        dl.appendChild(element('dt', 'Resolution outcome'));
        dl.appendChild(element('dd', item.resolution_outcome));
        dl.appendChild(element('dt', 'Resolved at'));
        dl.appendChild(element('dd', item.resolved_at));
      }
      if (role === 'admin') {
        ['dismissal_reason','dismissed_at','escalation_reason','escalated_at'].forEach(function (key) {
          if (item[key]) { dl.appendChild(element('dt', key.replace(/_/g, ' '))); dl.appendChild(element('dd', item[key])); }
        });
        var history = element('section'); history.setAttribute('aria-label', 'Complaint history');
        history.appendChild(element('h3', 'Action history'));
        var historyState = element('p', 'Loading history...'); historyState.setAttribute('role', 'status'); history.appendChild(historyState);
        content.appendChild(history);
        function loadHistory() {
          historyState.textContent = 'Loading history...';
          EquipifyApi.get('/complaints/' + id + '/history').then(function (response) {
            if (version !== detailsVersion || sessionPaused) return;
            historyState.textContent = response.ok ? (response.data.length ? '' : 'No actions recorded.') : response.error;
            if (!response.ok) {
              var retry = element('button', 'Retry history', 'btn-outline btn-sm'); retry.type = 'button';
              retry.addEventListener('click', function () { retry.remove(); loadHistory(); }); history.appendChild(retry); return;
            }
            var timeline = element('ol', undefined, 'complaint-timeline');
            response.data.forEach(function (action) {
              var entry = element('li');
              entry.appendChild(element('p', action.created_at + ' - ' + action.action_type.replace(/_/g, ' ')));
              entry.appendChild(element('p', (statuses[action.previous_status] || 'Unknown') + ' -> ' + (statuses[action.new_status] || 'Unknown') + ' | Actor ID: ' + (action.actor_user_id || 'Deleted user')));
              ['severity','priority'].forEach(function (field) {
                if (action.action_type === field + '_changed') entry.appendChild(element('p', field + ': ' + (action['previous_' + field] || 'Unclassified') + ' -> ' + (action['new_' + field] || 'Unclassified')));
              });
              if (action.sanction_id) entry.appendChild(element('p', 'Sanction #' + action.sanction_id + ': ' + action.previous_account_status + ' -> ' + action.new_account_status));
              entry.appendChild(element('p', action.workflow_reason || action.description)); timeline.appendChild(entry);
            });
            history.appendChild(timeline);
          });
        }
        loadHistory();
      }
      if (role === 'admin') {
        dl.appendChild(element('dt', 'Severity')); dl.appendChild(element('dd', severityLabels[item.severity] || 'Unclassified'));
        dl.appendChild(element('dt', 'Priority')); dl.appendChild(element('dd', priorityLabels[item.priority] || 'Unclassified'));
      }
      if (item.attachment_url) {
        var link = element('a', 'View Evidence', 'btn-outline btn-sm');
        link.href = EquipifyApi.url('/complaints/' + item.complaint_id + '/attachment');
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        content.appendChild(link);
      }
      if (role === 'admin') {
        function save(path, payload, controls) {
          if (version !== detailsVersion || sessionPaused || document.hidden) return;
          controls.forEach(function (control) { control.disabled = true; });
          var feedback = element('p', 'Saving...', 'type-body-md');
          feedback.setAttribute('role', 'status'); content.appendChild(feedback);
          EquipifyApi.post(path, payload).then(function (result) {
            if (version !== detailsVersion || sessionPaused) return;
            if (!result.ok) {
              feedback.textContent = errorText(result); feedback.className = 'form-error';
              if (result.status === 409) {
                feedback.textContent += ' Reload details and review the current values before retrying.';
                var reload = element('button', 'Reload details', 'btn-outline btn-sm'); reload.type = 'button';
                reload.addEventListener('click', function () { showDetails(id); }); content.appendChild(reload);
              } else controls.forEach(function (control) { control.disabled = false; });
              return;
            }
            closeModal(document.getElementById('complaintDetailsModal'));
            notify('Complaint updated successfully.'); list.reload();
          });
        }
        var routePath = '/admin/complaints/' + id + '/area';
        Promise.all([EquipifyApi.get(routePath), EquipifyApi.get('/admin/areas')]).then(function (responses) {
          if (version !== detailsVersion || sessionPaused || !responses.every(function (r) { return r.ok; })) return;
          var previous = Number(responses[0].data.review_area_id || 0);
          var area = element('select', undefined, 'select-filter');
          area.setAttribute('aria-label', 'Share complaint summary with area');
          area.add(new Option('Admin only', '0'));
          responses[1].data.forEach(function (row) {
            if (row.is_active || Number(row.area_id) === previous) area.add(new Option(row.name, row.area_id));
          });
          area.value = String(previous);
          var route = element('button', 'Update area access', 'btn-outline btn-sm');
          route.type = 'button';
          route.onclick = function () { save(routePath, {previous: previous, area_id: area.value}, [area, route]); };
          content.append(element('p', 'Share subject, category, date and status with area managers'), area, route);
        });
        var sanctions = element('section', undefined, 'complaint-sanctions');
        sanctions.setAttribute('aria-label', 'Target account sanctions');
        sanctions.appendChild(element('h3', 'Target account'));
        sanctions.appendChild(element('p', 'Account status: ' + (item.target_account_status || 'Unavailable')));
        var sanctionFeedback = element('p', item.sanctions_supported ? 'Loading sanction history...' : 'Sanctions are unavailable until the pending migration is installed.');
        sanctionFeedback.setAttribute('role', 'status'); sanctions.appendChild(sanctionFeedback);
        content.appendChild(sanctions);
        if (item.sanctions_supported) {
          function loadSanctions() {
            sanctionFeedback.textContent = 'Loading sanction history...';
            EquipifyApi.get('/complaints/' + id + '/sanctions').then(function (response) {
              if (version !== detailsVersion || sessionPaused) return;
              sanctionFeedback.textContent = response.ok ? (response.data.length ? '' : 'No sanctions linked to this complaint.') : response.error;
              if (!response.ok) {
                var retry = element('button', 'Retry sanction history', 'btn-outline btn-sm'); retry.type = 'button';
                retry.addEventListener('click', function () { retry.remove(); loadSanctions(); }); sanctions.appendChild(retry); return;
              }
              var history = element('ol', undefined, 'complaint-sanction-history');
              response.data.forEach(function (entry) {
                history.appendChild(element('li', '#' + entry.sanction_id + ' | ' + entry.created_at + ' | ' + entry.previous_status + ' -> ' + entry.new_status + ' | Admin ID: ' + entry.actor_user_id + ' | ' + entry.reason));
              });
              sanctions.appendChild(history);
            });
          }
          loadSanctions();
        }
        var sanctionActions = element('div', undefined, 'complaint-sanction-actions'); sanctions.appendChild(sanctionActions);
        (item.sanction_actions || []).forEach(function (action) {
          var name = action === 'suspend' ? 'Suspend User' : 'Ban User';
          var button = element('button', name, 'btn-outline btn-sm'); button.type = 'button';
          button.addEventListener('click', function () {
            sanctionActions.textContent = '';
            var decision = element('form', undefined, 'complaint-decision complaint-sanction-form');
            var label = element('label', name + ' reason (Admin only)');
            var reason = element('textarea'); reason.id = 'sanction-reason'; reason.required = true; reason.maxLength = 255; label.htmlFor = reason.id;
            var confirmLabel = element('label'); var confirmation = element('input'); confirmation.type = 'checkbox'; confirmation.required = true;
            confirmLabel.appendChild(confirmation); confirmLabel.appendChild(document.createTextNode(' Confirm ' + name.toLowerCase() + ': ' + (item.against_name || 'target') + ' (#' + item.against_user_id + '). This does not close the complaint.'));
            var submit = element('button', 'Confirm ' + name, 'btn-primary btn-sm'); submit.type = 'submit';
            var cancel = element('button', 'Cancel', 'btn-outline btn-sm'); cancel.type = 'button'; cancel.addEventListener('click', function () { showDetails(id); });
            [label,reason,confirmLabel,submit,cancel].forEach(function (node) { decision.appendChild(node); });
            decision.addEventListener('submit', function (event) {
              event.preventDefault(); if (submit.disabled || !decision.reportValidity()) return;
              if (!reason.value.trim()) { reason.setCustomValidity('Enter a sanction reason.'); reason.reportValidity(); return; }
              save('/complaints/' + id + '/' + action + '-target', {reason:reason.value.trim(),confirmed:true,expected_version:item.complaint_version}, Array.from(content.querySelectorAll('button, select, textarea, input')));
            });
            reason.addEventListener('input', function () { reason.setCustomValidity(''); });
            sanctionActions.appendChild(decision); reason.focus();
          });
          sanctionActions.appendChild(button);
        });
        if (item.classification_supported) {
          var classification = element('form', undefined, 'complaint-classification');
          var selects = {};
          [['severity', severityLabels], ['priority', priorityLabels]].forEach(function (entry) {
            var label = element('label', entry[0] === 'severity' ? 'Severity' : 'Priority');
            var select = element('select', undefined, 'select-filter'); select.id = 'classification-' + entry[0]; label.htmlFor = select.id;
            select.appendChild(new Option('Unclassified', ''));
            Object.keys(entry[1]).forEach(function (key) { select.appendChild(new Option(entry[1][key], key)); });
            select.value = item[entry[0]] || ''; selects[entry[0]] = select;
            classification.appendChild(label); classification.appendChild(select);
          });
          var classify = element('button', 'Save classification', 'btn-primary btn-sm'); classify.type = 'submit'; classification.appendChild(classify);
          classification.addEventListener('submit', function (event) {
            event.preventDefault(); if (classify.disabled) return;
            save('/complaints/' + id + '/classification', {severity: selects.severity.value || null,
              priority: selects.priority.value || null, expected_version: item.complaint_version}, Array.from(content.querySelectorAll('button, select, textarea, input')));
          });
          content.appendChild(classification);
        } else content.appendChild(element('p', 'Classification is unavailable until the pending database migration is approved and installed.'));
        var actions = element('div', undefined, 'modal-actions');
        var transitions = {open: ['under_review'], under_review: ['resolved','dismissed','escalated'], escalated: ['under_review','resolved','dismissed'], resolved: [], dismissed: []};
        if (!item.workflow_supported) content.appendChild(element('p', 'Workflow is unavailable until the pending workflow migration is installed.'));
        (item.workflow_supported ? transitions[item.status] || [] : []).forEach(function (status) {
          var names = {under_review: 'Mark Under Review', resolved: 'Resolve', dismissed: 'Dismiss', escalated: 'Escalate'};
          var button = element('button', names[status], 'btn-primary btn-sm'); button.type = 'button';
          button.addEventListener('click', function () {
            if (status === 'under_review') {
              save('/complaints/' + id + '/status', {status: status, expected_version: item.complaint_version}, Array.from(content.querySelectorAll('button, select, textarea, input'))); return;
            }
            actions.textContent = '';
            var decision = element('form', undefined, 'complaint-decision');
            var label = element('label', status === 'resolved' ? 'Resolution explanation (visible to complainant)' : names[status] + ' reason (Admin only)');
            var reason = element('textarea'); reason.id = 'workflow-reason'; reason.required = true; reason.maxLength = 2000; label.htmlFor = reason.id;
            var confirmationLabel = element('label');
            var confirmation = element('input'); confirmation.type = 'checkbox'; confirmation.required = true;
            confirmationLabel.appendChild(confirmation); confirmationLabel.appendChild(document.createTextNode(' Confirm ' + names[status].toLowerCase() + ' complaint #' + id));
            var submit = element('button', 'Confirm ' + names[status], 'btn-primary btn-sm'); submit.type = 'submit';
            var cancel = element('button', 'Cancel', 'btn-outline btn-sm'); cancel.type = 'button'; cancel.addEventListener('click', function () { showDetails(id); });
            [label, reason, confirmationLabel, submit, cancel].forEach(function (node) { decision.appendChild(node); });
            decision.addEventListener('submit', function (event) {
              event.preventDefault(); if (submit.disabled || !decision.reportValidity()) return;
              if (!reason.value.trim()) { reason.setCustomValidity('Enter a reason or outcome.'); reason.reportValidity(); return; }
              save('/complaints/' + id + '/' + {resolved:'resolve',dismissed:'dismiss',escalated:'escalate'}[status], {reason: reason.value.trim(), expected_version: item.complaint_version}, Array.from(content.querySelectorAll('button, select, textarea, input')));
            });
            reason.addEventListener('input', function () { reason.setCustomValidity(''); });
            actions.appendChild(decision); reason.focus();
          });
          actions.appendChild(button);
        });
        content.appendChild(actions);
      }
    });
  }

  function options(select, values, placeholder) {
    select.textContent = '';
    select.appendChild(new Option(placeholder, ''));
    values.forEach(function (value) { select.appendChild(new Option(value, value)); });
  }
  EquipifyApi.get('/complaints/metadata').then(function (res) {
    if (!res.ok) { notify(res.error, true); return; }
    var statusSelect = document.getElementById('statusFilter');
    var selectedStatus = statusSelect.value;
    statusSelect.textContent = ''; statusSelect.appendChild(new Option('All statuses', ''));
    res.data.statuses.forEach(function (status) { statusSelect.appendChild(new Option(statuses[status] || status, status)); });
    statusSelect.value = selectedStatus;
    options(document.getElementById('categoryFilter'), res.data.categories, 'All categories');
    if (role === 'admin') {
      ['severityFilter', 'priorityFilter'].forEach(function (id) { document.getElementById(id).disabled = !res.data.classification_supported; });
      table.querySelectorAll('[data-complaint-sort="severity"], [data-complaint-sort="priority"]').forEach(function (button) { button.disabled = !res.data.classification_supported; });
    }
    if (form) options(form.elements.category, res.data.categories, 'Select category');
  });
  function loadTargets() {
    var version = detailsVersion;
    var select = form.elements.against_user_id;
    select.disabled = true;
    options(select, [], 'Loading users...');
    EquipifyApi.get('/complaints/targets').then(function (res) {
      if (version !== detailsVersion || sessionPaused) return;
      options(select, [], res.ok && res.data.length ? 'Select a user' : 'No eligible users available');
      if (!res.ok) { formError(res.error); return; }
      res.data.forEach(function (user) {
        select.appendChild(new Option(user.full_name + ' — ' + (roles[user.role] || user.role), user.user_id));
      });
      select.disabled = false;
    });
  }
  function formError(text) {
    var error = document.getElementById('complaintFormError');
    error.textContent = text;
    error.hidden = false;
  }
  if (!form) return;
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    var version = detailsVersion;
    if (sessionPaused) return;
    document.getElementById('complaintFormError').hidden = true;
    if (!form.reportValidity()) return;
    if (form.elements.against_user_id.disabled) { formError('Wait for eligible users to load.'); return; }
    var button = form.querySelector('[type="submit"]');
    if (button.disabled) return;
    var payload = { against_user_id: Number(form.elements.against_user_id.value), category: form.elements.category.value,
      subject: form.elements.subject.value.trim(), description: form.elements.description.value.trim() };
    var file = form.elements.attachment.files[0];
    if (file && file.size > 5242880) { formError('Supporting evidence must be at most 5 MB.'); return; }
    button.disabled = true;
    var read = file ? new Promise(function (resolve, reject) {
      var reader = new FileReader();
      reader.onload = function () { resolve({ name: file.name, data: String(reader.result).split(',')[1] }); };
      reader.onerror = function () { reject(new Error('Could not read supporting evidence.')); };
      reader.readAsDataURL(file);
    }) : Promise.resolve(null);
    read.then(function (attachment) {
      if (version !== detailsVersion || sessionPaused) throw new Error('Session or view changed. Please reopen the complaint form.');
      if (attachment) payload.attachment = attachment;
      return EquipifyApi.post(endpoint, payload);
    }).then(function (res) {
      if (version !== detailsVersion || sessionPaused) return;
      if (!res.ok) { formError(errorText(res)); return; }
      form.reset();
      closeModal(document.getElementById('complaintModal'));
      notify('Complaint submitted successfully.');
      list.setFilter('status', '', true);
      list.setFilter('category', '', true);
      list.reset();
    }).catch(function (error) { if (version === detailsVersion && !sessionPaused) formError(error.message); }).finally(function () { button.disabled = false; });
  });
})();
