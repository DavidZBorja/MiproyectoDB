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
