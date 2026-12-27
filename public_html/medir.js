// Medición propia y anónima: sin cookies, sin identificadores y sin guardar la IP.
// Para no contar tus visitas, abre una vez https://boranos-py.com/?no-medir=1 en cada equipo (?no-medir=0 lo revierte).
(function () {
  var q = new URLSearchParams(location.search);
  try {
    if (q.get('no-medir') === '1') localStorage.setItem('no-medir', '1');
    if (q.get('no-medir') === '0') localStorage.removeItem('no-medir');
    if (localStorage.getItem('no-medir')) return;
  } catch (e) {}
  if (navigator.webdriver || !navigator.sendBeacon) return;

  // De dónde llegó: campaña (utm_source), sitio que lo enlazó o directo. Se recuerda solo en esta pestaña
  var origen = q.get('utm_source') || '';
  try { if (!origen && document.referrer) { var h = new URL(document.referrer).hostname; if (h !== location.hostname) origen = h; } } catch (e) {}
  try {
    if (origen) sessionStorage.setItem('medir_origen', origen);
    else origen = sessionStorage.getItem('medir_origen') || '';
  } catch (e) {}

  function enviar(evento) {
    navigator.sendBeacon('/medir/', JSON.stringify({ evento: evento, pagina: location.pathname, origen: origen || 'directo', equipo: innerWidth < 768 ? 'celular' : 'computadora' }));
  }

  enviar('visita');
  // Los robots casi nunca tocan ni bajan la página: esto separa a las personas
  var senales = ['pointerdown', 'keydown', 'wheel', 'touchmove'];
  function persona() { senales.forEach(function (s) { removeEventListener(s, persona, true); }); enviar('persona'); }
  senales.forEach(function (s) { addEventListener(s, persona, { capture: true, passive: true }); });

  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[href]');
    if (a && a.href.indexOf('https://wa.me/') === 0) enviar('whatsapp');
    else if (a && a.protocol === 'mailto:') enviar('correo');
    else if (e.target.closest('.boc-btn')) enviar('chat');
  }, true);
  // Intentos: los mensajes que sí se envían llegan por correo
  document.addEventListener('submit', function () { enviar('formulario'); }, true);
})();
