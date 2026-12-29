<?php
/** Genera un Excel (.xlsx) sencillo escribiendo en disco, para no gastar memoria. */
declare(strict_types=1);

/** $hojas: ['Nombre' => iterable de filas]. La primera fila de cada hoja es el encabezado. */
function enviar_xlsx(string $archivo, array $hojas): never
{
    $x = static fn (string $t): string => htmlspecialchars((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $t), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $cab = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $temporales = [];
    $zip = new ZipArchive();
    $destino = (string) tempnam(sys_get_temp_dir(), 'xlsx');
    $zip->open($destino, ZipArchive::OVERWRITE);
    $n = 0;
    $lista = $rel = $tipos = '';
    foreach ($hojas as $nombre => $filas) {
        $n++;
        $tmp = (string) tempnam(sys_get_temp_dir(), 'hoja');
        $temporales[] = $tmp;
        $f = fopen($tmp, 'wb');
        fwrite($f, $cab . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="15"/><cols><col min="1" max="30" width="18" customWidth="1"/></cols><sheetData>');
        $primera = true;
        foreach ($filas as $fila) {
            $celdas = '';
            foreach ($fila as $v) {
                // El texto se guarda como texto: Excel no lo interpreta como fórmula
                $celdas .= is_int($v) || is_float($v)
                    ? '<c' . ($primera ? ' s="1"' : '') . '><v>' . $v . '</v></c>'
                    : '<c t="inlineStr"' . ($primera ? ' s="1"' : '') . '><is><t xml:space="preserve">' . $x((string) $v) . '</t></is></c>';
            }
            fwrite($f, '<row>' . $celdas . '</row>');
            $primera = false;
        }
        fwrite($f, '</sheetData></worksheet>');
        fclose($f);
        $zip->addFile($tmp, "xl/worksheets/sheet$n.xml");
        $lista .= '<sheet name="' . $x((string) $nombre) . "\" sheetId=\"$n\" r:id=\"r$n\"/>";
        $rel .= "<Relationship Id=\"r$n\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$n.xml\"/>";
        $tipos .= "<Override PartName=\"/xl/worksheets/sheet$n.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
    }
    $pkg = 'http://schemas.openxmlformats.org/package/2006/';
    $doc = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $zip->addFromString('[Content_Types].xml', $cab . "<Types xmlns=\"{$pkg}content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/><Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/><Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/>$tipos</Types>");
    $zip->addFromString('_rels/.rels', $cab . "<Relationships xmlns=\"{$pkg}relationships\"><Relationship Id=\"r1\" Type=\"$doc/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
    $zip->addFromString('xl/_rels/workbook.xml.rels', $cab . "<Relationships xmlns=\"{$pkg}relationships\">$rel<Relationship Id=\"rs\" Type=\"$doc/styles\" Target=\"styles.xml\"/></Relationships>");
    $zip->addFromString('xl/workbook.xml', $cab . "<workbook xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" xmlns:r=\"$doc\"><sheets>$lista</sheets></workbook>");
    $zip->addFromString('xl/styles.xml', $cab . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
    $zip->close();
    array_map('unlink', $temporales);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $archivo . '"');
    header('Content-Length: ' . filesize($destino));
    header('Cache-Control: no-store');
    readfile($destino);
    unlink($destino);
    exit;
}
