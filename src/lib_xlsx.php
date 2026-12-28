<?php
/**
 * Чтение .xlsx (ZipArchive + SimpleXML, без внешних библиотек) и .csv;
 * генерация шаблона импорта (.xlsx) — минимальный SpreadsheetML.
 */

/** Прочитать первый лист xlsx: массив [rowIndex][colIndex] => string. */
function xlsx_read_first_sheet(string $path): array {
    $z = new ZipArchive();
    if ($z->open($path) !== true) { throw new RuntimeException('Не удалось открыть файл как XLSX.'); }

    $shared = [];
    $ssXml = $z->getFromName('xl/sharedStrings.xml');
    if ($ssXml !== false && $ssXml !== '') {
        $sx = simplexml_load_string($ssXml);
        if ($sx !== false) {
            foreach ($sx->si as $si) {
                $t = '';
                if (isset($si->t)) { $t = (string)$si->t; }
                else { foreach ($si->r as $r) { $t .= (string)$r->t; } }
                $shared[] = $t;
            }
        }
    }

    $sheetName = 'xl/worksheets/sheet1.xml';
    if ($z->locateName($sheetName, ZIPARCHIVE::FL_NODIR) === false) {
        for ($i = 0; $i < $z->numFiles; $i++) {
            $n = $z->getNameIndex($i);
            if (strpos($n, 'xl/worksheets/') === 0 && substr($n, -4) === '.xml') { $sheetName = $n; break; }
        }
    }
    $sx = simplexml_load_string($z->getFromName($sheetName));
    if ($sx === false) { throw new RuntimeException('Повреждённый XLSX: нет листа.'); }

    $rows = [];
    if (isset($sx->sheetData->row)) {
        foreach ($sx->sheetData->row as $row) {
            $ri = (int)$row['r'];
            foreach ($row->c as $c) {
                $ref = (string)$c['r'];
                $ci = $ref !== '' ? cell_col_index($ref) : count(isset($rows[$ri]) ? $rows[$ri] : []);
                $val = '';
                $t = isset($c['t']) ? (string)$c['t'] : '';
                if ($t === 's' && isset($c->v)) { $vi = (int)(string)$c->v; $val = isset($shared[$vi]) ? (string)$shared[$vi] : ''; }
                elseif ($t === 'inlineStr' && isset($c->is->t)) { $val = (string)$c->is->t; }
                elseif (isset($c->v)) { $val = (string)$c->v; }
                $rows[$ri][$ci] = trim($val);
            }
            ksort($rows[$ri]);
        }
        ksort($rows);
    }
    $z->close();
    return $rows;
}

/** 'BC7' → индекс колонки (0 = A). */
function cell_col_index(string $ref): int {
    $i = 0;
    for ($j = 0, $n = strlen($ref); $j < $n; $j++) {
        $ch = $ref[$j];
        if ($ch >= 'A' && $ch <= 'Z') { $i = $i * 26 + (ord($ch) - 64); }
        elseif ($ch >= 'a' && $ch <= 'z') { $i = $i * 26 + (ord($ch) - 96); }
        else { break; }
    }
    return max(0, $i - 1);
}

/** Прочитать CSV (автоопределение ; или ,). [rowIndex][colIndex] => string. */
function csv_read_rows(string $path): array {
    $h = fopen($path, 'r');
    if (!$h) { throw new RuntimeException('Не удалось открыть файл.'); }
    $delim = ',';
    $probe = '';
    $lines = [];
    for ($i = 0; $i < 5; $i++) { $l = fgets($h); if ($l === false) { break; } $lines[] = $l; }
    foreach ($lines as $l) { $probe .= $l; }
    if ($probe !== '' && substr_count($probe, ';') > substr_count($probe, ',')) { $delim = ';'; }
    rewind($h);
    $rows = [];
    $ri = 0;
    while (($r = fgetcsv($h, 0, $delim)) !== false) {
        $out = [];
        foreach ($r as $k => $v) {
            if (!mb_check_encoding($v, 'UTF-8') && function_exists('mb_convert_encoding')) { $v = mb_convert_encoding($v, 'UTF-8', 'Windows-1251'); }
            $out[$k] = trim((string)$v);
        }
        if (implode('', $out) !== '') { $rows[$ri] = $out; $ri++; }
    }
    fclose($h);
    return $rows;
}

/** Разобрать строки на блоки-опросы. Формат: строка вопроса A=вопрос B=тип C=дедлайн D..=варианты;
 *  далее строки вариантов в D (допустимо E.. в строке вопроса). */
function parse_poll_blocks(array $rows): array {
    $out = [];
    $cur = null;
    $titleRow = null;
    $flush = function () use (&$cur, &$out) {
        if ($cur !== null) {
            if (trim($cur['q']) === '') { $cur['err'] = 'пустой вопрос'; }
            elseif (count($cur['opts']) === 0) { $cur['err'] = 'нет ни одного варианта ответа'; }
            $out[] = $cur;
            $cur = null;
        }
    };
    foreach ($rows as $ri => $r) {
        $a = isset($r[0]) ? trim((string)$r[0]) : '';
        $b = isset($r[1]) ? trim((string)$r[1]) : '';
        $c = isset($r[2]) ? trim((string)$r[2]) : '';
        $tail = [];
        for ($i = 3; ; $i++) { if (!isset($r[$i]) || trim((string)$r[$i]) === '') { break; } $tail[] = trim((string)$r[$i]); }

        $rowHasData = ($a !== '' || $b !== '' || $c !== '' || count($tail) > 0);
        if (!$rowHasData) { continue; }

        // Строка-название опроса: A непусто, B и D.. пусты.
        if ($a !== '' && $b === '' && count($tail) === 0 && $titleRow === null) {
            $titleRow = $a;
            continue;
        }
        // Новая строка вопроса: A непусто И B непусто.
        if ($a !== '' && $b !== '') {
            $flush();
            $type = 'single';
            $bl = lc($b);
            if (strpos($bl, 'неск') === 0 || strpos($bl, 'multi') === 0) { $type = 'multi'; }
            if ($c !== '') { /* дедлайн первого вопроса = общий для опроса */ }
            $cur = ['q' => $a, 'type' => $type, 'dl' => $c, 'opts' => $tail, 'row' => $ri, 'err' => null];
            continue;
        }
        // Строка-продолжение: A пусто, D.. непусто → варианты в текущий блок.
        if ($cur !== null && $a === '' && count($tail) > 0) {
            foreach ($tail as $t) { $cur['opts'][] = $t; }
            continue;
        }
        // Строка-название опроса уже была, а эта строка — просто вопрос без типа? Пропуск.
    }
    $flush();
    $ftitle = '';
    if ($titleRow !== null) {
        if (preg_match('/^Название опроса\s*:\s*(.+)$/ui', $titleRow, $m)) { $ftitle = trim($m[1]); }
        else { $ftitle = $titleRow; }
    }
    return ['blocks' => $out, 'title' => $ftitle];
}

/** Валидировать дедлайн блока → 'Y-m-d 23:59:59' или null + текст ошибки. */
function parse_block_deadline(?string $s): array {
    $s = trim((string)$s);
    if ($s === '') { return [null, null]; }
    foreach (['d.m.Y', 'Y-m-d', 'd.m.Y H:i'] as $fmt) {
        $d = DateTime::createFromFormat($fmt, $s, poll_tz());
        if ($d !== false && $d->format($fmt) === $s) {
            return [$d->format('Y-m-d') . ($fmt === 'd.m.Y H:i' ? ' ' . $d->format('H:i:s') : ' 23:59:59'), null];
        }
    }
    return [null, 'не удалось разобрать дедлайн "' . $s . '"'];
}

/** Сгенерировать минимальный .xlsx-шаблон импорта (без внешних библиотек). */
function xlsx_write_template(string $path): bool {
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) { return false; }
    $zip->addFromString('[Content_Types].xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '</Types>');
    $zip->addFromString('_rels/.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>');
    $zip->addFromString('xl/workbook.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
        . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="Опрос" sheetId="1" r:id="rId1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '</Relationships>');

    $esc = function ($s) { return htmlspecialchars($s, ENT_XML1, 'UTF-8'); };
    $cell = function ($ref, $v) use ($esc) { return '<c r="' . $ref . '" t="inlineStr"><is><t>' . $esc($v) . '</t></is></c>'; };
    $body = '';
    $rows = [
        [0 => 'Название опроса: график работы дежурств'],
        [0 => 'Какие темы вынести на собрание в апреле?', 1 => 'несколько', 2 => '31.01.2027', 3 => 'Безопасность'],
        [0 => '', 1 => '', 2 => '', 3 => 'Оборудование'],
        [0 => '', 1 => '', 2 => '', 3 => 'Организационные вопросы'],
        [0 => 'Устраивает ли вас график дежурств?', 1 => 'один', 2 => '', 3 => 'Да'],
        [0 => '', 1 => '', 2 => '', 3 => 'Нет'],
        [0 => '', 1 => '', 2 => '', 3 => 'Затрудняюсь ответить'],
    ];
    for ($i = 0; $i < count($rows); $i++) {
        $r = $i + 1;
        $body .= '<row r="' . $r . '">';
        foreach ($rows[$i] as $ci => $v) {
            if ($v !== '') { $body .= $cell(col_letter($ci) . $r, $v); }
        }
        $body .= '</row>';
    }
    $zip->addFromString('xl/worksheets/sheet1.xml',
        '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>' . $body . '</sheetData></worksheet>');
    $zip->close();
    return true;
}

function col_letter(int $i): string {
    $s = '';
    $i++;
    while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m) . $s; $i = intdiv($i - $m - 1, 26); }
    return $s;
}
