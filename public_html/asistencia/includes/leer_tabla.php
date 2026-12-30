<?php
/** Lee la primera hoja de un Excel (.xlsx) o un CSV y la devuelve como filas de texto. */
declare(strict_types=1);

const MAX_ARCHIVO = 3_000_000;
const MAX_HOJA = 20_000_000;
const MAX_FILAS = 5000;

/** @return array<int, list<string>>|string  Número de fila => celdas, o el motivo por el que no se pudo leer. */
function leer_tabla(?array $archivo): array|string
{
    $error = $archivo['error'] ?? UPLOAD_ERR_NO_FILE;
    if (!is_int($error) || $error === UPLOAD_ERR_NO_FILE) {
        return 'elige un archivo';
    }
    if ($error !== UPLOAD_ERR_OK || $archivo['size'] > MAX_ARCHIVO) {
        return 'el archivo no se pudo recibir o pesa más de 3 MB';
    }
    $inicio = (string) file_get_contents($archivo['tmp_name'], false, null, 0, 8);
    if (str_starts_with($inicio, "PK\x03\x04")) {
        return leer_xlsx($archivo['tmp_name']);
    }
    if (str_starts_with($inicio, "\xD0\xCF\x11\xE0")) {
        return 'es un Excel antiguo (.xls) o tiene contraseña. Ábrelo y guárdalo como "Libro de Excel (.xlsx)", sin contraseña';
    }
    if (strtolower(pathinfo((string) $archivo['name'], PATHINFO_EXTENSION)) !== 'csv') {
        return 'el archivo debe ser de Excel (.xlsx) o CSV';
    }
    $t = (string) file_get_contents($archivo['tmp_name']);
    return filas_de_texto(mb_check_encoding($t, 'UTF-8') ? $t : mb_convert_encoding($t, 'UTF-8', 'Windows-1252'));
}

/** Texto pegado o CSV: separado por tabuladores, punto y coma o comas. */
function filas_de_texto(string $t): array
{
    $filas = [];
    foreach (preg_split('/\R/u', (string) preg_replace('/^\x{FEFF}/u', '', $t)) ?: [] as $i => $l) {
        $sep = str_contains($l, "\t") ? "\t" : (str_contains($l, ';') ? ';' : ',');
        $filas[$i + 1] = array_map(static fn (?string $c): string => trim((string) $c), str_getcsv($l, $sep, '"', ''));
    }
    return sin_vacias($filas);
}

function sin_vacias(array $filas): array
{
    return array_filter($filas, static fn (array $f): bool => implode('', $f) !== '');
}

function leer_xlsx(string $ruta): array|string
{
    $malo = 'el archivo está dañado o no es un Excel válido';
    $zip = new ZipArchive();
    if ($zip->open($ruta, ZipArchive::RDONLY) !== true) {
        return $malo;
    }
    $abrir = static function (string $nombre) use ($zip): ?DOMDocument {
        $s = $zip->statName($nombre);
        if (!$s || $s['size'] > MAX_HOJA) {
            return null;
        }
        // Se lee con tope real, por si el tamaño declarado es falso
        $x = (string) $zip->getFromName($nombre, MAX_HOJA);
        $d = new DOMDocument();
        // Un Excel nunca trae DOCTYPE; se rechaza para no procesar entidades
        return !preg_match('/<!DOCTYPE/i', $x) && @$d->loadXML($x, LIBXML_NONET | LIBXML_COMPACT) ? $d : null;
    };
    $todos = static fn (DOMDocument|DOMElement $d, string $n): DOMNodeList => $d->getElementsByTagNameNS('*', $n);
    $libro = $abrir('xl/workbook.xml');
    $rels = $abrir('xl/_rels/workbook.xml.rels');
    if (!$libro || !$rels) {
        return $malo;
    }
    $id = null;
    foreach ($todos($libro, 'sheet') as $h) {
        if (!in_array($h->getAttribute('state'), ['hidden', 'veryHidden'], true)) {
            foreach ($h->attributes as $a) {
                $id = $a->localName === 'id' && $a->namespaceURI ? $a->value : $id;
            }
            break;
        }
    }
    $hoja = null;
    foreach ($todos($rels, 'Relationship') as $r) {
        if ($id !== null && $r->getAttribute('Id') === $id) {
            $t = $r->getAttribute('Target');
            $hoja = str_starts_with($t, '/') ? ltrim($t, '/') : 'xl/' . $t;
        }
    }
    if ($hoja === null || !$zip->statName($hoja)) {
        return $malo;
    }
    $d = $abrir($hoja);
    if (!$d) {
        return 'la primera hoja es demasiado grande. Copia solo la lista a un libro nuevo';
    }
    $texto = static function (DOMElement $e) use ($todos): string {
        $s = '';
        foreach ($todos($e, 't') as $t) {
            $s .= $t->parentNode->localName === 'rPh' ? '' : $t->textContent;
        }
        return $s;
    };
    $comunes = [];
    if ($zip->statName('xl/sharedStrings.xml')) {
        $c = $abrir('xl/sharedStrings.xml');
        if (!$c) {
            return $malo;
        }
        foreach ($todos($c, 'si') as $si) {
            $comunes[] = $texto($si);
        }
    }
    $filas = [];
    $n = 0;
    foreach ($todos($d, 'row') as $r) {
        $n = (int) $r->getAttribute('r') ?: $n + 1;
        $f = [];
        $col = -1;
        foreach ($todos($r, 'c') as $c) {
            $col++;
            if (preg_match('/^([A-Z]{1,3})\d+$/', $c->getAttribute('r'), $m)) {
                $col = -1;
                foreach (str_split($m[1]) as $l) {
                    $col = ($col + 1) * 26 + ord($l) - 65;
                }
            }
            if ($col > 40) {
                break;
            }
            $v = $todos($c, 'v')->item(0)?->textContent ?? '';
            $f[$col] = trim(match ($c->getAttribute('t')) {
                's' => $comunes[(int) $v] ?? '',
                'inlineStr' => $texto($c),
                'e' => '',
                default => $v,
            });
        }
        if (implode('', $f) !== '') {
            $filas[$n] = array_map(static fn (int $i): string => $f[$i] ?? '', range(0, max(array_keys($f))));
        }
        if (count($filas) > MAX_FILAS) {
            return 'la lista tiene más de ' . MAX_FILAS . ' filas';
        }
    }
    return $filas;
}

/**
 * Acomoda las filas en las columnas pedidas. Con encabezados conocidos se guía por ellos, sin importar el orden;
 * sin encabezados, usa el orden de $columnas.
 * @param array<string, list<string>> $columnas  campo => nombres aceptados, en minúsculas y sin acentos
 * @param bool $titulos  exige encabezados con el número y otro campo; si no los hay, devuelve una lista vacía
 */
function acomodar(array $filas, array $columnas, bool $titulos = false): array
{
    $orden = array_keys($columnas);
    $k = array_key_first($filas);
    $mapa = [];
    if ($k !== null && !is_numeric($filas[$k][0])) {
        $cabeza = array_map(static fn (string $t): string => trim((string) preg_replace('/[^a-z]+/', ' ', strtr(mb_strtolower($t), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']))), $filas[$k]);
        foreach ($cabeza as $i => $t) {
            foreach ($columnas as $campo => $nombres) {
                if (in_array($t, $nombres, true) && !in_array($campo, $mapa, true)) {
                    $mapa[$i] = $campo;
                }
            }
        }
        if (in_array('numero', $mapa, true) && ($titulos ? count($mapa) > 1 : in_array('nombre', $mapa, true))) {
            $orden = $mapa;
            unset($filas[$k]);
        } elseif (count($mapa) >= 2 || in_array($cabeza[0], $columnas['numero'], true)) {
            unset($filas[$k]);
        }
    }
    if ($titulos && $orden !== $mapa) {
        return [];
    }
    return array_map(static function (array $f) use ($orden, $columnas): array {
        $x = array_fill_keys(array_keys($columnas), '');
        foreach ($orden as $i => $campo) {
            $x[$campo] = $f[$i] ?? '';
        }
        return $x;
    }, $filas);
}
