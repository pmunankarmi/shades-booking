(function () {
  'use strict';
  // Price checks only. This component has no booking-creation action.
  class StayRequest {
    constructor(api, onState) { this.api = api; this.onState = onState; this.sequence = 0; }
    invalidate() { this.sequence++; this.onState({status:'empty'}); }
    async load(payload) {
      const sequence = ++this.sequence;
      this.onState({status:'loading'});
      try {
        const [availability, quote] = await Promise.all([
          this.api.availability('stay', payload), this.api.stayQuote(payload)
        ]);
        if (sequence !== this.sequence) return;
        if (!['Available','Unavailable','Closed'].includes(availability.Result)) throw new Error('Availability could not be verified.');
        this.onState({status:'ready', availability:availability.Result, quote, payload});
      } catch (error) {
        if (sequence === this.sequence) this.onState({status:'error', message:error.message || 'Unable to check this stay. Try again.'});
      }
    }
  }
  function mount(root) {
    if (root.dataset.shadesMounted) return;
    root.dataset.shadesMounted = 'true';
    root.classList.add('shades-stay');
    root.innerHTML = '<div class="shades-stay-fields">' +
      '<label>Accommodation<select data-stay-type><option value="glamp-1">Glamping</option><option value="chalet-1">Chalet</option><option value="villa-1">Villa</option></select></label>' +
      '<label>Check-in<input data-stay-in type="date" required></label>' +
      '<label>Check-out<input data-stay-out type="date" required></label>' +
      '<label>Guests<input data-stay-guests type="number" min="1" max="2" step="1" value="2" required></label></div>' +
      '<p class="shades-stay-help">Choose up to 14 nights. Availability and prices refresh when your selection changes.</p>' +
      '<button type="button" data-stay-refresh>Check availability &amp; price</button>' +
      '<div data-stay-status role="status" aria-live="polite">Choose your dates to check a stay.</div>' +
      '<div data-stay-result hidden><p data-stay-summary></p><dl>' +
      '<div><dt>Stay price before tax</dt><dd data-charge="price"></dd></div>' +
      '<div><dt>VAT</dt><dd data-charge="vatAmount"></dd></div>' +
      '<div><dt>Municipality fee</dt><dd data-charge="municipalityFeeAmount"></dd></div>' +
      '<div class="shades-stay-total"><dt>Total including taxes</dt><dd data-charge="totalWithTaxes"></dd></div></dl>' +
      '<p>Quote from Shades. Prices and availability may change until your reservation is confirmed.</p></div>' +
      '<p class="shades-stay-help">Availability and price preview only. This form does not submit bookings.</p>';
    const type = root.querySelector('[data-stay-type]'), start = root.querySelector('[data-stay-in]');
    const end = root.querySelector('[data-stay-out]'), guests = root.querySelector('[data-stay-guests]');
    const status = root.querySelector('[data-stay-status]'), result = root.querySelector('[data-stay-result]');
    const refresh = root.querySelector('[data-stay-refresh]');
    const now = new Date();
    const today = [now.getFullYear(), String(now.getMonth()+1).padStart(2,'0'), String(now.getDate()).padStart(2,'0')].join('-');
    start.min = today; end.min = today;
    let timer;
    const money = value => 'SAR ' + Number(value).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
    const request = new StayRequest(window.ShadesBooking, state => {
      result.hidden = true;
      root.setAttribute('aria-busy', state.status === 'loading' ? 'true' : 'false');
      refresh.disabled = state.status === 'loading';
      status.dataset.state = state.status;
      if (state.status === 'empty') status.textContent = 'Choose valid dates and guests to check your stay.';
      if (state.status === 'loading') status.textContent = 'Checking live availability and price…';
      if (state.status === 'error') status.textContent = state.message;
      if (state.status === 'ready') {
        status.textContent = state.availability === 'Available' ? 'Available' : state.availability === 'Closed' ? 'Closed for these dates' : 'Sold out for these dates';
        status.dataset.state = state.availability;
        if (state.availability !== 'Available') return;
        root.querySelector('[data-stay-summary]').textContent = type.options[type.selectedIndex].text + ' · ' + state.payload.SearchDateStart + ' to ' + state.payload.SearchDateEnd + ' · ' + state.payload.SearchGuests + (state.payload.SearchGuests === 1 ? ' guest' : ' guests');
        for (const field of ['price','vatAmount','municipalityFeeAmount','totalWithTaxes']) root.querySelector('[data-charge="'+field+'"]').textContent = money(state.quote[field]);
        result.hidden = false;
      }
    });
    function payload(report) {
      end.min = start.value || today;
      const fields = [start,end,guests];
      if (fields.some(field => !field.checkValidity())) { if (report) fields.find(field => !field.checkValidity()).reportValidity(); return; }
      if (!start.value || !end.value) return;
      const nights = (Date.parse(end.value+'T00:00:00Z') - Date.parse(start.value+'T00:00:00Z')) / 86400000;
      if (nights < 1 || nights > 14) { status.textContent = 'Choose a check-out date 1–14 nights after check-in.'; return; }
      return {SearchType:type.value,SearchDateStart:start.value,SearchDateEnd:end.value,SearchGuests:Number(guests.value)};
    }
    function change() {
      clearTimeout(timer); request.invalidate();
      const data = payload(false);
      if (data) timer = setTimeout(() => request.load(data),350);
    }
    for (const field of [type,start,end,guests]) field.addEventListener('change',change);
    refresh.addEventListener('click',() => { clearTimeout(timer); request.invalidate(); const data=payload(true); if (data) request.load(data); });
    return request;
  }
  window.ShadesStayQuote = {mount, Request:StayRequest};
  document.querySelectorAll('[data-shades-stay]').forEach(mount);
})();
