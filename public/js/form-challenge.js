document.querySelectorAll('.form-challenge').forEach(field => {
  let mode='image';
  const id=field.querySelector('[name="challenge_id"]');
  const answer=field.querySelector('[name="challenge_answer"]');
  const image=field.querySelector('.captcha-image');
  const question=field.querySelector('[data-challenge-question]');
  const status=field.querySelector('[data-challenge-status]');
  const toggle=field.querySelector('[data-challenge-text]');
  const refresh=field.querySelector('[data-challenge-refresh]');
  async function change(next){
    refresh.disabled=toggle.disabled=true;
    try{
      const url=new URL(field.dataset.refreshUrl,location.origin);
      url.searchParams.set('purpose',field.dataset.purpose);
      url.searchParams.set('mode',next);
      const response=await fetch(url,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
      if(!response.ok)throw Error('refresh failed');
      const data=await response.json();
      id.value=data.id;
      answer.value='';
      mode=next;
      image.hidden=mode==='text';
      question.hidden=mode!=='text';
      question.textContent=data.question||'';
      if(mode==='image')image.src='data:image/png;base64,'+data.image;
      toggle.textContent=mode==='image'?'Use accessible question':'Use image code';
      status.textContent='New security challenge loaded.';
      answer.focus();
    }catch(e){status.textContent='Unable to refresh. Please try again.';}
    finally{refresh.disabled=toggle.disabled=false;}
  }
  refresh.addEventListener('click',()=>change(mode));
  toggle.addEventListener('click',()=>change(mode==='image'?'text':'image'));
});
