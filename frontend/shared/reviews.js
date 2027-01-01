/* ==========================================================================
   Equipify — shared ratings (vanilla JS, load after api.js, with reviews.css)

     EquipifyReviews.prompts(reviews, about, onSaved)
         what the signed-in user can rate: a "Rate <name>" button for each, or
         the stars they gave. null when there is nothing to rate. `reviews` is the
         array the API puts on a rental, a job and a delivery:
         [{context, item_id, role, name, rating: null | 1-5}]
     EquipifyReviews.card(review)     one received review, from GET /reviews
     EquipifyReviews.stars(rating)    five stars, `rating` of them filled

   POST /reviews  {context, item_id, rating, comment}
   ========================================================================== */

(function () {
  'use strict';

  var ROLES = {
    customer: 'Customer',
    renting_party: 'Renting party',
    freelance_worker: 'Freelance worker',
    delivery_personnel: 'Delivery personnel'
  };
  var WORDS = ['', 'Poor', 'Fair', 'Good', 'Very good', 'Excellent'];
  var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

  function el(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined && text !== null) node.textContent = text;
    return node;
  }

  function star(filled) {
    var span = el('span', 'icon icon-sm review-star' + (filled ? ' icon-fill is-filled' : ''), 'star');
    span.setAttribute('aria-hidden', 'true');
    return span;
  }

  function stars(rating) {
    var wrap = el('span', 'review-stars');
    wrap.setAttribute('role', 'img');
    wrap.setAttribute('aria-label', rating + ' out of 5 stars');
    for (var i = 1; i <= 5; i++) wrap.appendChild(star(i <= rating));
    return wrap;
  }

  /* ---------------- The dialog: one for the page, built when it is first needed ---------------- */

  var dialog = null;

  function build() {
    dialog = { box: el('dialog', 'review-dialog') };
    var form = el('form');
    form.noValidate = true;
    dialog.title = el('h3', 'type-headline-sm');
    dialog.title.id = 'review-dialog-title';
    dialog.box.setAttribute('aria-labelledby', dialog.title.id);
    dialog.about = el('p', 'review-dialog__about');

    var choice = el('fieldset', 'review-choice');
    choice.appendChild(el('legend', null, 'Your rating'));
    dialog.inputs = [1, 2, 3, 4, 5].map(function (value) {
      var label = el('label');
      var input = el('input');
      input.type = 'radio';
      input.name = 'review-rating';
      input.value = value;
      input.setAttribute('aria-label', value + (value === 1 ? ' star, ' : ' stars, ') + WORDS[value]);
      label.appendChild(input);
      label.appendChild(star(false));
      choice.appendChild(label);
      return input;
    });
    dialog.word = el('span', 'review-choice__word');
    choice.appendChild(dialog.word);
    choice.addEventListener('change', drawChoice);

    var label = el('label', 'review-dialog__label', 'Comment (optional)');
    label.htmlFor = 'review-comment';
    dialog.comment = el('textarea');
    dialog.comment.id = 'review-comment';
    dialog.comment.rows = 4;
    dialog.comment.maxLength = 1000;
    dialog.comment.placeholder = 'What went well, and what could be better?';
    dialog.error = el('p', 'review-dialog__error');
    dialog.error.setAttribute('role', 'alert');

    var actions = el('div', 'review-dialog__actions');
    var cancel = el('button', 'btn-outline', 'Cancel');
    cancel.type = 'button';
    cancel.addEventListener('click', function () { dialog.box.close(); });
    dialog.submit = el('button', 'btn-primary', 'Send Rating');
    dialog.submit.type = 'submit';
    actions.appendChild(cancel);
    actions.appendChild(dialog.submit);

    [dialog.title, dialog.about, choice, label, dialog.comment,
      el('p', 'review-dialog__hint', 'They can see this, and you can\'t change it later.'),
      dialog.error, actions].forEach(function (node) { form.appendChild(node); });
    form.addEventListener('submit', send);
    dialog.form = form;
    dialog.box.appendChild(form);
    document.body.appendChild(dialog.box);
  }

  function chosen() {
    var picked = dialog.inputs.filter(function (input) { return input.checked; })[0];
    return picked ? Number(picked.value) : 0;
  }

  function drawChoice() {
    var rating = chosen();
    dialog.inputs.forEach(function (input, index) {
      var on = index < rating;
      input.nextSibling.classList.toggle('icon-fill', on);
      input.nextSibling.classList.toggle('is-filled', on);
    });
    dialog.word.textContent = WORDS[rating];
    dialog.error.textContent = '';
  }

  function open(review, about, onSaved) {
    if (!dialog) build();
    dialog.review = review;
    dialog.onSaved = onSaved;
    dialog.form.reset();
    dialog.title.textContent = 'Rate ' + review.name;
    dialog.about.textContent = about;
    dialog.submit.disabled = false;
    drawChoice();
    dialog.box.showModal();
  }

  function send(event) {
    event.preventDefault();
    if (dialog.submit.disabled) return;
    var rating = chosen();
    if (!rating) {
      dialog.error.textContent = 'Choose 1 to 5 stars.';
      return dialog.inputs[0].focus();
    }
    dialog.submit.disabled = true;
    EquipifyApi.post('/reviews', {
      context: dialog.review.context,
      item_id: dialog.review.item_id,
      rating: rating,
      comment: dialog.comment.value
    }).then(function (res) {
      dialog.submit.disabled = false;
      if (!res.ok && res.status !== 409) {
        dialog.error.textContent = res.fields.rating || res.fields.comment || res.error;
        return;
      }
      // 409: it was rated in another tab, and loading again shows that.
      dialog.box.close();
      dialog.onSaved();
    });
  }

  /* ---------------- On the cards ---------------- */

  function prompts(reviews, about, onSaved) {
    if (!reviews.length) return null;
    var wrap = el('div', 'review-prompts');
    reviews.forEach(function (review) {
      var what = review.role === 'delivery_personnel' ? 'delivery by ' + review.name : review.name;
      if (review.rating !== null) {
        var line = el('p', 'review-prompts__given', 'You rated ' + what + ' ');
        line.appendChild(stars(review.rating));
        wrap.appendChild(line);
        return;
      }
      var button = el('button', 'review-prompts__button');
      button.type = 'button';
      button.appendChild(star(false));
      button.appendChild(el('span', null, 'Rate ' + what));
      button.addEventListener('click', function () { open(review, about, onSaved); });
      wrap.appendChild(button);
    });
    return wrap;
  }

  /** '5 Nov 2026' in Sri Lanka time, as it was stored. */
  function date(text) {
    var part = text.slice(0, 10).split('-');
    return Number(part[2]) + ' ' + MONTHS[Number(part[1]) - 1] + ' ' + part[0];
  }

  function card(review) {
    var box = el('article', 'card review-card');
    var head = el('div', 'review-head');
    var who = el('div');
    who.appendChild(el('div', 'review-author', review.reviewer.name));
    who.appendChild(el('div', 'review-role', ROLES[review.reviewer.role] + ' · ' + review.about));
    head.appendChild(who);
    head.appendChild(el('span', 'review-time', date(review.created_at)));
    box.appendChild(head);
    box.appendChild(stars(review.rating));
    if (review.comment) box.appendChild(el('p', 'review-quote', review.comment));
    return box;
  }

  window.EquipifyReviews = { prompts: prompts, card: card, stars: stars };
})();
