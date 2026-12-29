(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };
  document.addEventListener('submit', function (ev) { var q = ev.target.dataset.confirmar; if (q && !window.confirm(q)) ev.preventDefault(); });
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(function () {});

  /* ---------- Instalar ---------- */
  var ua = navigator.userAgent;
  var ios = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
  var instalada = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  if ($('instalar') && !instalada) {
    if (ios) {
      $('instalar-texto').textContent = 'En iPhone o iPad: abre este enlace en Safari, toca Compartir y elige "Agregar a inicio".';
      $('instalar').hidden = false;
    }
    window.addEventListener('beforeinstallprompt', function (ev) {
      ev.preventDefault();
      $('instalar').hidden = $('instalar-boton').hidden = false;
      $('instalar-boton').onclick = function () { ev.prompt(); ev.userChoice.then(function () { $('instalar').hidden = true; }); };
    });
  }

  /* ---------- Checar con foto y ubicación ---------- */
  var raiz = $('checar');
  if (!raiz) return;
  var tipo = '', turno = 0, flujo = null, vigia = null, limite = null, cam = 'espera', lugar = null, ubi = 'espera', fallas = {}, enviando = false;

  function error(t) { $('c-error').textContent = t || ''; $('c-error').hidden = !t; }
  function ver(id) { ['c-elegir', 'c-captura', 'c-listo'].forEach(function (x) { $(x).hidden = x !== id; }); }
  function apagar() {
    turno++;
    if (flujo) flujo.getTracks().forEach(function (t) { t.stop(); });
    if (vigia !== null) navigator.geolocation.clearWatch(vigia);
    clearTimeout(limite); flujo = vigia = null; $('c-video').srcObject = null;
  }
  function pintar() {
    var malCam = cam === 'mal', malUbi = ubi === 'mal', mal = malCam || malUbi;
    $('c-video').hidden = cam !== 'lista';
    $('c-camara').hidden = cam === 'lista';
    $('c-camara').textContent = malCam ? 'Sin cámara: ' + fallas.cam : 'Abriendo la cámara…';
    $('c-ubicacion').textContent = malUbi ? 'Sin ubicación: ' + fallas.ubi : lugar ? 'Ubicación lista, con un margen de ' + Math.ceil(lugar.accuracy) + ' m.' : 'Buscando tu ubicación…';
    var ayuda = [];
    if (mal) ayuda.push('Puedes registrar con tu PIN. Recursos Humanos verá que ' + (malCam && malUbi ? 'faltaron la foto y la ubicación.' : malCam ? 'faltó la foto.' : 'faltó la ubicación.'));
    if (fallas.permiso) ayuda.push(ios ? 'Para dar permiso: Ajustes del iPhone, Privacidad y seguridad, y activa Cámara y Localización para Safari o para esta app.' : 'Para dar permiso: toca el icono junto a la dirección de la página, abre Permisos y activa Cámara y Ubicación.');
    if (lugar && lugar.accuracy > 200) ayuda.push('Tu equipo entrega una ubicación aproximada. En el celular, activa el GPS y la opción "Ubicación precisa".');
    $('c-ayuda').textContent = ayuda.join(' '); $('c-ayuda').hidden = !ayuda.length;
    $('c-pin-caja').hidden = !mal; $('c-reintentar').hidden = !mal;
    var listo = cam !== 'espera' && ubi !== 'espera' && (!mal || /^\d{6}$/.test($('c-pin').value));
    $('c-enviar').disabled = enviando || !listo;
    $('c-enviar').textContent = enviando ? 'Registrando…' : malCam ? 'Registrar con PIN' : 'Tomar foto y registrar';
  }
  function abrir() {
    apagar(); error('');
    var yo = turno;
    cam = ubi = 'espera'; lugar = null; fallas = {}; ver('c-captura'); pintar();
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { cam = 'mal'; fallas.cam = 'este navegador no la permite'; }
    else {
      navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: 'user', width: { ideal: 640 }, height: { ideal: 480 } } }).then(function (s) {
        if (yo !== turno) { s.getTracks().forEach(function (t) { t.stop(); }); return; }
        flujo = s; var v = $('c-video');
        s.getVideoTracks()[0].addEventListener('ended', function () { if (yo === turno && !enviando) { cam = 'mal'; fallas.cam = 'se desconectó'; pintar(); } });
        v.onloadeddata = function () { if (yo === turno) { cam = 'lista'; pintar(); } };
        v.srcObject = s; var p = v.play(); if (p) p.catch(function () {});
      }).catch(function (e) {
        if (yo !== turno) return;
        cam = 'mal';
        if (e.name === 'NotAllowedError') { fallas.cam = 'no hay permiso'; fallas.permiso = true; }
        else fallas.cam = e.name === 'NotFoundError' || e.name === 'OverconstrainedError' ? 'no se encontró' : e.name === 'NotReadableError' ? 'la usa otra aplicación' : 'no respondió';
        pintar();
      });
    }
    if (!navigator.geolocation) { ubi = 'mal'; fallas.ubi = 'este navegador no la permite'; }
    else {
      // Se queda con la lectura más exacta mientras la persona se acomoda
      vigia = navigator.geolocation.watchPosition(function (p) {
        if (yo !== turno) return;
        if (!lugar || p.coords.accuracy <= lugar.accuracy || Date.now() - lugar.t > 20000) lugar = { latitude: p.coords.latitude, longitude: p.coords.longitude, accuracy: p.coords.accuracy, t: Date.now() };
        ubi = 'lista'; pintar();
      }, function (e) {
        if (yo !== turno || lugar) return;
        if (e.code === 3) return; // sigue buscando hasta el límite
        ubi = 'mal'; fallas.ubi = e.code === 1 ? 'no hay permiso' : 'el equipo no la encontró';
        if (e.code === 1) fallas.permiso = true;
        pintar();
      }, { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 });
    }
    // Mientras aparecen los permisos no se cuenta; después, 25 segundos como máximo
    limite = setTimeout(function () {
      if (yo !== turno) return;
      if (cam === 'espera') { cam = 'mal'; fallas.cam = 'no respondió'; }
      if (ubi === 'espera') { ubi = 'mal'; fallas.ubi = 'tardó demasiado'; }
      pintar();
    }, 25000);
    pintar();
  }
  function tomar() {
    return new Promise(function (ok) {
      var v = $('c-video');
      if (cam !== 'lista' || !v.videoWidth) { ok(null); return; }
      var f = Math.min(1, 640 / Math.max(v.videoWidth, v.videoHeight)), c = document.createElement('canvas');
      c.width = Math.round(v.videoWidth * f); c.height = Math.round(v.videoHeight * f);
      c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
      c.toBlob(ok, 'image/jpeg', 0.75);
    });
  }
  function enviar() {
    if (enviando) return;
    enviando = true; error(''); pintar();
    var corte = new AbortController(), reloj = setTimeout(function () { corte.abort(); }, 30000);
    tomar().then(function (foto) {
      if (!foto && cam === 'lista') { cam = 'mal'; fallas.cam = 'no se pudo tomar la foto'; throw { propio: 'No se pudo tomar la foto. Registra con tu PIN.' }; }
      var d = new FormData();
      d.append('e', raiz.dataset.empresa); d.append('tipo', tipo);
      if (foto) d.append('foto', foto, 'foto.jpg');
      if (lugar) { d.append('lat', lugar.latitude); d.append('lng', lugar.longitude); d.append('precision', lugar.accuracy); }
      if (cam === 'mal' || ubi === 'mal') { d.append('pin', $('c-pin').value); d.append('detalle', [cam === 'mal' ? fallas.cam : '', ubi === 'mal' ? fallas.ubi : ''].filter(Boolean).join('; ')); }
      return fetch('/api/registrar.php', { method: 'POST', body: d, credentials: 'same-origin', headers: { 'X-App': '1' }, signal: corte.signal });
    }).then(function (r) { return r.json().then(function (j) { return [r.status, j]; }); }).then(function (x) {
      enviando = false;
      if (x[0] === 401) { location.reload(); return; }
      if (!x[1].ok) { $('c-pin').value = ''; error(x[1].error); pintar(); if (x[0] === 409) { apagar(); setTimeout(function () { location.reload(); }, 3000); } return; }
      apagar(); $('c-pin').value = '';
      $('c-listo-tipo').textContent = x[1].texto; $('c-listo-hora').textContent = x[1].hora;
      $('c-listo-nota').textContent = x[1].falla ? 'Registrado con PIN, ' + x[1].falla + '.' : 'Registrado con foto y ubicación.';
      ver('c-listo');
    }).catch(function (e) {
      enviando = false; pintar();
      error(e && e.propio ? e.propio : 'Falló la conexión y no sabemos si se registró. Recarga la página y revisa tu último registro.');
    }).finally(function () { clearTimeout(reloj); });
  }
  raiz.querySelectorAll('[data-tipo]').forEach(function (b) {
    b.addEventListener('click', function () { tipo = b.dataset.tipo; $('c-titulo').textContent = b.textContent; abrir(); });
  });
  $('c-pin').addEventListener('input', pintar);
  $('c-enviar').addEventListener('click', enviar);
  $('c-reintentar').addEventListener('click', abrir);
  $('c-cancelar').addEventListener('click', function () { if (enviando) return; apagar(); error(''); $('c-pin').value = ''; ver('c-elegir'); });
  // Al volver a la app se apaga la cámara y se muestra el estado al día
  var salio = 0;
  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { salio = Date.now(); return; }
    if (salio && Date.now() - salio > 300000 && !enviando) location.reload();
  });
  window.addEventListener('pagehide', apagar);
})();
