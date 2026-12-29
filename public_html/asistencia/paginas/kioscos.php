<?php
if ($accion !== '') {
    $id = (int) texto($_POST, 'id', 10);
    if ($accion === 'crear' && ($nombre = texto($_POST, 'nombre', 80)) !== '') {
        consulta('INSERT INTO kioscos (empresa_id, nombre) VALUES (?, ?)', [$EMP['id'], $nombre]);
        $id = (int) bd()->lastInsertId();
        anotar('Creó el kiosco ' . $nombre);
    }
    $k = consulta('SELECT * FROM kioscos WHERE id = ? AND empresa_id = ?', [$id, $EMP['id']])->fetch();
    if ($k && $accion !== 'desactivar') {
        // Sin letras que se confundan
        $codigo = '';
        for ($i = 0; $i < 8; $i++) {
            $codigo .= 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 30)];
        }
        consulta('UPDATE kioscos SET codigo_hash = ?, codigo_vence = DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE), activo = 1 WHERE id = ?', [hash('sha256', $codigo), $id]);
        $_SESSION['codigo_kiosco'] = [$k['nombre'], $codigo];
        anotar('Generó un código de activación para ' . $k['nombre']);
    } elseif ($k) {
        consulta('UPDATE kioscos SET activo = 0, token_hash = NULL, codigo_hash = NULL WHERE id = ?', [$id]);
        anotar('Desactivó el kiosco ' . $k['nombre']);
        avisar('Kiosco desactivado. Ese dispositivo ya no puede registrar.');
    }
    ir('/?p=kioscos');
}
$ver = $_SESSION['codigo_kiosco'] ?? null;
unset($_SESSION['codigo_kiosco']);
$ks = consulta('SELECT * FROM kioscos WHERE empresa_id = ? ORDER BY activo DESC, nombre', [$EMP['id']])->fetchAll();
?>
<p class="nota">Un kiosco es un equipo compartido, por ejemplo una tableta en la entrada, para quien no usa su propio celular o computadora. Solo funcionan los dispositivos que tú actives.</p>
<?php if ($ver): ?><section class="caja"><h2>Activar <?= e($ver[0]) ?></h2><p>En el dispositivo donde van a checar, abre <b><?= e($_SERVER['HTTP_HOST']) ?>/kiosco.php</b> y escribe este código. Vence en 30 minutos y sirve una sola vez.</p><p class="codigo"><?= e(substr($ver[1], 0, 4) . ' ' . substr($ver[1], 4)) ?></p></section><?php endif; ?>
<form method="post" class="ficha caja"><?= token() ?><input type="hidden" name="accion" value="crear"><?= campo('nombre', 'Nombre del kiosco', '', 'required maxlength="80" placeholder="Recepción"') ?><button>Crear kiosco</button></form>
<?php if ($ks): ?><div class="tabla"><table><thead><tr><th>Kiosco</th><th>Estado</th><th>Último uso</th><th>Acciones</th></tr></thead><tbody><?php foreach ($ks as $k): ?><tr><td><?= e($k['nombre']) ?></td><td><?= $k['token_hash'] ? '<span class="et verde">Activo</span>' : ($k['activo'] ? '<span class="et ambar">Falta activar</span>' : '<span class="et gris">Desactivado</span>') ?></td><td><?= $k['ultimo_uso'] ? e(local($k['ultimo_uso'], $EMP['zona'])) : '—' ?></td>
<td class="acciones"><?= boton('codigo', 'Código nuevo', ['id' => $k['id']], $k['token_hash'] ? 'Al usar el código nuevo, el dispositivo actual dejará de funcionar. ¿Continuar?' : '') ?><?= $k['activo'] ? boton('desactivar', 'Desactivar', ['id' => $k['id']], '¿Desactivar ' . $k['nombre'] . '?') : '' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
