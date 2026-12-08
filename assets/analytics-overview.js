/* One-time instrument-cluster-style startup. No network requests, no fabricated values. */
(() => {
  'use strict';
  const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
  const ease = t => 1 - Math.pow(1 - t, 3);
  const charts = document.querySelectorAll('.t4y-analytics-svg,.es-an-donut');
  const counters = document.querySelectorAll('[data-an-count]');
  function startChart(chart) {
    if (motion.matches || chart.dataset.anStarted) return;
    chart.dataset.anStarted = '1';
    chart.querySelectorAll('.es-an-slice').forEach(s => {s.style.animationDelay = (Number(s.dataset.anStart)*9)+'ms';s.style.animationDuration = Math.max(100,Number(s.dataset.anShare)*9)+'ms';});
    chart.querySelectorAll('.es-an-col,.es-an-bar').forEach((bar,i) => {bar.style.animationDelay = Math.min(i * 22, 220) + 'ms';});
    chart.classList.add('es-an-animate');
    window.setTimeout(() => chart.classList.remove('es-an-animate'), 1450);
  }
  function startCount(node) {
    if (motion.matches || node.dataset.anStarted) return;
    const target = Number(node.dataset.anCount);
    if (!Number.isFinite(target) || target === 0) return;
    node.dataset.anStarted = '1';
    const final = node.textContent;
    const unit = node.dataset.anUnit;
    const fmt = new Intl.NumberFormat('en-MY', {minimumFractionDigits:unit === 'money' ? 2 : unit === 'percent' ? 1 : 0, maximumFractionDigits:unit === 'money' ? 2 : unit === 'percent' ? 1 : 0});
    let began;
    function step(now) {
      if (began === undefined) began = now;
      const t = Math.min(1,(now-began)/850);
      if (motion.matches || t >= 1 || !node.isConnected) {node.textContent=final;return;}
      node.textContent = (unit === 'money' ? 'RM ' : '') + fmt.format(target*ease(t)) + (unit === 'percent' ? '%' : '');
      requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  }
  // Animate each chart only when first visible. Data refreshed by existing zoom/poll logic stays still.
  if (!motion.matches && 'IntersectionObserver' in window) {
    const observer = new IntersectionObserver(entries => entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      observer.unobserve(entry.target);
      if (entry.target.hasAttribute('data-an-count')) startCount(entry.target); else startChart(entry.target);
    }), {threshold:0.12});
    charts.forEach(c=>observer.observe(c)); counters.forEach(c=>observer.observe(c));
  } else if (!motion.matches) {charts.forEach(startChart);counters.forEach(startCount);}
  // Delegation preserves tooltips after the existing zoom endpoint replaces SVG markup.
  const tooltip = document.createElement('div');
  tooltip.className='es-an-tooltip';tooltip.hidden=true;tooltip.setAttribute('aria-hidden','true');document.body.appendChild(tooltip);
  let current=null;
  function show(target,x,y) {
    current=target;tooltip.textContent=target.dataset.anTip;tooltip.hidden=false;
    const r=tooltip.getBoundingClientRect();tooltip.style.left=Math.max(8,Math.min(innerWidth-r.width-8,x+12))+'px';tooltip.style.top=Math.max(8,Math.min(innerHeight-r.height-8,y-r.height-10))+'px';
  }
  function hide(){tooltip.hidden=true;current=null;}
  document.addEventListener('pointerover',ev=>{const t=ev.target.closest?.('[data-an-tip]');if(t)show(t,ev.clientX,ev.clientY);});
  document.addEventListener('pointermove',ev=>{if(current&&ev.target===current)show(current,ev.clientX,ev.clientY);});
  document.addEventListener('pointerout',ev=>{if(ev.target===current)hide();});
  document.addEventListener('focusin',ev=>{const t=ev.target.closest?.('[data-an-tip]');if(t){const r=t.getBoundingClientRect();show(t,r.left+r.width/2,r.top);}});
  document.addEventListener('focusout',ev=>{if(ev.target===current)hide();});
  document.addEventListener('keydown',ev=>{if(ev.key==='Escape')hide();});
  window.addEventListener('scroll',hide,true);window.addEventListener('resize',hide);
})();
