// Confirmaciones, impresión de PIN y actualización de la pantalla "Hoy"
document.addEventListener('submit', function (ev) {
  var q = ev.target.dataset.confirmar;
  if (q && !window.confirm(q)) ev.preventDefault();
});
document.addEventListener('click', function (ev) {
  if (ev.target.closest('[data-imprimir]')) window.print();
});
var r = document.querySelector('[data-refrescar]');
if (r) setInterval(function () { if (!document.hidden) location.reload(); }, r.dataset.refrescar * 1000);
document.addEventListener('click', function (ev) {
  var b = ev.target.closest('[data-copiar]');
  if (!b) return;
  var antes = b.dataset.texto || (b.dataset.texto = b.textContent);
  var manual = function () { window.prompt('Copia este texto:', b.dataset.copiar); };
  if (!navigator.clipboard) { manual(); return; }
  navigator.clipboard.writeText(b.dataset.copiar).then(function () {
    b.textContent = 'Copiado';
    setTimeout(function () { b.textContent = antes; }, 2000);
  }, manual);
});
// Contratos: muestra el IVA y el total mientras se escribe
document.querySelectorAll('[data-iva]').forEach(function (fc) {
  var pesos = function (n) { return n.toLocaleString('es-MX', { style: 'currency', currency: 'MXN' }); };
  var total = function () {
    var s = parseFloat(fc.elements.subtotal.value) || 0, i = Math.round(s * fc.dataset.iva * 100) / 100;
    fc.querySelector('[data-total]').textContent = 'Total con IVA: ' + pesos(s + i) + ' (IVA ' + pesos(i) + ')';
  };
  fc.addEventListener('input', total); total();
});
