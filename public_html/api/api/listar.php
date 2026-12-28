<?php
/** Lista filtrada, métricas y pendientes de auditar. */
declare(strict_types=1);
require dirname(__DIR__) . '/includes/inicio.php';
require dirname(__DIR__) . '/includes/mensajes.php';
iniciar_api('GET');
const POR_PAGINA = 50;

if (isset($_GET['pendientes'])) {
    responder(['ok' => true, 'ids' => array_map('intval', consulta('SELECT id FROM leads WHERE auditado IS NULL ORDER BY id LIMIT 2000')->fetchAll(PDO::FETCH_COLUMN))]);
}
[$donde, $v] = filtros($_GET);
$total = (int) consulta("SELECT COUNT(*) FROM leads WHERE $donde", $v)->fetchColumn();
$paginas = max(1, (int) ceil($total / POR_PAGINA));
$pagina = min($paginas, max(1, (int) ($_GET['pagina'] ?? 1)));
$filas = consulta("SELECT * FROM leads WHERE $donde ORDER BY " . ORDEN . ' LIMIT ' . POR_PAGINA . ' OFFSET ' . ($pagina - 1) * POR_PAGINA, $v)->fetchAll();
$firma = ajuste('firma');
$m = consulta("SELECT COUNT(*) total, COALESCE(SUM(opp_web), 0) web, COALESCE(SUM(opp_m365), 0) m365, COALESCE(SUM(prioridad = 'Alta'), 0) alta,
    COALESCE(SUM(auditado IS NULL), 0) sin_auditar,
    COALESCE(SUM(proximo_contacto <= ? AND estado NOT IN ('Cerrado', 'Descartado')), 0) seguimiento FROM leads", [date('Y-m-d')])->fetch();
responder(['ok' => true, 'leads' => array_map(static fn ($l) => presentar($l, $firma), $filas), 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas, 'metricas' => array_map('intval', $m)]);
