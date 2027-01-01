/* ==========================================================================
   Equipify — complaints data over the API (vanilla JS, needs shared/api.js)
   Exposes window.EquipifyComplaints (complaints.js adds initPage to it).

   Used by every role's Complaints page and by the admin's Complaints & Users
   page, which draw from the same labels and choices.

   RULES and CATEGORIES are who each role may complain about and which
   categories fit which party. They are only here so the form can offer the
   right choices: the server enforces the same tables (ComplaintService.php).

     GET  /complaints?q=&status=&category=&page=
     POST /complaints  {against_role, against_name, category, reference,
                        subject, details, evidence: {name, data} | null}
   ========================================================================== */

(function () {
  'use strict';

  var ROLE_LABELS = {
    customer: 'Customer',
    renting_party: 'Renting party',
    freelance_worker: 'Freelance worker',
    maintenance_tech: 'Technician',
    delivery_personnel: 'Delivery personnel'
  };

  /** Who each role may file a complaint against. */
  var RULES = {
    customer: ['renting_party', 'freelance_worker', 'delivery_personnel'],
    renting_party: ['customer', 'freelance_worker', 'delivery_personnel'],
    freelance_worker: ['customer'],
    maintenance_tech: ['renting_party'],
    delivery_personnel: ['customer']
  };

  var ALL = ['customer', 'renting_party', 'freelance_worker', 'delivery_personnel'];

  /** appliesTo: the against-roles a category is offered for. */
  var CATEGORIES = [
    { value: 'equipment_condition', label: 'Equipment condition / not as described', appliesTo: ['renting_party'] },
    { value: 'damage_loss', label: 'Damage or loss of equipment', appliesTo: ['customer', 'freelance_worker', 'delivery_personnel'] },
    { value: 'payment', label: 'Payment or refund issue', appliesTo: ALL },
    { value: 'late_no_show', label: 'Late, no-show or cancellation', appliesTo: ALL },
    { value: 'unsafe_conditions', label: 'Unsafe working conditions', appliesTo: ['customer', 'renting_party'] },
    { value: 'conduct', label: 'Conduct or harassment', appliesTo: ALL },
    { value: 'policy_fraud', label: 'Policy violation or fraud', appliesTo: ALL },
    { value: 'other', label: 'Other', appliesTo: ALL }
  ];

  /** tone = a .badge-status modifier; news = what the complainant reads until there is an outcome. */
  var STATUSES = {
    submitted: { label: 'Submitted', tone: 'pending', news: 'Waiting for an admin' },
    under_review: { label: 'Under review', tone: 'completed', news: 'An admin is looking into it' },
    escalated: { label: 'Escalated', tone: 'rejected', news: 'Waiting for a senior decision' },
    resolved: { label: 'Resolved', tone: 'active', news: '' },
    dismissed: { label: 'Dismissed', tone: 'draft', news: '' }
  };

  var PRIORITIES = {
    low: { label: 'Low', tone: 'completed' },
    medium: { label: 'Medium', tone: 'pending' },
    high: { label: 'High', tone: 'rejected' }
  };

  var SEVERITIES = {
    low: { label: 'Low', tone: 'completed' },
    medium: { label: 'Medium', tone: 'pending' },
    high: { label: 'High', tone: 'rejected' },
    critical: { label: 'Critical', tone: 'rejected' }
  };

  function categoriesFor(againstRole) {
    return CATEGORIES.filter(function (c) { return c.appliesTo.indexOf(againstRole) !== -1; });
  }

  function categoryLabel(value) {
    var found = CATEGORIES.filter(function (c) { return c.value === value; })[0];
    return found ? found.label : value;
  }

  window.EquipifyComplaints = {
    ROLE_LABELS: ROLE_LABELS,
    RULES: RULES,
    CATEGORIES: CATEGORIES,
    STATUSES: STATUSES,
    PRIORITIES: PRIORITIES,
    SEVERITIES: SEVERITIES,
    categoriesFor: categoriesFor,
    categoryLabel: categoryLabel
  };
})();
