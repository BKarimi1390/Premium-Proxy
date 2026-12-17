try { document.documentElement.dataset.theme = localStorage.getItem('theme') || 'light'; } catch {}
try {
  const preferred=matchMedia('(prefers-reduced-motion: reduce)').matches?'off':'on';
  document.documentElement.dataset.motion=localStorage.getItem('pp_motion') || preferred;
} catch {
  document.documentElement.dataset.motion=matchMedia('(prefers-reduced-motion: reduce)').matches?'off':'on';
}
