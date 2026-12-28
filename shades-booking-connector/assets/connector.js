(function () {
  'use strict';
  let session;
  const pending = new WeakSet();
  const temporaryKeys = new WeakMap();
  function token() {
    if (!session) session = fetch(ShadesBookingConfig.root + 'session?_shades_session=' + encodeURIComponent(newKey()), {credentials: 'same-origin', cache: 'no-store'})
      .then(async response => {
        const body = await response.json();
        if (!response.ok || !body.token) throw new Error('Unable to prepare the booking form. Refresh and try again.');
        return body.token;
      }).catch(error => { session = null; throw error; });
    return session;
  }
  function newKey() {
    if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
    const bytes = new Uint8Array(24);
    crypto.getRandomValues(bytes);
    return Array.from(bytes, b => b.toString(16).padStart(2, '0')).join('');
  }
  async function request(kind, action, payload, key, refreshed = false) {
    if (!['visit', 'stay'].includes(kind)) throw new Error('Unknown booking type.');
    const currentSession = token();
    const headers = {'Content-Type': 'application/json', 'X-Shades-Token': await currentSession};
    if (key) headers['Idempotency-Key'] = key;
    let response;
    try {
      response = await fetch(ShadesBookingConfig.root + kind + '/' + action, {
        method: 'POST', credentials: 'same-origin', cache: 'no-store', headers,
        body: JSON.stringify(payload)
      });
    } catch (_) {
      if (action === 'hotel-request') throw new Error('Your hotel request was not confirmed. Retry the same request.');
      throw new Error(action === 'create' ? 'Connection lost. Your request may have been received. Contact Shades before submitting again.' : 'Unable to check availability. Try again.');
    }
    let body;
    try { body = await response.json(); }
    catch (_) { throw new Error('The service did not confirm the result. Contact Shades before submitting again.'); }
    if (!response.ok) {
      const error = new Error(body.message || 'Unable to process this booking.');
      error.status = response.status;
      error.code = body.code;
      if (response.status === 403) {
        if (session === currentSession) session = null;
        if (body.code === 'session' && !refreshed && ['availability','quote','calendar'].includes(action)) return request(kind, action, payload, key, true);
      }
      throw error;
    }
    return body;
  }
  function formPayload(form) {
    const payload = {}, guests = [];
    for (const [name, value] of new FormData(form)) {
      const match = name.match(/^guests\[(\d+)\]\[(\w+)\]$/);
      if (match) {
        const index = Number(match[1]);
        if (index > 19) throw new Error('Bookings support up to 20 guests.');
        guests[index] = guests[index] || {};
        guests[index][match[2]] = value;
      } else payload[name] = value;
    }
    if (guests.length) payload.guests = guests.filter(Boolean);
    return payload;
  }
  // Store only a hash and random request key, never guest fields.
  async function submissionKey(form, payload) {
    // HTTP *.local sites may not expose crypto.subtle. Keep the request key
    // in memory there; never persist guest fields as a fallback fingerprint.
    if (!crypto.subtle) {
      const fingerprint = JSON.stringify(payload);
      let saved = temporaryKeys.get(form);
      if (!saved || saved.fingerprint !== fingerprint) {
        saved = {fingerprint, key: newKey()};
        temporaryKeys.set(form, saved);
      }
      return {key: saved.key, name: ''};
    }
    const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(JSON.stringify(payload)));
    const hash = Array.from(new Uint8Array(digest), b => b.toString(16).padStart(2, '0')).join('');
    const name = 'shades-submission:' + location.pathname + ':' + (form.id || form.dataset.shadesBooking) + ':' + hash;
    let key;
    try { key = sessionStorage.getItem(name); } catch (_) { /* Storage may be disabled. */ }
    if (!key) key = newKey();
    try { sessionStorage.setItem(name, key); } catch (_) { /* Server also locks identical submissions. */ }
    return {key, name};
  }
  window.ShadesBooking = {
    membership: async function membershipRequest(action, payload, key, refreshed = false) {
      if (!['prices','login','register','logout','create'].includes(action)) throw new Error('Unknown membership operation.');
      const multipart = payload instanceof FormData;
      const currentSession = token();
      const headers = {'X-Shades-Token': await currentSession};
      if (!multipart) headers['Content-Type'] = 'application/json';
      if (key) headers['Idempotency-Key'] = key;
      let response;
      try {
        response = await fetch(ShadesBookingConfig.root + 'membership/' + action, {
          method:'POST', credentials:'same-origin', cache:'no-store', headers,
          body:multipart ? payload : JSON.stringify(payload || {})
        });
      } catch (_) { throw new Error('The membership service did not confirm the result. Contact Shades before trying again.'); }
      let body;
      try { body = await response.json(); }
      catch (_) { throw new Error('The membership service did not confirm the result. Contact Shades before trying again.'); }
      if (!response.ok) {
        const error = new Error(body.message || 'Membership connection is unavailable.');
        error.status = response.status; error.code = body.code;
        if (response.status === 403) {
          if (session === currentSession) session = null;
          if (body.code === 'session' && action === 'prices' && !refreshed) return membershipRequest(action, payload, key, true);
        }
        throw error;
      }
      return body;
    },
    stayCalendar: (dates, guests, type, nights) => request('stay', 'calendar', {Dates:dates, SearchGuests:guests, SearchType:type, Nights:nights}),
    hotelRequest: (payload, key) => {
      if (!key) return Promise.reject(new Error('A stable hotel request key is required.'));
      return request('stay', 'hotel-request', payload, key);
    },
    stayQuote: payload => request('stay', 'quote', payload),
    quote: payload => request('visit', 'quote', payload),
    availability: (kind, payload) => request(kind, 'availability', payload),
    calendar: (dates, guests) => request('visit', 'calendar', {Dates: dates, SearchGuests: guests}),
    create: (kind, payload, key) => {
      if (!key) return Promise.reject(new Error('Supply a stable unique submission key. Use ShadesBooking.newKey() once per booking.'));
      return request(kind, 'create', payload, key).then(result => {
        if (result.Created && window.ShadesVisitCalendar) window.ShadesVisitCalendar.clearCache();
        return result;
      });
    },
    newKey,
    formPayload
  };
  document.addEventListener('submit', async function (event) {
    const form = event.target;
    if (!form.matches('form[data-shades-booking]')) return;
    event.preventDefault();
    if (pending.has(form) || form.dataset.shadesCompleted === 'true' || !form.reportValidity()) return;
    let output = form.querySelector('[data-shades-result]');
    if (!output) { output = document.createElement('p'); output.dataset.shadesResult = ''; form.appendChild(output); }
    output.setAttribute('role', 'status'); output.setAttribute('aria-live', 'polite');
    const buttons = Array.from(form.querySelectorAll('[type="submit"]'));
    const disabled = buttons.map(button => button.disabled);
    buttons.forEach(button => { button.disabled = true; });
    form.setAttribute('aria-busy', 'true'); pending.add(form);
    output.textContent = 'Sending your booking request…';
    let submission;
    try {
      const payload = formPayload(form);
      submission = await submissionKey(form, payload);
      const result = await window.ShadesBooking.create(form.dataset.shadesBooking, payload, submission.key);
      if (!Number.isInteger(result.Created) || result.Created < 1) throw new Error('No booking reference was received. Contact Shades before submitting again.');
      output.textContent = 'Request received. Reference #' + result.Created + '. Shades will review your request and confirm by email.';
      form.dataset.shadesCompleted = 'true';
      form.dispatchEvent(new CustomEvent('shades:success', {bubbles: true, detail: result}));
    } catch (error) {
      output.textContent = error.message;
      if (submission && [400, 422].includes(error.status)) {
        try { sessionStorage.removeItem(submission.name); } catch (_) { /* Ignore disabled storage. */ }
      }
      form.dispatchEvent(new CustomEvent('shades:error', {bubbles: true, detail: {message: error.message, code: error.code}}));
    } finally {
      pending.delete(form); form.removeAttribute('aria-busy');
      buttons.forEach((button, i) => { button.disabled = form.dataset.shadesCompleted === 'true' || disabled[i]; });
    }
  });
})();
