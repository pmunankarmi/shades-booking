(function () {
  'use strict';
  const quoteFields=['price','vatAmount','municipalityFeeAmount','totalWithTaxes'];
  function samePrice(a,b) { return quoteFields.every(field=>Number(a[field])===Number(b[field])); }
  class StaySubmission {
    constructor(api) { this.api=api; this.pending=false; this.uncertain=false; this.reference=null; this.fingerprint=null; this.key=null; }
    async submit(selection, guests, reviewedQuote, agreement) {
      if (this.pending || this.reference || this.uncertain) throw new Error('This request is already sending or may have been received. Check with Shades before retrying.');
      if (!agreement) throw new Error('Confirm that you want to send this booking request.');
      this.pending=true;
      let creating=false;
      try {
        const [availability,quote]=await Promise.all([this.api.availability('stay',selection),this.api.stayQuote(selection)]);
        if (availability.Result!=='Available') { const error=new Error('This stay is no longer available. Choose another date.'); error.code='stay_unavailable'; throw error; }
        if (!samePrice(quote,reviewedQuote)) { const error=new Error('The live price changed. Review the updated total before submitting.'); error.quote=quote; throw error; }
        const payload={SearchType:selection.SearchType,SearchDateStart:selection.SearchDateStart,SearchDateEnd:selection.SearchDateEnd,guests,agreement:true,Referer:''};
        const fingerprint=JSON.stringify(payload);
        if (fingerprint!==this.fingerprint) { this.fingerprint=fingerprint; this.key=this.api.newKey(); }
        creating=true;
        const response=await this.api.create('stay',payload,this.key);
        if (!Number.isInteger(response.Created) || response.Created<1) throw new Error('The service did not confirm a reference. Contact Shades before retrying.');
        this.reference=response.Created;
        if(window.ShadesStayCalendar) window.ShadesStayCalendar.clearCache();
        return response;
      } catch(error) {
        if (creating && (!error.status || error.status>=500 || error.status===409)) this.uncertain=true;
        throw error;
      } finally { this.pending=false; }
    }
  }
  let guestId=0;
  function mount(root) {
    if(root.dataset.stayBookingMounted) return;
    root.dataset.stayBookingMounted='true';
    const section=document.createElement('section'); section.className='shades-stay-booking'; section.hidden=true;
    section.innerHTML='<button type="button" data-stay-details>Continue to guest details</button><div data-stay-details-panel hidden><h2>Guest details</h2><div data-stay-guests-fields></div><button type="button" data-stay-review>Review booking request</button></div><div data-stay-review-panel hidden><h2>Review your booking request</h2><p data-stay-review-summary></p><p data-stay-review-names></p><p data-stay-review-total></p><p>Your details will be sent to Shades for review. This form does not collect payment. Read the <a href="https://shadesbeach.com/index.php?view=cancellation" target="_blank" rel="noopener">cancellation policy</a>.</p><label class="shades-stay-consent"><input type="checkbox" data-stay-consent required> I confirm these details are accurate and want to send this booking request to Shades.</label><button type="button" data-stay-send>Submit booking request</button></div><p data-stay-booking-status role="status" aria-live="polite"></p>';
    root.appendChild(section);
    const details=section.querySelector('[data-stay-details-panel]'), fields=section.querySelector('[data-stay-guests-fields]'), review=section.querySelector('[data-stay-review-panel]');
    const consent=section.querySelector('[data-stay-consent]'), send=section.querySelector('[data-stay-send]'), status=section.querySelector('[data-stay-booking-status]');
    const submission=new StaySubmission(window.ShadesBooking);
    let current=null, reviewed=null, count=0;
    function invalidateReview() { reviewed=null; review.hidden=true; consent.checked=false; }
    root.addEventListener('shades:stay-quote',event=>{
      if(submission.pending || submission.reference || submission.uncertain) return;
      current=event.detail.status==='ready' && event.detail.availability==='Available' ? event.detail : null;
      invalidateReview(); section.hidden=!current;
    });
    function guestFields(number) {
      const prefix='shades-stay-guest-'+(++guestId)+'-';
      return '<fieldset data-stay-guest><legend>'+ (number===0?'Primary guest':'Guest '+(number+1))+'</legend><div class="shades-stay-fields">'+
        [['forename','First name','text'],['surname','Last name','text'],['ID','ID / passport number (10 characters)','text'],['phone','Phone','tel'],['email','Email','email']].map(([name,label,type])=>'<label for="'+prefix+name+'">'+label+'<input id="'+prefix+name+'" data-guest-field="'+name+'" type="'+type+'" required '+(name==='ID'?'minlength="10" maxlength="10"':name==='phone'?'pattern="[+]?[0-9]{10,15}"':'maxlength="254"')+' autocomplete="off"></label>').join('')+
        '<label>Gender<select data-guest-field="gender" required><option value="">Select</option><option>Male</option><option>Female</option></select></label><label>Age group<select data-guest-field="age" required><option value="">Select</option><option>19-30</option><option>30+</option></select></label></div></fieldset>';
    }
    section.querySelector('[data-stay-details]').addEventListener('click',()=>{
      if(!current) return;
      if(count!==current.payload.SearchGuests) { count=current.payload.SearchGuests; fields.innerHTML=Array.from({length:count},(_,i)=>guestFields(i)).join(''); }
      details.hidden=false; invalidateReview();
    });
    fields.addEventListener('input',invalidateReview); fields.addEventListener('change',invalidateReview);
    section.querySelector('[data-stay-review]').addEventListener('click',()=>{
      if(!current) return;
      const inputs=Array.from(fields.querySelectorAll('input,select'));
      const invalid=inputs.find(input=>!input.checkValidity()); if(invalid) { invalid.reportValidity(); return; }
      const guests=Array.from(fields.querySelectorAll('[data-stay-guest]')).map((field,index)=>{
        const guest={isPrimary:index===0}; field.querySelectorAll('[data-guest-field]').forEach(input=>guest[input.dataset.guestField]=input.value.trim()); return guest;
      });
      reviewed={selection:Object.assign({},current.payload),quote:Object.assign({},current.quote),guests};
      section.querySelector('[data-stay-review-summary]').textContent=root.querySelector('[data-stay-summary]').textContent;
      section.querySelector('[data-stay-review-names]').textContent=guests.map(guest=>guest.forename+' '+guest.surname).join(', ');
      section.querySelector('[data-stay-review-total]').textContent='Total including taxes: SAR '+Number(reviewed.quote.totalWithTaxes).toFixed(2);
      consent.checked=false; review.hidden=false; status.textContent='Review the details, then choose Submit booking request when ready.';
    });
    send.addEventListener('click',async()=>{
      if(!reviewed || !current || !consent.checked) { consent.reportValidity(); return; }
      const controls=Array.from(root.querySelectorAll('input,select,button')), disabled=controls.map(control=>control.disabled);
      controls.forEach(control=>control.disabled=true); status.textContent='Rechecking availability and price, then sending your request…';
      try {
        const response=await submission.submit(reviewed.selection,reviewed.guests,reviewed.quote,consent.checked);
        status.textContent='Booking request received. Reference #'+response.Created+'. Awaiting Shades review. No payment was processed by this form.';
        review.hidden=true; details.hidden=true;
        section.querySelector('[data-stay-details]').hidden=true;
        fields.innerHTML=''; reviewed=null;
      } catch(error) {
        status.textContent=error.message;
        if(!submission.uncertain) {
          controls.forEach((control,index)=>control.disabled=disabled[index]);
          if(error.quote) {
            reviewed.quote=error.quote; current.quote=error.quote;
            for(const field of quoteFields) root.querySelector('[data-charge="'+field+'"]').textContent='SAR '+Number(error.quote[field]).toFixed(2);
            section.querySelector('[data-stay-review-total]').textContent='Updated total including taxes: SAR '+Number(error.quote.totalWithTaxes).toFixed(2);
          }
          consent.checked=false;
          if(error.code==='stay_unavailable') { reviewed=null; review.hidden=true; window.ShadesStayCalendar.clearCache(); root.querySelector('[data-stay-refresh]').click(); }
        } else { status.textContent+=' Do not send another request; contact Shades to check whether it was received.'; }
      }
    });
    return submission;
  }
  window.ShadesStayBooking={mount,Submission:StaySubmission};
  document.querySelectorAll('[data-shades-stay]').forEach(mount);
})();
