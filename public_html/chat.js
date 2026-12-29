/* BoranOS.py · Asistente de chat que genera leads */
(function () {
  if (window.__boChat) return;
  window.__boChat = true;

  var API = '/tienda/wp-json/boranos/v1/lead';
  var WA = '525564359939';
  var ICON = '/favicon-192.png?v=2';

  var css = '' +
    '.boc-btn{position:fixed;right:22px;bottom:calc(96px + var(--bo-barra,0px));z-index:1000;width:58px;height:58px;border-radius:50%;border:0;background:#1D4ED8;color:#fff;display:grid;place-items:center;cursor:pointer;box-shadow:0 8px 24px -6px rgba(0,0,0,.5);transition:.2s;padding:0}' +
    '.boc-btn:hover{background:#1E40AF}' +
    '.boc-btn svg{width:28px;height:28px}' +
    '.boc-btn .boc-dot{position:absolute;top:2px;right:2px;width:13px;height:13px;border-radius:50%;background:#22D3EE;border:2px solid #1D4ED8}' +
    '.boc-btn.seen .boc-dot{display:none}' +
    '.boc-tease{position:fixed;right:92px;bottom:calc(104px + var(--bo-barra,0px));z-index:1000;max-width:230px;background:#1E293B;color:#E2E8F0;border:1px solid #22D3EE;border-radius:12px 12px 2px 12px;padding:10px 30px 10px 14px;font:500 15px/1.35 "Plus Jakarta Sans",system-ui,sans-serif;box-shadow:0 12px 34px -12px rgba(0,0,0,.6);cursor:pointer;animation:bocIn .3s ease}' +
    '.boc-tease button{position:absolute;top:4px;right:6px;background:none;border:0;color:#B6C2D4;font-size:16px;cursor:pointer;line-height:1}' +
    '.boc-panel{position:fixed;right:22px;bottom:22px;z-index:1001;width:380px;height:min(620px,calc(100vh - 44px));display:none;flex-direction:column;background:#0F172A;border:1px solid #22D3EE;border-radius:16px;overflow:hidden;box-shadow:0 24px 70px -18px rgba(0,0,0,.65);font:500 15px/1.45 "Plus Jakarta Sans",system-ui,sans-serif;color:#E2E8F0}' +
    '.boc-panel.auto{width:350px;height:360px}' +
    '.boc-panel.open{display:flex;animation:bocIn .25s ease}' +
    '@keyframes bocIn{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}' +
    '.boc-head{display:flex;align-items:center;gap:12px;padding:14px 16px;background:#1E293B;border-bottom:1px solid #334155}' +
    '.boc-head img{width:40px;height:40px;border-radius:9px}' +
    '.boc-head b{display:block;font:700 15px/1.3 "Plus Jakarta Sans",system-ui,sans-serif;color:#fff}' +
    '.boc-head small{display:block;font:500 12.5px/1.4 "Plus Jakarta Sans",system-ui,sans-serif;color:#B6C2D4}' +
    '.boc-head small i{display:inline-block;width:8px;height:8px;border-radius:50%;margin-right:6px;background:#34D399;font-style:normal}' +
    '.boc-head small.off i{background:#FBBF24}' +
    '.boc-x{margin-left:auto;background:none;border:0;color:#B6C2D4;font-size:26px;line-height:1;cursor:pointer;padding:4px 6px}' +
    '.boc-x:hover{color:#fff}' +
    '.boc-log{flex:1;overflow-y:auto;padding:16px 14px;display:flex;flex-direction:column;gap:10px;scrollbar-width:thin;scrollbar-color:#334155 transparent}' +
    '.boc-m{max-width:86%;padding:9px 13px;border-radius:14px;white-space:pre-line;word-wrap:break-word}' +
    '.boc-m.bot{align-self:flex-start;background:#1E293B;border:1px solid #334155;border-top-left-radius:4px}' +
    '.boc-m.me{align-self:flex-end;background:#1D4ED8;color:#fff;border-top-right-radius:4px}' +
    '.boc-typing{align-self:flex-start;display:flex;gap:4px;padding:12px 14px;background:#1E293B;border:1px solid #334155;border-radius:14px}' +
    '.boc-typing span{width:7px;height:7px;border-radius:50%;background:#22D3EE;animation:bocDot 1s infinite}' +
    '.boc-typing span:nth-child(2){animation-delay:.15s}.boc-typing span:nth-child(3){animation-delay:.3s}' +
    '@keyframes bocDot{0%,80%,100%{opacity:.25;transform:translateY(0)}40%{opacity:1;transform:translateY(-3px)}}' +
    '.boc-chips{display:flex;flex-wrap:wrap;gap:8px;align-self:stretch}' +
    '.boc-chip{background:transparent;border:1px solid rgba(34,211,238,.6);color:#CFFAFE;border-radius:999px;padding:7px 13px;font:600 14.5px/1.35 "Plus Jakarta Sans",system-ui,sans-serif;cursor:pointer;text-decoration:none;transition:.15s;text-align:left}' +
    '.boc-chip:hover{background:#22D3EE;color:#0F172A}' +
    '.boc-chip.wa{background:#06B6D4;border-color:#06B6D4;color:#0F172A}.boc-chip.wa:hover{background:#22D3EE}' +
    '' +
    '.boc-chip.ghost{border-color:#334155;color:#B6C2D4}.boc-chip.ghost:hover{background:#334155;color:#E2E8F0}' +
    '.boc-datos{display:grid;gap:10px;align-self:stretch;margin:0;padding:14px;background:#1E293B;border:1px solid #334155;border-radius:12px}' +
    '.boc-datos label{display:grid;gap:4px;margin:0;font-weight:600;font-size:15px;color:#E2E8F0}' +
    '.boc-datos input{width:100%;min-height:44px;margin:0;background:#0F172A!important;border:1px solid #64748B!important;border-radius:8px;color:#E2E8F0!important;padding:9px 12px;font:500 16px "Plus Jakarta Sans",system-ui,sans-serif;outline:none}' +
    '.boc-datos input:focus{border-color:#22D3EE!important;box-shadow:0 0 0 2px rgba(34,211,238,.25)}' +
    '.boc-datos button[type=submit]{min-height:46px;background:#22D3EE!important;border:0!important;border-radius:8px!important;color:#0F172A!important;font:700 17px "Plus Jakarta Sans",system-ui,sans-serif!important;letter-spacing:0;text-transform:none;box-shadow:none;cursor:pointer}' +
    '.boc-datos small{font-size:13px;color:#B6C2D4}.boc-datos small a{color:#22D3EE;text-decoration:underline}' +
    '.boc-mal{margin:0;color:#FCA5A5;font-size:15px}.boc-mal:empty{display:none}' +
    '.boc-hp{position:absolute;left:-9999px;width:1px;height:1px;opacity:0}' +
    '@media(max-width:520px){.boc-panel{right:0;bottom:0;width:100%;height:100%;max-height:100dvh;border-radius:0;border:0}.boc-panel.auto{top:auto;width:100%;height:min(410px,64vh);border:1px solid #22D3EE;border-bottom:0;border-radius:16px 16px 0 0}.boc-btn{right:16px;bottom:calc(90px + var(--bo-barra,0px))}.boc-tease{right:84px;bottom:calc(98px + var(--bo-barra,0px))}}';

  var st = document.createElement('style');
  st.textContent = css;
  document.head.appendChild(st);

  /* ---------- Elementos ---------- */
  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }

  var btn = el('button', 'boc-btn');
  btn.type = 'button';
  btn.setAttribute('aria-label', 'Abrir chat de BoranOS.py');
  btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8.5 11h.01M12 11h.01M15.5 11h.01"/></svg><span class="boc-dot"></span>';

  var panel = el('div', 'boc-panel');
  panel.setAttribute('role', 'dialog');
  panel.setAttribute('aria-label', 'Asistente de BoranOS.py');
  var head = el('div', 'boc-head');
  var av = el('img'); av.src = ICON; av.alt = '';
  var ttl = el('div');
  ttl.appendChild(el('b', null, 'Asistente BoranOS.py'));
  var status = el('small');
  ttl.appendChild(status);
  var close = el('button', 'boc-x', '×');
  close.type = 'button';
  close.setAttribute('aria-label', 'Cerrar chat');
  head.appendChild(av); head.appendChild(ttl); head.appendChild(close);

  var log = el('div', 'boc-log');
  log.setAttribute('aria-live', 'polite');
  var hp = el('input', 'boc-hp');
  hp.tabIndex = -1; hp.setAttribute('aria-hidden', 'true'); hp.autocomplete = 'off'; hp.name = 'web';
  panel.appendChild(head); panel.appendChild(log); panel.appendChild(hp);
  document.body.appendChild(btn);
  document.body.appendChild(panel);

  /* ---------- Horario (hora de CDMX) ---------- */
  function nowMx() {
    try {
      var parts = new Intl.DateTimeFormat('en-US', { timeZone: 'America/Mexico_City', weekday: 'short', hour: 'numeric', hourCycle: 'h23' }).formatToParts(new Date());
      var d = '', h = 0;
      parts.forEach(function (p) { if (p.type === 'weekday') d = p.value; if (p.type === 'hour') h = parseInt(p.value, 10); });
      return { day: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(d), hour: h };
    } catch (e) {
      var n = new Date();
      return { day: n.getDay(), hour: n.getHours() };
    }
  }
  function isOpen(saturday) {
    var n = nowMx();
    var dayOk = (n.day >= 1 && n.day <= 5) || (saturday && n.day === 6);
    return dayOk && n.hour >= 9 && n.hour < 18;
  }
  function setStatus() {
    var open = isOpen(false);
    status.className = open ? '' : 'off';
    status.innerHTML = '';
    status.appendChild(el('i'));
    status.appendChild(document.createTextNode(open ? 'En línea · respondemos hoy' : 'Fuera de horario · deja tu mensaje'));
  }

  /* ---------- Utilidades de conversación ---------- */
  function scroll() { log.scrollTop = log.scrollHeight; }
  function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }

  function bot(text) {
    var t = el('div', 'boc-typing');
    t.innerHTML = '<span></span><span></span><span></span>';
    log.appendChild(t); scroll();
    return wait(Math.min(350 + text.length * 8, 1100)).then(function () {
      t.remove();
      log.appendChild(el('div', 'boc-m bot', text));
      scroll();
    });
  }
  function me(text) { log.appendChild(el('div', 'boc-m me', text)); scroll(); }

  // Botones de respuesta. Opciones con href abren enlaces y no cierran la elección.
  function chips(opts) {
    return new Promise(function (resolve) {
      var box = el('div', 'boc-chips');
      opts.forEach(function (o) {
        var c;
        if (o.href) {
          c = el('a', 'boc-chip ' + (o.cls || ''), o.t);
          c.href = o.href;
          if (o.nueva || /^https?:/.test(o.href)) { c.target = '_blank'; c.rel = 'noopener'; }
        } else {
          c = el('button', 'boc-chip ' + (o.cls || ''), o.t);
          c.type = 'button';
          c.addEventListener('click', function () {
            box.remove();
            me(o.t);
            resolve(o);
          });
        }
        box.appendChild(c);
      });
      log.appendChild(box); scroll();
    });
  }

  function waLink(text) { return 'https://wa.me/' + WA + '?text=' + encodeURIComponent(text); }

  /* ---------- Contenido ---------- */
  var TIENDA_ACTIVA = false; // Papelería y tienda en pausa: cambiar a true para que regresen al chat

  var WA_EMPRESA = 'Hola BoranOS.py, me interesa cotizar un proyecto empresarial (Web/App/M365/Odoo).';
  var WA_REPARA = 'Hola BoranOS.py, necesito cotizar reparación o mantenimiento para mi equipo.';
  var WA_PAPEL = 'Hola BoranOS.py, quiero cotizar una lista de papelería o un producto de la tienda.';

  var HOURS = !TIENDA_ACTIVA ? 'Lunes a viernes de 9:00 a 18:00.' : 'Web y ERP, y Reparación: lunes a viernes de 9:00 a 18:00.\nPapelería física: lunes a sábado de 9:00 a 18:00.\nTienda en línea: abierta las 24 horas; te atendemos de lunes a viernes de 9:00 a 18:00.';

  var MENU = [
    { k: 'web', t: '💻 Sitio Web / App a medida' },
    { k: 'empresa', t: '☁️ Microsoft 365 / ERP Odoo' },
    { k: 'reparacion', t: '🔧 Reparar Laptop o PC' },
    { k: 'papeleria', t: '📚 Papelería / Tienda' }
  ].filter(function (o) { return TIENDA_ACTIVA || o.k !== 'papeleria'; });
  var FLOWS = { web: web, empresa: empresa, reparacion: reparacion, papeleria: papeleria };
  var lead = {};

  function menu(first) {
    return bot(first ? '👋 ¡Hola! Bienvenido a BoranOS.py. ¿En qué te podemos ayudar hoy? Elige una opción:' : '¿En qué más te podemos ayudar?')
      .then(function () { return chips(MENU); })
      .then(function (o) { return FLOWS[o.k](); });
  }

  // Cierre de cada flujo: botón de WhatsApp y regreso al menú
  function fin(label, text, extra) {
    return chips([{ t: '💬 ' + label, href: waLink(text), cls: 'wa' }].concat(extra || [], [
      { k: 'faq', t: 'Horarios y preguntas', cls: 'ghost' },
      { k: 'menu', t: '⬅ Menú', cls: 'ghost' }
    ])).then(function (o) { return o.k === 'faq' ? faq() : menu(false); });
  }

  function opciones(list) { return chips(list.map(function (t) { return { t: t }; })); }

  function web() {
    lead = { servicio: 'web' };
    return bot('¡Excelente! ¿Qué tipo de proyecto tienes en mente?')
      .then(function () { return opciones(['Página Web + SEO', 'Sistema / App a medida', 'Tienda en línea', 'Ver demos primero']); })
      .then(function (o) {
        lead.tema = o.t;
        return o.t === 'Ver demos primero' ? demos() : contacto('Déjanos tus datos y agenda tu diagnóstico gratuito de 15 min:', 'WhatsApp o correo');
      });
  }

  function demos() {
    return bot('Estas demos funcionan en línea, con datos ficticios. Ábrelas y pruébalas:')
      .then(function () {
        return chips([
          { t: 'Control de Asistencia', href: '/demos/asistencia/', cls: 'go', nueva: true },
          { t: 'Punto de Venta', href: '/demos/pos/', cls: 'go', nueva: true },
          { t: 'Tienda en línea', href: '/demos/tienda/', cls: 'go', nueva: true },
          { t: 'Entregas a domicilio', href: '/demos/entregas/', cls: 'go', nueva: true },
          { t: 'Entregas UMILLA', href: 'https://umilla.boranos-py.com/demo/', cls: 'go' },
          { k: 'si', t: '✅ Quiero mi diagnóstico gratis' }
        ]);
      })
      .then(function () { return contacto('Déjanos tus datos y agenda tu diagnóstico gratuito de 15 min:', 'WhatsApp o correo'); });
  }

  function empresa() {
    lead = { servicio: 'empresa' };
    return bot('Con gusto. ¿Cuántos usuarios tiene tu empresa?')
      .then(function () { return opciones(['1 a 10', '11 a 50', 'Más de 50']); })
      .then(function (o) {
        lead.tema = o.t + ' usuarios';
        return contacto('¿A quién contactamos? Deja tu nombre y tu correo o WhatsApp corporativo:', 'Correo o WhatsApp corporativo');
      });
  }

  function textoReparacion() {
    return WA_REPARA + (lead.tema === 'Otro' ? '' : ' Falla: ' + lead.tema + '.');
  }
  function reparacion() {
    lead = { servicio: 'reparacion' };
    return bot('¿Qué le pasa a tu equipo?')
      .then(function () { return opciones(['Mantenimiento / Limpieza', 'Equipo lento / Upgrade SSD-RAM', 'No enciende / Pantalla', 'Otro']); })
      .then(function (o) {
        lead.tema = o.t;
        return contacto('Entendido. Déjanos tus datos y te contactamos para cotizar:', 'WhatsApp o correo', textoReparacion());
      });
  }

  function papeleria() {
    return bot('¿Qué necesitas?')
      .then(function () { return opciones(['Enviar foto de lista escolar', 'Impresiones / Copias', 'Ver productos de la tienda']); })
      .then(function (o) {
        var t = o.t, tienda = t === 'Ver productos de la tienda';
        var msg = t === 'Impresiones / Copias' ? 'Mándanos tu archivo por WhatsApp y dinos cuántas copias, a color o en blanco y negro.'
          : tienda ? 'Entra a la tienda o dinos por WhatsApp qué producto buscas y te lo cotizamos.'
          : 'Abre WhatsApp y adjunta la foto de tu lista. Te respondemos con la cotización.';
        return bot(msg + aviso(true)).then(function () {
          return fin(tienda ? 'Cotizar un producto' : 'Enviar por WhatsApp', WA_PAPEL + (tienda ? '' : ' Necesito: ' + (t === 'Impresiones / Copias' ? 'impresiones o copias.' : 'surtir una lista escolar, te envío la foto.')),
            tienda && !/^\/tienda/.test(location.pathname) ? [{ t: '🛒 Ir a la tienda', href: '/tienda/', cls: 'go' }] : []);
        });
      });
  }

  function aviso(saturday) {
    return isOpen(saturday) ? '' : '\nAhorita estamos fuera de horario; te respondemos el siguiente día hábil a partir de las 9:00.';
  }

  // Nombre y contacto en un solo paso
  function validarContacto(v) {
    if (v.indexOf('@') > -1) return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v) ? '' : 'Revisa tu correo.';
    var d = v.replace(/\D/g, '');
    return d.length >= 10 && d.length <= 13 ? '' : 'Escribe un WhatsApp de 10 dígitos o un correo.';
  }
  // directo = mensaje para quien prefiere escribir por WhatsApp sin dejar sus datos
  function contacto(text, label, directo) {
    return bot(text).then(function () {
      return new Promise(function (resolve) {
        var f = el('form', 'boc-datos');
        f.noValidate = true;
        function campo(name, lab, auto, max) {
          var l = el('label', null, lab), i = el('input');
          i.type = 'text'; i.name = name; i.autocomplete = auto; i.maxLength = max; i.required = true;
          l.appendChild(i); f.appendChild(l);
          return i;
        }
        var n = campo('nombre', 'Nombre', 'name', 80), c = campo('contacto', label, 'on', 120);
        n.value = lead.nombre || ''; c.value = lead.contacto || '';
        var e = el('p', 'boc-mal'); e.setAttribute('role', 'alert'); f.appendChild(e);
        var b = el('button', 'boc-enviar', 'Enviar'); b.type = 'submit'; f.appendChild(b);
        var nota = el('small', null, 'Usamos tus datos solo para responderte. ');
        var a = el('a', null, 'Aviso de privacidad'); a.href = '/aviso-de-privacidad'; a.target = '_blank';
        nota.appendChild(a); f.appendChild(nota);
        if (directo) {
          var w = el('a', null, 'Prefiero escribir por WhatsApp'); w.href = waLink(directo); w.target = '_blank'; w.rel = 'noopener';
          var alt = el('small'); alt.appendChild(w); f.appendChild(alt);
        }
        f.addEventListener('submit', function (ev) {
          ev.preventDefault();
          var nom = n.value.trim(), con = c.value.trim();
          var mal = nom.length < 2 ? 'Escribe tu nombre.' : validarContacto(con);
          if (mal) { e.textContent = mal; (nom.length < 2 ? n : c).focus(); scroll(); return; }
          lead.nombre = nom; lead.contacto = con;
          f.remove(); me(nom + ' · ' + con); resolve();
        });
        log.appendChild(f); scroll();
      });
    }).then(submit);
  }

  function submit() {
    var first = lead.nombre.split(' ')[0];
    var repara = lead.servicio === 'reparacion';
    var waText = repara ? textoReparacion() + ' Soy ' + lead.nombre + '.' : WA_EMPRESA + ' Soy ' + lead.nombre + '. ' + (lead.servicio === 'empresa' ? 'Somos: ' : 'Me interesa: ') + (lead.tema === 'Ver demos primero' ? 'un sistema como los de las demos' : lead.tema) + '.';
    var t = el('div', 'boc-typing');
    t.innerHTML = '<span></span><span></span><span></span>';
    log.appendChild(t); scroll();
    return fetch(API, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        servicio: lead.servicio, tema: lead.tema, detalle: '', nombre: lead.nombre, contacto: lead.contacto,
        consent: true, web: hp.value, pagina: location.pathname, origen: originLabel()
      }),
      credentials: 'omit'
    })
      .then(function (r) { return r.json().catch(function () { return {}; }); })
      .catch(function () { return {}; })
      .then(function (j) {
        t.remove();
        if (j.ok) {
          try { if (window.gtag) window.gtag('event', 'generate_lead', { service: lead.servicio }); } catch (e) {}
          return bot('¡Listo, ' + first + '! Recibimos tus datos y te contactaremos para ' + (repara ? 'cotizar tu equipo. Para avanzar más rápido, mándanos la marca y el modelo por WhatsApp:' : 'tu diagnóstico. Si prefieres, sigue ahora por WhatsApp:') + aviso(false))
            .then(function () { return fin('Continuar en WhatsApp', waText); });
        }
        return bot((j.error || 'No pudimos guardar tus datos.') + ' Puedes mandárnoslos directo por WhatsApp:')
          .then(function () { return fin('Enviar por WhatsApp', waText); });
      });
  }

  var FAQ = [
    { k: 'horario', t: '🕘 Horarios' },
    { k: 'costo', t: '💲 Costo de revisión' },
    { k: 'costoweb', t: '💻 Precio de páginas web' },
    { k: 'costoapp', t: '⚙️ Precio de sistemas' },
    { k: 'donde', t: '📍 ¿Dónde están?' },
    { k: 'pago', t: '💳 Formas de pago' },
    { k: 'odoo', t: '🟣 ¿Qué es Odoo?' },
    { k: 'menu', t: '⬅ Menú', cls: 'ghost' }
  ];
  var RESP = {
    horario: HOURS,
    costo: 'La revisión de tu equipo cuesta $100 en nuestro taller. A domicilio no tiene costo si autorizas la reparación; si no, la visita cuesta entre $250 y $350. Para negocios de hasta 5 equipos, la póliza cuesta $1,500 al mes: dos días a la semana, de lunes a viernes. Para negocios de hasta 15 equipos, $8,500 al mes. Ambas incluyen el diagnóstico; las reparaciones se cobran aparte. Precios con IVA incluido.',
    costoweb: 'Una página de una sección cuesta desde $4,000 y un sitio de 4 a 6 secciones, desde $7,500, con dominio y hosting incluidos el primer año. Después, la renovación es de $1,500 al año. Precios con IVA incluido. Las tiendas en línea se cotizan según lo que necesites.',
    costoapp: 'Una herramienta sencilla cuesta desde $8,000. Un sistema de asistencia, punto de venta o entregas adaptado a tu negocio, desde $12,000. Uno desde cero, desde $35,000. El mantenimiento va desde $700 al mes. Pagas 50% al iniciar y 50% al terminar. Precios con IVA incluido.',
    donde: 'Estamos en Álvaro Obregón, Ciudad de México. Escríbenos por WhatsApp y te compartimos la dirección al agendar.',
    pago: (TIENDA_ACTIVA ? 'Las compras de la tienda en línea se pagan en Mercado Libre: tarjeta, OXXO o Mercado Pago. ' : '') + 'Para los servicios te confirmamos las formas de pago al cotizar.',
    odoo: 'Odoo es un sistema (ERP) que junta en un solo lugar ventas, inventario, facturación, contabilidad, compras, sitio web y más. Somos Partner oficial y lo implementamos a la medida de tu negocio.'
  };
  function faq() {
    return bot('Elige una pregunta:').then(function () { return chips(FAQ); }).then(function (o) {
      if (o.k === 'menu') return menu(false);
      return bot(RESP[o.k]).then(function () {
        return chips((o.k === 'donde' ? [{ t: '📍 Pedir ubicación por WhatsApp', href: waLink('Hola BoranOS.py, ¿me pueden compartir su ubicación?'), cls: 'wa' }] : []).concat([
          { k: 'more', t: 'Otra pregunta' }, { k: 'menu', t: '⬅ Menú', cls: 'ghost' }
        ]));
      }).then(function (x) { return x.k === 'more' ? faq() : menu(false); });
    });
  }

  function originLabel() {
    var q = new URLSearchParams(location.search);
    var utm = q.get('utm_source');
    if (utm) return 'Campaña: ' + utm + (q.get('utm_campaign') ? ' / ' + q.get('utm_campaign') : '');
    var ref = document.referrer;
    if (!ref) return 'Directo';
    try {
      var h = new URL(ref).hostname;
      if (h === location.hostname) {
        try { var first = sessionStorage.getItem('boc_ref'); if (first) return first; } catch (e) {}
        return 'Directo';
      }
      return h;
    } catch (e) { return ''; }
  }
  // Recordar de dónde llegó la visita (Google, Facebook…) mientras navega por el sitio
  try {
    if (document.referrer && !sessionStorage.getItem('boc_ref')) {
      var rh = new URL(document.referrer).hostname;
      if (rh !== location.hostname) sessionStorage.setItem('boc_ref', rh);
    }
  } catch (e) {}

  /* ---------- Abrir / cerrar ---------- */
  var started = false, tease = null;

  // Guarda la hora en que lo cerró o lo usó: vuelve a abrirse solo cuando pasa la PAUSA
  var PAUSA = 30 * 60 * 1000, visto = 0, reloj;
  try { visto = +sessionStorage.getItem('boc_seen') || 0; } catch (e) {}
  function marcarVisto() { visto = Date.now(); try { sessionStorage.setItem('boc_seen', visto); } catch (e) {} programar(); }

  // auto = se abrió solo: en el teléfono ocupa la parte de abajo, sin tapar toda la página
  function open(auto) {
    auto = auto === true;
    if (tease) { tease.remove(); tease = null; }
    if (!auto) marcarVisto();
    btn.classList.add('seen');
    setStatus();
    panel.classList.toggle('auto', auto);
    panel.classList.add('open');
    btn.style.display = 'none';
    if (!started) { started = true; menu(true); }
  }
  function shut() {
    marcarVisto();
    panel.classList.remove('open');
    btn.style.display = '';
  }

  btn.addEventListener('click', function () { open(); });
  close.addEventListener('click', shut);
  // Al responder, el panel pasa a tamaño completo y ya no se abre solo en otras páginas
  log.addEventListener('click', function (e) { if (e.target.closest('.boc-chip')) { marcarVisto(); panel.classList.remove('auto'); scroll(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && panel.classList.contains('open')) shut(); });
  window.boChatOpen = open;

  // Segundos para abrirse solo en Inicio, portafolio y tienda. En las demás páginas sale una burbuja de invitación.
  var ruta = location.pathname;
  var espera = /^\/(index\.html)?$/.test(ruta) ? 8 : (/^\/portafolio(\.html)?$/.test(ruta) || /^\/tienda(\/|$)/.test(ruta)) ? 5 : 0;

  function programar() {
    clearTimeout(reloj);
    reloj = setTimeout(invitar, Math.max((espera || 7) * 1000, visto + PAUSA - Date.now()));
  }
  function invitar() {
    if (tease || panel.classList.contains('open')) return;
    if (espera) {
      var f = document.activeElement;
      if (f && /^(INPUT|TEXTAREA|SELECT)$/.test(f.tagName)) return; // no interrumpir a quien escribe
      open(true);
      return;
    }
    tease = el('div', 'boc-tease', '¿Necesitas una cotización? Te ayudo en 1 minuto 💬');
    var x = el('button', 'boc-cerrar', '×');
    x.type = 'button';
    x.setAttribute('aria-label', 'Cerrar');
    x.addEventListener('click', function (e) {
      e.stopPropagation();
      tease.remove(); tease = null;
      marcarVisto();
    });
    tease.appendChild(x);
    tease.addEventListener('click', function () { open(); });
    document.body.appendChild(tease);
  }

  if (Date.now() - visto < PAUSA) btn.classList.add('seen');
  programar();
})();
