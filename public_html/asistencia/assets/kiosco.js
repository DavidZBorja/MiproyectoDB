(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  var raiz = $('kiosco'), zona = raiz.dataset.zona;
  // El reloj usa la hora del servidor, no la del dispositivo
  var base = raiz.dataset.ahora * 1000, inicio = performance.now();
  var numero = '', pin = '', paso = 'numero', ocupado = false, espera = null;

  function ahora() { return new Date(base + performance.now() - inicio); }
  function tic() {
    var d = ahora();
    $('reloj').textContent = d.toLocaleTimeString('es-MX', { timeZone: zona, hour12: false });
    $('fecha').textContent = d.toLocaleDateString('es-MX', { timeZone: zona, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
  }
  tic(); setInterval(tic, 500);

  function ver(id) { ['paso-datos', 'paso-accion', 'paso-listo'].forEach(function (x) { $(x).hidden = x !== id; }); }
  function error(t) { $('error').textContent = t || ''; $('error').hidden = !t; }
  function programar(seg) { clearTimeout(espera); espera = setTimeout(reiniciar, seg * 1000); }
  function pintar() {
    $('pregunta').textContent = paso === 'numero' ? 'Escribe tu número' : 'Escribe tu PIN';
    $('pantalla').textContent = paso === 'numero' ? numero : '•'.repeat(pin.length);
    $('cancelar').hidden = paso === 'numero' && !numero;
  }
  function reiniciar() { clearTimeout(espera); numero = pin = ''; paso = 'numero'; error(''); pintar(); ver('paso-datos'); }

  function enviar(tipo) {
    if (ocupado) return;
    ocupado = true; error(''); raiz.setAttribute('aria-busy', 'true');
    clearTimeout(espera);
    var corte = new AbortController(), t = setTimeout(function () { corte.abort(); }, 15000);
    fetch('/api/checar.php', { method: 'POST', credentials: 'same-origin', signal: corte.signal, headers: { 'Content-Type': 'application/json', 'X-Kiosco': '1' }, body: JSON.stringify({ numero: numero, pin: pin, tipo: tipo || '' }) })
      .then(function (r) { return r.json().then(function (d) { return [r.status, d]; }); })
      .then(function (x) {
        var d = x[1];
        if (x[0] === 401) { location.reload(); return; }
        if (!d.ok) { reiniciar(); error(d.error); programar(8); return; }
        if (tipo) {
          $('listo-tipo').textContent = d.texto; $('listo-hora').textContent = d.hora; $('listo-nombre').textContent = d.nombre;
          numero = pin = ''; ver('paso-listo'); programar(4); return;
        }
        $('saludo').textContent = d.nombre;
        $('ultima').textContent = d.ultima ? 'Último registro: ' + d.ultima : 'Este es tu primer registro.';
        $('acciones').replaceChildren.apply($('acciones'), d.acciones.map(function (a) {
          var b = document.createElement('button'); b.type = 'button'; b.className = 'grande'; b.textContent = a.texto;
          b.addEventListener('click', function () { enviar(a.tipo); }); return b;
        }));
        ver('paso-accion'); programar(20);
      })
      .catch(function () {
        reiniciar();
        error(tipo ? 'Sin conexión: no sabemos si se registró. Vuelve a entrar y revisa tu último registro.' : 'Sin conexión. Revisa el internet e intenta de nuevo.');
        programar(12);
      })
      .finally(function () { clearTimeout(t); ocupado = false; raiz.removeAttribute('aria-busy'); });
  }
  function tecla(k) {
    if (ocupado || $('paso-datos').hidden) return;
    error(''); programar(30);
    if (k === 'Borrar') {
      if (paso === 'pin' && !pin) paso = 'numero';
      else if (paso === 'pin') pin = pin.slice(0, -1); else numero = numero.slice(0, -1);
    } else if (k === 'Seguir') {
      if (paso === 'numero' && numero) paso = 'pin';
    } else if (paso === 'numero') { if (numero.length < 9) numero += k; }
    else if (pin.length < 6) pin += k;
    pintar();
    if (paso === 'pin' && pin.length === 6) enviar('');
  }
  document.querySelectorAll('[data-tecla]').forEach(function (b) { b.addEventListener('click', function () { tecla(b.dataset.tecla); }); });
  document.addEventListener('keydown', function (ev) {
    if (/^[0-9]$/.test(ev.key)) { tecla(ev.key); ev.preventDefault(); }
    else if (ev.key === 'Backspace') { tecla('Borrar'); ev.preventDefault(); }
    else if (ev.key === 'Enter' && !$('paso-datos').hidden && !(document.activeElement && document.activeElement.dataset.tecla)) { tecla('Seguir'); ev.preventDefault(); }
  });
  $('cancelar').addEventListener('click', reiniciar);
  $('salir').addEventListener('click', reiniciar);
  // Recarga cada 6 horas para tomar versiones nuevas, solo si nadie lo usa
  setInterval(function () { if (!numero && !ocupado && !$('paso-datos').hidden) location.reload(); }, 6 * 3600 * 1000);
  pintar();
})();
