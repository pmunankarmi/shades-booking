(function () {
  'use strict';
  const Store = window.ShadesVisitAvailabilityStore;
  const scheduler = new Store(() => {});
  const stores = new Map();
  function addDays(date, days) {
    const d = new Date(Number(date.slice(0,4)),Number(date.slice(5,7))-1,Number(date.slice(8,10)));
    d.setDate(d.getDate()+days);
    return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');
  }
  function getStore(type, nights) {
    const key = type+':'+nights;
    if (!stores.has(key)) {
      const store = new Store(async(dates, guests) => {
        const data = await window.ShadesBooking.stayCalendar(dates,guests,type,nights);
        return data && data.SearchType === type && data.Nights === nights ? data : {SearchGuests:guests,Dates:{}};
      });
      store.schedule = task => scheduler.schedule(task);
      if (stores.size >= 20) stores.delete(stores.keys().next().value);
      stores.set(key,store);
    }
    return stores.get(key);
  }
  class StayCalendar extends window.ShadesVisitCalendar {
    constructor(root, options = {}) {
      const type = options.type || 'glamp-1', nights = Number(options.nights || 1);
      super(root,Object.assign({},options,{mode:'stay',stayNights:nights,availabilityStore:getStore(type,nights)}));
      this.type = type; this.nights = nights;
    }
    setContext(type, guests, nights) {
      nights = Number(nights); guests = Number(guests);
      if (this.type === type && this.nights === nights && this.guests === guests) return;
      this.type = type; this.nights = nights; this.options.stayNights = nights;
      this.options.availabilityStore = getStore(type,nights);
      this.guests = guests; this.generation++;
      this.statuses = Object.fromEntries(this.dates().map(date=>[date,guests > 0 ? 'Loading' : 'NeedsGuests']));
      clearTimeout(this.timer); this.render(); this.update();
      this.timer = setTimeout(()=>this.load(),350);
    }
    static clearCache() { for (const store of stores.values()) store.clear(); }
    static addDays(date, nights) { return addDays(date,nights); }
  }
  window.ShadesStayCalendar = StayCalendar;
})();
