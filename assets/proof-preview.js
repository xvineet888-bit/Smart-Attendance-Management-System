document.addEventListener('DOMContentLoaded',()=>{
 const dialog=document.createElement('dialog');dialog.className='proof-preview';dialog.setAttribute('aria-label','Leave proof preview');
 const bar=document.createElement('div');bar.className='proof-preview-bar';const title=document.createElement('strong');title.textContent='Leave proof';const close=document.createElement('button');close.type='button';close.textContent='Close ×';close.onclick=()=>dialog.close();const external=document.createElement('a');external.textContent='Open separately';external.target='_blank';external.rel='noopener';bar.append(title,external,close);
 const frame=document.createElement('iframe');frame.title='Leave proof document';dialog.append(bar,frame);document.body.append(dialog);
 let trigger;dialog.addEventListener('close',()=>{frame.removeAttribute('src');trigger?.focus()});dialog.addEventListener('click',e=>{if(e.target===dialog)dialog.close()});
 document.querySelectorAll('a[href^="proof.php?id="]').forEach(a=>a.addEventListener('click',e=>{if(e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;e.preventDefault();trigger=a;frame.src=a.href+'&preview=1';external.href=a.href;dialog.showModal();close.focus()}));
});
