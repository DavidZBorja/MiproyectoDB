// Prospector TI · panel. Todo el texto de los prospectos entra con textContent, nunca como HTML.
(function () {
  'use strict';
  const $ = (s) => document.querySelector(s);
  const csrf = $('meta[name=csrf]').content;
  const filtros = $('#filtros');
  const estados = [...$('#l-estado').options].map((o) => o.value);
  let pagina = 1, leads = [], abierto = null, turno = 0;

  function el(etiqueta, clase, texto) {
    const n = document.createElement(etiqueta);
    if (clase) n.className = clase;
    if (texto !== undefined) n.textContent = texto;
    return n;
  }
  const modal = (id) => bootstrap.Modal.getOrCreateInstance($(id));

  async function api(ruta, datos) {
    const o = { headers: { 'X-CSRF': csrf }, credentials: 'same-origin' };
    if (datos instanceof FormData) Object.assign(o, { method: 'POST', body: datos });
    else if (datos) { o.method = 'POST'; o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(datos); }
    let r, j;
    try { r = await fetch('api/' + ruta, o); } catch { throw new Error('Sin conexión. Revisa tu internet.'); }
    if (r.status === 401) { location.href = 'login.php'; throw new Error('Tu sesión terminó.'); }
    try { j = await r.json(); } catch { throw new Error('El servidor no respondió bien (' + r.status + ').'); }
    if (!j.ok) throw new Error(j.error || 'No se pudo completar.');
    return j;
  }

  function avisar(texto, accion, alHacer) {
    const t = el('div', 'toast'), c = el('div', 'd-flex align-items-center p-3 gap-3');
    t.setAttribute('role', 'status');
    c.append(el('div', 'me-auto', texto));
    if (accion) {
      const b = el('button', 'btn btn-sm btn-primary flex-shrink-0', accion);
      b.addEventListener('click', () => { toast.hide(); alHacer(); });
      c.append(b);
    }
    const x = el('button', 'btn-close flex-shrink-0'); x.setAttribute('aria-label', 'Cerrar'); x.dataset.bsDismiss = 'toast'; c.append(x);
    t.append(c); $('#avisos').append(t);
    const toast = new bootstrap.Toast(t, { delay: accion ? 15000 : 6000 });
    t.addEventListener('hidden.bs.toast', () => t.remove());
    toast.show();
  }

  /* ---------- Lista ---------- */
  function parametros() {
    const p = new URLSearchParams(new FormData(filtros));
    [...p.keys()].forEach((k) => { if (!p.get(k)) p.delete(k); });
    return p;
  }

  async function cargar() {
    const p = parametros(), mio = ++turno;
    $('#b-exportar').href = 'export.php?' + p;
    p.set('pagina', pagina);
    let j;
    try { j = await api('listar.php?' + p); } catch (x) { return avisar(x.message); }
    if (mio !== turno) return;   // llegó tarde: ya hay otra búsqueda en curso
    leads = j.leads; pagina = j.pagina;
    ['total', 'web', 'm365', 'alta', 'seguimiento'].forEach((k) => { $('#k-' + k).textContent = j.metricas[k].toLocaleString('es-MX'); });
    const b = $('#b-pendientes');
    b.hidden = !j.metricas.sin_auditar; b.textContent = 'Auditar pendientes (' + j.metricas.sin_auditar + ')';
    $('#filas').replaceChildren(...leads.map(fila));
    const v = $('#vacio');
    v.hidden = leads.length > 0;
    v.textContent = j.metricas.total ? 'Ningún prospecto coincide con estos filtros.' : 'Aún no hay prospectos. Busca negocios, agrega uno o importa un CSV.';
    $('#cuenta').textContent = j.total + (j.total === 1 ? ' prospecto' : ' prospectos') + (j.paginas > 1 ? ' · página ' + j.pagina + ' de ' + j.paginas : '');
    $('#ant').disabled = j.pagina <= 1; $('#sig').disabled = j.pagina >= j.paginas;
    const activos = parametros().toString();
    document.querySelectorAll('.metrica').forEach((m) => m.classList.toggle('activa', new URLSearchParams(JSON.parse(m.dataset.filtro)).toString() === activos));
  }

  const tono = (e) => ({ ok: 'bien', m365: 'bien', google: 'bien', sin_redireccion: 'medio', no_verificado: 'medio', '': 'sub', no_aplica: 'sub' })[e] ?? 'mal';

  function insignias(l) {
    const c = el('div', 'd-flex flex-wrap gap-1');
    [['opp_web', 'Web'], ['opp_m365', 'M365'], ['opp_mantenimiento', 'Mantenimiento']].forEach(([k, t]) => { if (+l[k]) c.append(el('span', 'badge opp', t)); });
    return c;
  }

  function botonWhatsapp(l) {
    const a = el('a', 'btn btn-sm btn-success' + (l.whatsapp ? '' : ' disabled'));
    a.append(el('i', 'bi bi-whatsapp'));
    a.setAttribute('aria-label', 'Escribir por WhatsApp a ' + l.nombre);
    if (!l.whatsapp) { a.setAttribute('aria-disabled', 'true'); return a; }
    a.href = l.whatsapp; a.target = '_blank'; a.rel = 'noopener';
    a.addEventListener('click', () => { if (l.estado === 'Pendiente') avisar('¿Le escribiste a ' + l.nombre + '?', 'Marcar contactado', () => guardar(l.id, { estado: 'Contactado' })); });
    return a;
  }

  function fila(l) {
    const tr = el('tr');
    const c1 = el('td'), n = el('button', 'nombre', l.nombre);
    n.type = 'button'; n.addEventListener('click', () => detalle(l));
    c1.append(n);
    if (l.origen === 'web') c1.append(' ', el('span', 'badge text-bg-info', 'Escribió en el sitio'));
    c1.append(el('div', 'sub', [l.giro, l.zona].filter(Boolean).join(' · ')));
    if (+l.resenas) c1.append(el('div', 'sub', (l.calificacion ? l.calificacion + ' ★ · ' : '') + l.resenas + ' reseñas'));
    if (l.proximo_contacto && !['Cerrado', 'Descartado'].includes(l.estado)) c1.append(el('div', 'sub medio', 'Seguimiento: ' + l.proximo_contacto.split('-').reverse().join('/')));

    const c2 = el('td', 'd-none d-md-table-cell'); c2.append(el('span', tono(l.web_estado), l.web_texto));
    const c3 = el('td', 'd-none d-md-table-cell'); c3.append(el('span', tono(l.correo_estado), l.correo_texto));
    const c4 = el('td', 'd-none d-xl-table-cell'); c4.append(insignias(l));
    const c5 = el('td'); c5.append(el('span', 'badge p-' + l.prioridad, !l.auditado ? 'Sin auditar' : l.origen === 'web' ? l.prioridad : l.prioridad + ' · ' + l.puntaje));

    const c6 = el('td', 'd-none d-sm-table-cell'), s = el('select', 'form-select form-select-sm e-sel');
    s.setAttribute('aria-label', 'Estado de ' + l.nombre);
    estados.forEach((e) => s.add(new Option(e, e, false, e === l.estado)));
    s.addEventListener('change', () => guardar(l.id, { estado: s.value }));
    c6.append(s);
    const c7 = el('td', 'text-end'); c7.append(botonWhatsapp(l));
    tr.append(c1, c2, c3, c4, c5, c6, c7);
    return tr;
  }

  async function guardar(id, cambios) {
    try { await api('actualizar_lead.php', { id, ...cambios }); avisar('Cambios guardados.'); } catch (x) { avisar(x.message); cargar(); return false; }
    cargar();
    return true;
  }

  /* ---------- Detalle ---------- */
  function detalle(l) {
    abierto = l;
    $('#t-lead').textContent = l.nombre;
    const d = $('#l-datos'); d.replaceChildren();
    const dato = (t, v) => { if (!v) return; const dd = el('dd'); dd.append(v); d.append(el('dt', '', t), dd); };
    const enlace = (href, t) => { const a = el('a', '', t); a.href = href; if (/^https?:/.test(href)) { a.target = '_blank'; a.rel = 'noopener noreferrer'; } return a; };
    dato('Teléfono', l.telefono && enlace('tel:' + l.telefono.replace(/[^\d+]/g, ''), l.telefono));
    dato('Correo', l.correo && enlace('mailto:' + l.correo, l.correo));
    dato('Sitio web', /^https?:\/\//.test(l.url) && enlace(l.url, l.url));
    dato('Dirección', l.direccion);
    dato('Web', l.web_texto + (l.web_detalle ? ' — ' + l.web_detalle : ''));
    dato('Correo empresarial', l.correo_texto + (l.correo_detalle ? ' — ' + l.correo_detalle : ''));
    dato('Oportunidades', insignias(l));
    dato('Prioridad', l.origen === 'web' ? l.prioridad + ' (te escribió desde tu sitio)' : l.prioridad + ' (' + l.puntaje + ' puntos)');
    const w = botonWhatsapp(l); w.append(l.whatsapp ? ' Escribir por WhatsApp' : ' Sin número válido'); dato('Contacto', w);
    $('#l-estado').value = l.estado; $('#l-fecha').value = l.proximo_contacto || ''; $('#l-notas').value = l.notas;
    modal('#m-lead').show();
  }
  $('#f-lead').addEventListener('submit', async (e) => {
    e.preventDefault();
    if (await guardar(abierto.id, Object.fromEntries(new FormData(e.target)))) modal('#m-lead').hide();
  });
  $('#l-eliminar').addEventListener('click', async () => {
    if (!confirm('¿Eliminar a ' + abierto.nombre + '? No se puede deshacer.')) return;
    try { await api('actualizar_lead.php', { id: abierto.id, eliminar: true }); modal('#m-lead').hide(); avisar('Prospecto eliminado.'); } catch (x) { avisar(x.message); }
    cargar();
  });
  $('#l-auditar').addEventListener('click', () => { modal('#m-lead').hide(); auditar([abierto.id]); });

  /* ---------- Auditoría por lotes: un prospecto por petición ---------- */
  const cola = []; let corriendo = false, detener = false, hechos = 0;
  async function auditar(ids) {
    ids.forEach((i) => { if (!cola.includes(i)) cola.push(i); });
    if (corriendo || !cola.length) return;
    corriendo = true; detener = false; hechos = 0;
    let errores = 0, seguidos = 0;
    $('#progreso').hidden = false;
    while (cola.length && !detener) {
      const total = hechos + cola.length;
      $('#p-texto').textContent = 'Auditando ' + (hechos + 1) + ' de ' + total + '…';
      $('#p-barra').style.width = Math.round(hechos / total * 100) + '%';
      try { await api('auditar.php', { id: cola[0] }); seguidos = 0; } catch { errores++; seguidos++; }
      cola.shift(); hechos++;
      if (hechos % 5 === 0) cargar();
      if (seguidos >= 5) break;   // algo falla en el servidor: no insistir
    }
    cola.length = 0; corriendo = false; $('#progreso').hidden = true;
    avisar((detener || seguidos >= 5 ? 'Auditoría detenida: ' : 'Auditoría terminada: ') + (hechos - errores) + ' revisados' + (errores ? ', ' + errores + ' con error' : '') + '.');
    cargar();
  }
  $('#p-detener').addEventListener('click', () => { detener = true; });
  addEventListener('beforeunload', (e) => { if (corriendo) e.preventDefault(); });
  $('#b-pendientes').addEventListener('click', async () => { try { auditar((await api('listar.php?pendientes=1')).ids); } catch (x) { avisar(x.message); } });

  /* ---------- Entradas ---------- */
  function formulario(id, enviar) {
    const f = $(id);
    f.addEventListener('submit', async (e) => {
      e.preventDefault();
      const b = f.querySelector('.modal-footer .btn-primary'); b.disabled = true;
      try { await enviar(f); } catch (x) { avisar(x.message); }
      b.disabled = false;
    });
  }
  const resumen = (n, dup, om) => n + (n === 1 ? ' nuevo' : ' nuevos') + (dup ? ', ' + dup + ' ya existían' : '') + (om ? ', ' + om + ' filas sin nombre' : '') + '.';

  formulario('#f-buscar', async (f) => {
    const d = Object.fromEntries(new FormData(f)), ids = [];
    let dup = 0, siguiente = '', fallo = null;
    for (let i = 0; i < +d.paginas; i++) {
      try {
        const j = await api('buscar_places.php', { giro: d.giro, zona: d.zona, pagina: siguiente });
        ids.push(...j.ids); dup += j.duplicados; siguiente = j.siguiente;
      } catch (x) { fallo = x; break; }
      if (!siguiente) break;
    }
    if (fallo && !ids.length) throw fallo;
    modal('#m-buscar').hide(); avisar(resumen(ids.length, dup) + (fallo ? ' ' + fallo.message : ''));
    pagina = 1; cargar(); auditar(ids);
  });
  formulario('#f-nuevo', async (f) => {
    const j = await api('crear_lead.php', Object.fromEntries(new FormData(f)));
    modal('#m-nuevo').hide(); f.reset(); cargar(); auditar(j.ids);
  });
  formulario('#f-csv', async (f) => {
    const j = await api('importar_csv.php', new FormData(f));
    modal('#m-csv').hide(); f.reset(); avisar(resumen(j.ids.length, j.duplicados, j.omitidas)); pagina = 1; cargar(); auditar(j.ids);
  });
  formulario('#f-ajustes', async (f) => {
    await api('configuracion.php', Object.fromEntries(new FormData(f)));
    modal('#m-ajustes').hide(); avisar('Ajustes guardados.'); cargar();
  });
  async function leerAjustes() {
    try {
      const j = await api('configuracion.php');
      $('#f-ajustes').reset(); $('#a-firma').value = j.firma;
      $('#a-llave-t').textContent = j.llave ? 'Guardada: ' + j.llave + '. Escribe otra solo para cambiarla.' : 'Aún no hay una llave guardada.';
      $('#uso').textContent = j.llave ? 'Este mes: ' + j.usadas + ' de ' + j.tope + ' búsquedas.' : 'Primero guarda tu API Key de Google en Ajustes.';
    } catch (x) { avisar(x.message); }
  }
  $('#m-ajustes').addEventListener('show.bs.modal', leerAjustes);
  $('#m-buscar').addEventListener('show.bs.modal', leerAjustes);

  /* ---------- Filtros y páginas ---------- */
  let espera;
  filtros.addEventListener('submit', (e) => e.preventDefault());
  filtros.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(() => { pagina = 1; cargar(); }, 250); });
  document.querySelectorAll('.metrica').forEach((m) => m.addEventListener('click', () => {
    filtros.reset(); filtros.elements.seguimiento.value = '';
    Object.entries(JSON.parse(m.dataset.filtro)).forEach(([k, v]) => { filtros.elements[k].value = v; });
    pagina = 1; cargar();
  }));
  $('#ant').addEventListener('click', () => { pagina--; cargar(); });
  $('#sig').addEventListener('click', () => { pagina++; cargar(); });
  cargar();
})();
