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
