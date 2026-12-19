(function () {
  'use strict';
  const VALID = ['Available', 'Unavailable', 'Closed'];
  const iso = date => date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
  const parse = date => new Date(Number(date.slice(0,4)), Number(date.slice(5,7))-1, Number(date.slice(8,10)));

  class AvailabilityStore {
    constructor(fetchBatch, now = () => Date.now()) {
      this.fetchBatch = fetchBatch; this.now = now;
      this.cache = new Map(); this.pending = new Map(); this.queue = []; this.running = 0;
    }
    clear() { this.cache.clear(); }
    schedule(task) {
      return new Promise(resolve => { this.queue.push({task, resolve}); this.drain(); });
    }
    drain() {
      while (this.running < 2 && this.queue.length) {
        const item = this.queue.shift(); this.running++;
        Promise.resolve().then(item.task).then(item.resolve, () => item.resolve()).finally(() => { this.running--; this.drain(); });
      }
    }
    async get(dates, guests) {
      if (!Number.isInteger(guests) || guests < 1 || guests > 20) return Object.fromEntries(dates.map(date => [date, 'NeedsGuests']));
      const missing = dates.filter(date => {
        const key = guests + ':' + date, saved = this.cache.get(key);
        return !(saved && saved.expires > this.now()) && !this.pending.has(key);
      });
      for (let i = 0; i < missing.length; i += 7) {
        const chunk = missing.slice(i, i + 7);
        // Defer start until pending entries are registered for all the dates.
        const work = this.schedule(async () => {
          let data;
          try { data = await this.fetchBatch(chunk, guests); } catch (_) { data = {}; }
          const results = {};
          for (const date of chunk) {
            const value = data && data.SearchGuests === guests && data.Dates && data.Dates[date];
            results[date] = VALID.includes(value) ? value : 'Error';
            if (results[date] !== 'Error') this.cache.set(guests + ':' + date, {value: results[date], expires: this.now() + 30000});
          }
          return results;
        });
        for (const date of chunk) {
          const key = guests + ':' + date;
          const pending = work.then(results => results && results[date] || 'Error');
          this.pending.set(key, pending);
          pending.finally(() => { if (this.pending.get(key) === pending) this.pending.delete(key); });
        }
      }
      const pairs = await Promise.all(dates.map(async date => {
        const key = guests + ':' + date, saved = this.cache.get(key);
        return [date, saved && saved.expires > this.now() ? saved.value : await this.pending.get(key) || 'Error'];
      }));
      return Object.fromEntries(pairs);
    }
  }

  const store = new AvailabilityStore((dates, guests) => window.ShadesBooking.calendar(dates, guests));
  class VisitCalendar {
    constructor(root, options = {}) {
      this.root = root; this.options = options; this.locale = options.locale || document.documentElement.lang || 'en';
      this.guests = Number(options.guests || 0); this.selected = options.selected || null;
      this.min = options.min || iso(new Date());
      const maximum = parse(this.min); maximum.setMonth(maximum.getMonth() + 3);
      this.max = options.max || iso(maximum);
      const first = parse(this.selected && this.selected >= this.min && this.selected <= this.max ? this.selected : this.min);
      this.year = first.getFullYear(); this.month = first.getMonth(); this.statuses = {}; this.generation = 0; this.destroyed = false;
      this.root.classList.add('shades-visit-calendar');
      this.click = event => this.onClick(event);
      this.root.addEventListener('click', this.click);
      this.load();
    }
    static clearCache() { store.clear(); }
    dates() {
      const count = new Date(this.year, this.month + 1, 0).getDate(), dates = [];
      for (let day = 1; day <= count; day++) {
        const date = iso(new Date(this.year, this.month, day));
        if (date >= this.min && date <= this.max) dates.push(date);
      }
      return dates;
    }
    isAvailable(date) { return this.statuses[date] === 'Available' && this.guests > 0; }
    update() { if (this.options.onUpdate) this.options.onUpdate(this); }
    setGuests(guests) {
      if (Number(guests) === this.guests) return;
      this.guests = Number(guests); this.generation++;
      const dates = this.dates();
      if (this.selected && !dates.includes(this.selected)) dates.push(this.selected);
      this.statuses = Object.fromEntries(dates.map(date => [date, this.guests > 0 ? 'Loading' : 'NeedsGuests']));
      clearTimeout(this.timer); this.render(); this.update();
      this.timer = setTimeout(() => this.load(), 350);
    }
    async load() {
      if (this.destroyed) return;
      clearTimeout(this.timer);
      const generation = ++this.generation, dates = this.dates(), guests = this.guests;
      if (this.selected && this.selected >= this.min && this.selected <= this.max && !dates.includes(this.selected)) dates.push(this.selected);
      this.statuses = Object.fromEntries(dates.map(date => [date, guests > 0 ? 'Loading' : 'NeedsGuests']));
      this.render(); this.update();
      if (guests < 1 || guests > 20) return;
      const statuses = await (this.options.availabilityStore || store).get(dates, guests);
      if (this.destroyed || generation !== this.generation || guests !== this.guests) return;
      this.statuses = statuses;
      if (this.selected && dates.includes(this.selected) && ['Unavailable', 'Closed'].includes(statuses[this.selected])) {
        const invalid = this.selected; this.selected = null;
        if (this.options.onInvalidSelection) this.options.onInvalidSelection(invalid, statuses[invalid]);
      }
      this.render(); this.update();
    }
    onClick(event) {
      const button = event.target.closest('button');
      if (!button || !this.root.contains(button) || button.disabled) return;
      if (button.dataset.calDirection) {
        this.month += Number(button.dataset.calDirection);
        const date = new Date(this.year, this.month, 1); this.year = date.getFullYear(); this.month = date.getMonth(); this.load();
      } else if (button.hasAttribute('data-cal-retry')) { this.load(); }
      else if (button.dataset.date && this.isAvailable(button.dataset.date)) {
        this.selected = button.dataset.date;
        this.render();
        if (this.options.onSelect) this.options.onSelect(this.selected);
        this.update();
      }
    }
    focus() {
      this.root.scrollIntoView({behavior:'smooth', block:'center'});
      const button = this.root.querySelector('button[data-date]:not(:disabled),button:not(:disabled)');
      if (button) button.focus();
    }
    destroy() { this.destroyed = true; this.generation++; clearTimeout(this.timer); this.root.removeEventListener('click', this.click); }
    render() {
      if (this.destroyed) return;
      const monthStart = new Date(this.year, this.month, 1), monthEnd = new Date(this.year, this.month + 1, 0);
      const heading = new Intl.DateTimeFormat(this.locale, {month:'long', year:'numeric'}).format(monthStart);
      const labels = {Available:'Available', Unavailable:'Sold out', Closed:'Closed', Loading:'Checking availability', Error:'Could not check — retry', NeedsGuests:'Choose guests first', Off:'Outside booking dates'};
      const statuses = Object.values(this.statuses), loading = statuses.includes('Loading'), errors = statuses.includes('Error');
      const stayLabel = this.options.mode === 'stay' ? ' · ' + this.options.stayNights + '-night stay' : '';
      const message = this.guests < 1 ? 'Choose guests to check availability.' : loading ? 'Checking dates for ' + this.guests + (this.guests === 1 ? ' guest…' : ' guests…') : errors ? 'Some dates could not be checked. Retry before choosing a date.' : 'Availability for ' + this.guests + (this.guests === 1 ? ' guest' : ' guests') + stayLabel + ' · From the booking service';
      let html = '<div class="cal-h"><button type="button" data-cal-direction="-1" aria-label="Previous month"' + (iso(monthStart) <= this.min.slice(0,7) + '-01' ? ' disabled' : '') + '>‹</button><b>' + heading + '</b><button type="button" data-cal-direction="1" aria-label="Next month"' + (iso(monthEnd) >= this.max ? ' disabled' : '') + '>›</button></div>';
      html += '<p class="shades-calendar-status" role="status" aria-live="polite">' + message + '</p><div class="cal-dow">';
      for (let weekday = 0; weekday < 7; weekday++) html += '<span>' + new Intl.DateTimeFormat(this.locale, {weekday:'short'}).format(new Date(2026,0,4+weekday)) + '</span>';
      html += '</div><div class="cal-g" role="group" aria-label="' + (this.options.mode === 'stay' ? 'Stay check-in dates' : 'Visit dates') + '" aria-busy="' + loading + '">';
      for (let pad = 0; pad < monthStart.getDay(); pad++) html += '<span class="cal-d empty" aria-hidden="true"></span>';
      for (let day = 1; day <= monthEnd.getDate(); day++) {
        const date = iso(new Date(this.year,this.month,day)), status = this.statuses[date] || 'Off';
        const label = new Intl.DateTimeFormat(this.locale,{weekday:'long',day:'numeric',month:'long',year:'numeric'}).format(parse(date)) + ', ' + labels[status];
        const selected = this.selected === date && status === 'Available';
        html += '<button type="button" class="cal-d ' + (status === 'Available' ? 'av' : status.toLowerCase()) + (selected ? ' sel' : '') + '" data-date="' + date + '" title="' + label + '" aria-label="' + label + '" aria-pressed="' + selected + '"' + (status === 'Available' ? '' : ' disabled') + '>' + day + '</button>';
      }
      html += '</div><div class="cal-legend"><span><i></i>Available</span><span><i class="sold"></i>Sold out</span><span><i class="c"></i>Closed</span><span><i class="unknown"></i>Not checked</span></div>';
      if (errors) html += '<button type="button" class="btn btn-outline" data-cal-retry>Retry availability</button>';
      this.root.innerHTML = html;
    }
  }
  window.ShadesVisitAvailabilityStore = AvailabilityStore;
  window.ShadesVisitCalendar = VisitCalendar;
})();
