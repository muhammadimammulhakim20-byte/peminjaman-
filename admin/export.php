<?php
require __DIR__ . '/../includes/functions.php';
admin_required();

$filters = clean_query($_GET);
unset($filters['page']);
list($whereSql, $params) = filter_peminjaman($filters);

$st = db()->prepare(
    "SELECT p.*
     FROM peminjaman p
     $whereSql
     ORDER BY p.tanggal_pinjam ASC, p.id ASC
     LIMIT 50000"
);
$st->execute($params);
$data     = $st->fetchAll();
$itemsMap = items_for(array_column($data, 'id'));

$format = isset($_GET['format']) && $_GET['format'] === 'csv' ? 'csv' : 'xlsx';
if ($format === 'xlsx' && !class_exists('ZipArchive')) {
    $format = 'csv'; // PHP tanpa ekstensi zip: pakai CSV
}

/* ===================== XLSX (tabel rapi, foto kecil ikut tertanam) ===================== */
const FOTO_KOLOM = 9; // kolom J (0-based) = "Foto"

function x_esc($s) {
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string)$s);
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function x_col($i) { // 0 -> A
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
        $s = chr(65 + ($i - 1) % 26) . $s;
    }
    return $s;
}

/** Buat thumbnail JPEG (maks 120x90) dari foto di folder uploads. @return array|null [bytes, w, h] */
function x_thumb($nama) {
    if (!function_exists('imagecreatetruecolor') || !is_string($nama) || !preg_match('/^[A-Za-z0-9_.-]+\.(jpe?g|png|webp)$/i', $nama)) {
        return null;
    }
    $path = UPLOAD_DIR . $nama;
    if (!is_file($path)) {
        return null;
    }
    $info = @getimagesize($path);
    if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40000000) {
        return null;
    }
    switch ($info[2]) {
        case IMAGETYPE_JPEG: $src = @imagecreatefromjpeg($path); break;
        case IMAGETYPE_PNG:  $src = @imagecreatefrompng($path); break;
        default:
            $src = (defined('IMAGETYPE_WEBP') && $info[2] === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) ? @imagecreatefromwebp($path) : false;
    }
    if (!$src) {
        return null;
    }
    // putar sesuai orientasi kamera HP
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') && function_exists('imagerotate')) {
        $ex = @exif_read_data($path);
        $o  = is_array($ex) && isset($ex['Orientation']) ? (int)$ex['Orientation'] : 1;
        $deg = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($deg !== 0) {
            $rot = @imagerotate($src, $deg, 0);
            if ($rot) { imagedestroy($src); $src = $rot; }
        }
    }
    $w = imagesx($src);
    $h = imagesy($src);
    $k = min(120 / $w, 90 / $h, 1);
    $nw = max(1, (int)round($w * $k));
    $nh = max(1, (int)round($h * $k));
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    ob_start();
    imagejpeg($dst, null, 78);
    $bytes = ob_get_clean();
    imagedestroy($src);
    imagedestroy($dst);
    return [$bytes, $nw, $nh];
}

function kirim_xlsx(array $data, array $itemsMap) {
    @set_time_limit(180);
    @ini_set('memory_limit', '512M');

    $kolom = [
        ['No', 6], ['Nama', 20], ['Kelas', 12], ['No Telepon', 16], ['Email', 26],
        ['Barang', 30], ['Total Unit', 10], ['Guru Mapel', 16], ['Ruangan', 12], ['Foto', 19],
        ['Tanggal Pinjam', 20], ['Tanggal Pakai', 16], ['Jam Pakai', 13],
        ['Status', 16], ['Tanggal Kembali', 20], ['Pesan Pengingat', 30],
    ];
    $n = count($kolom);

    $rows = '';
    // baris judul
    $rows .= '<row r="1" ht="24" customHeight="1">';
    foreach ($kolom as $i => $k) {
        $rows .= '<c r="' . x_col($i) . '1" s="1" t="inlineStr"><is><t>' . x_esc($k[0]) . '</t></is></c>';
    }
    $rows .= '</row>';

    $gambar = [];   // [nomor, baris(0-based), bytes, w, h]
    $maxFoto = 1500;
    $no = 0;
    foreach ($data as $r) {
        $no++;
        $rn  = $no + 1;
        $its = $itemsMap[(int)$r['id']] ?? [];
        $barang = [];
        foreach ($its as $it) {
            $barang[] = $it['nama'] . ' ×' . (int)$it['jumlah'];
        }
        $telat  = is_terlambat($r);
        $status = $telat ? 'Terlambat' : $r['status'];
        $sStatus = $telat ? 6 : ($r['status'] === 'Dikembalikan' ? 4 : 5);

        $tinggi = max(20, count($barang) * 15 + 6);
        $thumb = null;
        if (!empty($r['dokumentasi']) && count($gambar) < $maxFoto) {
            $thumb = x_thumb($r['dokumentasi']);
        }
        if ($thumb) {
            $tinggi = max($tinggi, (int)ceil($thumb[2] * 0.75) + 8); // piksel -> poin
            $gambar[] = [count($gambar) + 1, $rn - 1, $thumb[0], $thumb[1], $thumb[2]];
        }

        $jam = ($r['jam_mulai'] && $r['jam_selesai']) ? jam_fmt($r['jam_mulai']) . ' – ' . jam_fmt($r['jam_selesai']) : '';
        $sel = [
            ['n', $no, 3],
            ['s', $r['nama'], 2],
            ['s', $r['kelas'], 2],
            ['s', $r['no_telepon'], 2],
            ['s', $r['email'] ?? '', 2],
            ['s', implode("\n", $barang), 2],
            ['n', items_total($its), 3],
            ['s', $r['guru_mapel'], 2],
            ['s', $r['ruangan'], 2],
            ['s', $thumb ? '' : (!empty($r['dokumentasi']) ? $r['dokumentasi'] : ''), 2],
            ['s', $r['tanggal_pinjam'] ? tgl($r['tanggal_pinjam']) : '', 2],
            ['s', $r['tanggal_pakai'] ? tgl_saja($r['tanggal_pakai']) : '', 2],
            ['s', $jam, 3],
            ['s', $status, $sStatus],
            ['s', $r['tanggal_kembali'] ? tgl($r['tanggal_kembali']) : '', 2],
            ['s', $r['pengingat_status'] ?? '', 2],
        ];
        $rows .= '<row r="' . $rn . '" ht="' . $tinggi . '" customHeight="1">';
        foreach ($sel as $i => $c) {
            $ref = x_col($i) . $rn;
            if ($c[0] === 'n') {
                $rows .= '<c r="' . $ref . '" s="' . $c[2] . '"><v>' . (int)$c[1] . '</v></c>';
            } else {
                $rows .= '<c r="' . $ref . '" s="' . $c[2] . '" t="inlineStr"><is><t xml:space="preserve">' . x_esc($c[1]) . '</t></is></c>';
            }
        }
        $rows .= '</row>';
    }
    $lastRow = max(1, $no + 1);

    $cols = '<cols>';
    foreach ($kolom as $i => $k) {
        $cols .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $k[1] . '" customWidth="1"/>';
    }
    $cols .= '</cols>';

    $NS  = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet ' . $NS . '>'
        . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
        . '<dimension ref="A1:' . x_col($n - 1) . $lastRow . '"/>'
        . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
        . '<sheetFormatPr defaultRowHeight="15"/>'
        . $cols
        . '<sheetData>' . $rows . '</sheetData>'
        . '<autoFilter ref="A1:' . x_col($n - 1) . $lastRow . '"/>'
        . '<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
        . '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
        . ($gambar ? '<drawing r:id="rId1"/>' : '')
        . '</worksheet>';

    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="5">'
        . '<font><sz val="11"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FF0A6B48"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFB86E00"/><name val="Calibri"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFC92A3A"/><name val="Calibri"/></font>'
        . '</fonts>'
        . '<fills count="6">'
        . '<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF3550E0"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFDCF5EA"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFFF0D1"/><bgColor indexed="64"/></patternFill></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FFFDE4E7"/><bgColor indexed="64"/></patternFill></fill>'
        . '</fills>'
        . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color rgb="FFC9CFE0"/></left><right style="thin"><color rgb="FFC9CFE0"/></right><top style="thin"><color rgb="FFC9CFE0"/></top><bottom style="thin"><color rgb="FFC9CFE0"/></bottom><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="7">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="49" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="49" fontId="3" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '<xf numFmtId="49" fontId="4" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Default Extension="jpg" ContentType="image/jpeg"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . ($gambar ? '<Override PartName="/xl/drawings/drawing1.xml" ContentType="application/vnd.openxmlformats-officedocument.drawing+xml"/>' : '')
        . '</Types>';

    $REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    $relsRoot = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="' . $REL . '/officeDocument" Target="xl/workbook.xml"/></Relationships>';
    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook ' . $NS . '><sheets><sheet name="Rekap Peminjaman" sheetId="1" r:id="rId1"/></sheets>'
        . '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">\'Rekap Peminjaman\'!$A$1:$' . x_col($n - 1) . '$' . $lastRow . '</definedName></definedNames></workbook>';
    $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="' . $REL . '/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="' . $REL . '/styles" Target="styles.xml"/></Relationships>';

    $tmp = tempnam(sys_get_temp_dir(), 'rekap');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        return false;
    }
    $zip->addFromString('[Content_Types].xml', $ct);
    $zip->addFromString('_rels/.rels', $relsRoot);
    $zip->addFromString('xl/workbook.xml', $workbook);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);

    if ($gambar) {
        $zip->addFromString('xl/worksheets/_rels/sheet1.xml.rels',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="' . $REL . '/drawing" Target="../drawings/drawing1.xml"/></Relationships>');
        $dr = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="' . $REL . '">';
        $drRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        foreach ($gambar as $g) {
            list($id, $row0, $bytes, $w, $h) = $g;
            $cx = $w * 9525;
            $cy = $h * 9525;
            $dr .= '<xdr:oneCellAnchor><xdr:from><xdr:col>' . FOTO_KOLOM . '</xdr:col><xdr:colOff>38100</xdr:colOff><xdr:row>' . $row0 . '</xdr:row><xdr:rowOff>38100</xdr:rowOff></xdr:from>'
                 . '<xdr:ext cx="' . $cx . '" cy="' . $cy . '"/>'
                 . '<xdr:pic><xdr:nvPicPr><xdr:cNvPr id="' . ($id + 1) . '" name="Foto ' . $id . '"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr>'
                 . '<xdr:blipFill><a:blip r:embed="rId' . $id . '"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
                 . '<xdr:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cx . '" cy="' . $cy . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic><xdr:clientData/></xdr:oneCellAnchor>';
            $drRels .= '<Relationship Id="rId' . $id . '" Type="' . $REL . '/image" Target="../media/image' . $id . '.jpg"/>';
            $zip->addFromString('xl/media/image' . $id . '.jpg', $bytes);
        }
        $dr .= '</xdr:wsDr>';
        $drRels .= '</Relationships>';
        $zip->addFromString('xl/drawings/drawing1.xml', $dr);
        $zip->addFromString('xl/drawings/_rels/drawing1.xml.rels', $drRels);
    }
    $zip->close();

    $filename = 'rekap-peminjaman-' . date('Ymd-His') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: no-store');
    readfile($tmp);
    @unlink($tmp);
    return true;
}

if ($format === 'xlsx') {
    if (kirim_xlsx($data, $itemsMap)) {
        exit;
    }
    // gagal membuat xlsx: lanjut ke CSV
}

/* ===================== CSV (cadangan) ===================== */
// Cegah formula injection saat file dibuka di Excel
function csv_safe($v) {
    $v = (string)$v;
    if ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) {
        return "'" . $v;
    }
    return $v;
}

$filename = 'rekap-peminjaman-' . date('Ymd-His') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
$sep = ';';                   // pemisah titik koma: cocok untuk Excel versi Indonesia

fputcsv($out, ['No', 'Tanggal Pinjam', 'Nama', 'Kelas', 'No Telepon', 'Email', 'Barang', 'Total Unit',
               'Guru Mapel', 'Ruangan', 'Tanggal Pakai', 'Jam Mulai', 'Jam Selesai',
               'Status', 'Tanggal Kembali', 'Terlambat', 'Pesan Pengingat', 'File Dokumentasi'], $sep);

$no = 1;
foreach ($data as $r) {
    $its = $itemsMap[(int)$r['id']] ?? [];
    fputcsv($out, [
        $no++,
        $r['tanggal_pinjam'],
        csv_safe($r['nama']),
        csv_safe($r['kelas']),
        '="' . preg_replace('/[^0-9+\- ]/', '', $r['no_telepon']) . '"', // tetap tampil sebagai teks (angka 0 depan tidak hilang)
        csv_safe($r['email'] ?? ''),
        csv_safe(items_teks($its, '; ')),
        items_total($its),
        csv_safe($r['guru_mapel']),
        csv_safe($r['ruangan']),
        $r['tanggal_pakai'] ?: '',
        jam_fmt($r['jam_mulai']),
        jam_fmt($r['jam_selesai']),
        $r['status'],
        $r['tanggal_kembali'] ?: '',
        is_terlambat($r) ? 'Ya' : '',
        csv_safe($r['pengingat_status'] ?? ''),
        $r['dokumentasi'] ?: '',
    ], $sep);
}
fclose($out);
exit;
