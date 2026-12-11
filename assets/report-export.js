 'use strict';
document.addEventListener('click',async event=>{
 if(event.target.closest('[data-report-print]')){if(document.fonts)await document.fonts.ready;await Promise.all([...document.images].map(img=>img.decode().catch(()=>{})));window.print();}
 if(event.target.closest('[data-report-back]')){if(history.length>1)history.back();else location.href='?page=dashboard';}
});
