<?php
/**
 * Resume parsing (v1.9.0): reads the text of a PDF, DOCX or DOC resume and picks out
 * name, email, phone, experience, skills, certifications, notice period and location.
 * Pure PHP, so it works on shared hosting without extra programs; when the server has
 * the `pdftotext` tool it is used for PDFs (better reading order), with the PHP reader as fallback.
 */
defined('APP_ROOT') or exit;

const RESUME_TEXT_MAX = 200000; // characters stored per resume

function v19_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            db()->query('SELECT 1 FROM resume_texts LIMIT 1');
            $ok = true;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}

/* ------------------------------------------------------------------ text extraction */

/** Returns ['text' => string, 'method' => 'pdf'|'pdftotext'|'docx'|'doc'|''] (never throws). */
function resume_extract_text(string $path, string $ext): array
{
    $ext = strtolower($ext);
    $text = '';
    $method = '';
    try {
        if ($ext === 'pdf') {
            $text = resume_pdftotext($path);
            $method = 'pdftotext';
            if (mb_strlen(trim($text)) < 40) {
                $data = (string) @file_get_contents($path);
                $text = resume_pdf_text($data);
                $method = 'pdf';
            }
        } elseif ($ext === 'docx') {
            $text = resume_docx_text($path);
            $method = 'docx';
        } elseif ($ext === 'doc') {
            $text = resume_doc_text((string) @file_get_contents($path));
            $method = 'doc';
        }
    } catch (Throwable $t) {
        error_log('[' . date('c') . '] resume parse: ' . $t->getMessage());
    }
    $text = resume_clean_text($text);
    return ['text' => mb_substr($text, 0, RESUME_TEXT_MAX), 'method' => $text === '' ? '' : $method];
}

function resume_clean_text(string $t): string
{
    if (!mb_check_encoding($t, 'UTF-8')) {
        $t = mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
    }
    $t = str_replace(["\r\n", "\r", "\f", "\u{00A0}", "\u{200B}", "\u{FEFF}"], ["\n", "\n", "\n", ' ', '', ''], $t);
    $t = preg_replace('/[^\P{C}\n\t]/u', '', $t) ?? '';
    $t = preg_replace('/[ \t]+/u', ' ', $t) ?? '';
    $t = preg_replace('/ *\n */u', "\n", $t) ?? '';
    $t = preg_replace('/\n{3,}/u', "\n\n", $t) ?? '';
    return trim($t);
}

/** The server's pdftotext, if it has one and may run it. */
function resume_pdftotext(string $path): string
{
    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    if (!function_exists('shell_exec') || in_array('shell_exec', $disabled, true)) {
        return '';
    }
    $bin = '';
    foreach (['/usr/bin/pdftotext', '/usr/local/bin/pdftotext'] as $b) {
        if (@is_executable($b)) {
            $bin = $b;
            break;
        }
    }
    if ($bin === '') {
        return '';
    }
    return (string) @shell_exec($bin . ' -enc UTF-8 -q ' . escapeshellarg($path) . ' - 2>/dev/null');
}

function resume_docx_text(string $path): string
{
    if (!class_exists('ZipArchive')) {
        return '';
    }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return '';
    }
    $parts = [];
    // Headers first: names and contact details often sit in the page header
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = (string) $zip->getNameIndex($i);
        if (preg_match('#^word/header\d*\.xml$#', $n)) {
            $parts[] = $n;
        }
    }
    sort($parts);
    $parts[] = 'word/document.xml';
    $out = '';
    foreach ($parts as $n) {
        $xml = $zip->getFromName($n);
        if ($xml === false || strlen($xml) > 30 * 1048576) {
            continue;
        }
        $xml = preg_replace(['#<w:tab/>#', '#<w:br[^>]*/>#', '#</w:p>#', '#<w:cr/>#', '#</w:tc>#'], ["\t", "\n", "\n", "\n", "\t"], $xml);
        $out .= html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8') . "\n";
    }
    $zip->close();
    return $out;
}

/** Streams of an OLE compound file (the container of .doc files): [name => bytes] */
function resume_cfb_streams(string $d, array $want): array
{
    if (strlen($d) < 1536 || substr($d, 0, 8) !== "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1") {
        return [];
    }
    $u16 = fn($o) => unpack('v', substr($d, $o, 2))[1];
    $u32 = fn($o) => unpack('V', substr($d, $o, 4))[1];
    $ss = 1 << $u16(0x1E);
    $mss = 1 << $u16(0x20);
    $sec = fn($n) => substr($d, 512 + $n * $ss, $ss);
    // FAT sectors listed in the header (and in DIFAT sectors for big files)
    $fatSecs = [];
    for ($i = 0; $i < 109; $i++) {
        $v = $u32(0x4C + 4 * $i);
        if ($v < 0xFFFFFFFA) {
            $fatSecs[] = $v;
        }
    }
    $dif = $u32(0x44);
    for ($guard = 0; $dif < 0xFFFFFFFA && $guard < 1000; $guard++) {
        $b = $sec($dif);
        $n = intdiv($ss, 4) - 1;
        for ($i = 0; $i < $n; $i++) {
            $v = unpack('V', substr($b, 4 * $i, 4))[1];
            if ($v < 0xFFFFFFFA) {
                $fatSecs[] = $v;
            }
        }
        $dif = unpack('V', substr($b, 4 * $n, 4))[1];
    }
    $fat = [];
    foreach ($fatSecs as $fs) {
        $fat = array_merge($fat, array_values(unpack('V*', $sec($fs))));
    }
    $chain = function (int $start, array $table, callable $read, int $limit) {
        $out = '';
        for ($n = $start, $guard = 0; $n < 0xFFFFFFFA && $guard < 200000 && strlen($out) < $limit; $guard++) {
            $out .= $read($n);
            $n = $table[$n] ?? 0xFFFFFFFE;
        }
        return $out;
    };
    $dir = $chain($u32(0x30), $fat, $sec, 4 * 1048576);
    $entries = [];
    for ($o = 0; $o + 128 <= strlen($dir); $o += 128) {
        $nl = unpack('v', substr($dir, $o + 0x40, 2))[1];
        if ($nl < 2 || $nl > 64) {
            continue;
        }
        $name = (string) @mb_convert_encoding(substr($dir, $o, $nl - 2), 'UTF-8', 'UTF-16LE');
        $entries[$name] = ['type' => ord($dir[$o + 0x42]), 'start' => unpack('V', substr($dir, $o + 0x74, 4))[1], 'size' => unpack('V', substr($dir, $o + 0x78, 4))[1]];
    }
    $cutoff = $u32(0x38) ?: 4096;
    $mini = null;
    $out = [];
    foreach ($want as $w) {
        if (!isset($entries[$w])) {
            continue;
        }
        $e = $entries[$w];
        if ($e['size'] < $cutoff) {
            if ($mini === null) {
                $root = $entries['Root Entry'] ?? null;
                $miniStream = $root ? $chain($root['start'], $fat, $sec, $root['size'] + $ss) : '';
                $miniFat = array_values((array) @unpack('V*', $chain($u32(0x3C), $fat, $sec, 4 * 1048576)));
                $mini = [$miniStream, $miniFat];
            }
            $out[$w] = substr($chain($e['start'], $mini[1], fn($n) => substr($mini[0], $n * $mss, $mss), $e['size'] + $mss), 0, $e['size']);
        } else {
            $out[$w] = substr($chain($e['start'], $fat, $sec, $e['size'] + $ss), 0, $e['size']);
        }
    }
    return $out;
}

/** Word 97-2003 text through the piece table (main text, then headers). */
function resume_doc_piece_text(string $data): string
{
    $st = resume_cfb_streams($data, ['WordDocument', '0Table', '1Table']);
    $wd = $st['WordDocument'] ?? '';
    if (strlen($wd) < 0x1AA || unpack('v', substr($wd, 0, 2))[1] !== 0xA5EC) {
        return '';
    }
    $flags = unpack('v', substr($wd, 0x0A, 2))[1];
    $tbl = $st[($flags & 0x0200) ? '1Table' : '0Table'] ?? '';
    $ccpText = unpack('V', substr($wd, 0x4C, 4))[1];
    $ccpFtn = unpack('V', substr($wd, 0x50, 4))[1];
    $ccpHdd = unpack('V', substr($wd, 0x54, 4))[1];
    $fcClx = unpack('V', substr($wd, 0x1A2, 4))[1];
    $lcbClx = unpack('V', substr($wd, 0x1A6, 4))[1];
    $clx = substr($tbl, $fcClx, $lcbClx);
    $p = 0;
    while ($p < strlen($clx) && $clx[$p] === "\x01") {
        $p += 3 + unpack('v', substr($clx, $p + 1, 2))[1];
    }
    if (($clx[$p] ?? '') !== "\x02") {
        return '';
    }
    $lcb = unpack('V', substr($clx, $p + 1, 4))[1];
    $plc = substr($clx, $p + 5, $lcb);
    $n = intdiv($lcb - 4, 12);
    $text = '';
    for ($i = 0; $i < $n && mb_strlen($text) < RESUME_TEXT_MAX; $i++) {
        $cp0 = unpack('V', substr($plc, 4 * $i, 4))[1];
        $cp1 = unpack('V', substr($plc, 4 * ($i + 1), 4))[1];
        $fc = unpack('V', substr($plc, 4 * ($n + 1) + 8 * $i + 2, 4))[1];
        $len = max(0, $cp1 - $cp0);
        if ($fc & 0x40000000) {
            $text .= mb_convert_encoding(substr($wd, ($fc & 0x3FFFFFFF) >> 1, $len), 'UTF-8', 'Windows-1252');
        } else {
            $text .= (string) @mb_convert_encoding(substr($wd, $fc, 2 * $len), 'UTF-8', 'UTF-16LE');
        }
    }
    $main = mb_substr($text, 0, $ccpText);
    $hdr = $ccpHdd ? mb_substr($text, $ccpText + $ccpFtn, $ccpHdd) : '';
    $clean = fn($t) => preg_replace(['/\x13[^\x14\x15]*\x14?|\x15/u', '/[\x07]/u', '/[\x0B\x0D]/u', '/[\x00-\x08\x0E-\x1F]/u'], ['', "\t", "\n", ''], $t) ?? '';
    return trim($clean($hdr)) . "\n" . $clean($main);
}

/** Old binary .doc: the piece table when it can be read, otherwise text runs (UTF-16 or 8-bit). */
function resume_doc_text(string $data): string
{
    if ($data === '') {
        return '';
    }
    try {
        $t = resume_doc_piece_text($data);
        if (mb_strlen(trim($t)) > 20) {
            return $t;
        }
    } catch (Throwable $e) {
        // fall back to the text runs below
    }
    $wide = '';
    if (preg_match_all('/(?:[\x20-\x7E\x0D\x09]\x00|[\x00-\xFF][\x01-\x25]){6,}/s', $data, $m)) {
        foreach ($m[0] as $run) {
            $s = @mb_convert_encoding($run, 'UTF-8', 'UTF-16LE');
            if ($s !== false && preg_match('/[a-z]{2,}.*\s/i', $s)) {
                $wide .= $s . "\n";
            }
        }
    }
    $narrow = '';
    if (preg_match_all('/[\x20-\x7E\x0D\x09\x80-\xFF]{8,}/', $data, $m)) {
        foreach ($m[0] as $run) {
            if (preg_match('/[a-z]{3,}/i', $run) && substr_count($run, ' ') >= 1 && preg_match_all('/[a-z]/i', $run) > strlen($run) * 0.5) {
                $narrow .= mb_convert_encoding($run, 'UTF-8', 'Windows-1252') . "\n";
            }
        }
    }
    $letters = fn($s) => preg_match_all('/\p{L}/u', $s);
    $text = str_replace("\r", "\n", $letters($wide) > $letters($narrow) ? $wide : $narrow);
    // Drop the style, font and file-structure names Word stores next to the text
    $noise = '/^(?:Root Entry|.*\bChar|Heading \d|Default Paragraph Font|Normal(?: \(Web\)| Table)?|Title|Subtitle|ListLabel \d+|.*Emphasis|.*Reference|Book Title|Table (?:Normal|Grid)'
           . '|No List|Body Text.*|Quote|Intense Quote|Macro Text|List Paragraph|Header|Footer|Caption|Index|Contents \d|Hyperlink|Balloon Text|Strong|Microsoft (?:Office )?Word.*|Word\.Document\.\d+'
           . '|MSWordDoc|.?SummaryInformation|.?DocumentSummaryInformation|WordDocument|.?CompObj|[01]Table|Data|Times New Roman|Arial|Calibri.*|Cambria.*|Symbol|Liberation .*|DejaVu .*|Courier New'
           . '|Wingdings|Verdana|Tahoma|Segoe UI|Georgia|OpenSymbol|Noto .*|.*Heading.*|LibreOffice.*|Writer)$/i';
    $keep = [];
    foreach (explode("\n", $text) as $l) {
        $t = trim($l);
        if ($t !== '' && !preg_match($noise, $t)) {
            $keep[] = $t;
        }
    }
    return implode("\n", $keep);
}

/* ---------- PDF (pure PHP) ---------- */

/** Reads every object of a PDF: [num => ['dict' => string, 'stream' => ?string]] */
function resume_pdf_objects(string $data): array
{
    $objs = [];
    if (!preg_match_all('/(?<![0-9])(\d{1,7})\s+(\d{1,5})\s+obj\b/', $data, $m, PREG_OFFSET_CAPTURE)) {
        return $objs;
    }
    $skipUntil = 0;
    $budget = 40 * 1048576; // decoded bytes we are willing to handle
    foreach ($m[0] as $i => $hit) {
        $start = $hit[1] + strlen($hit[0]);
        if ($hit[1] < $skipUntil) {
            continue; // inside an earlier stream
        }
        $num = (int) $m[1][$i][0];
        $end = strpos($data, 'endobj', $start);
        if ($end === false) {
            $end = strlen($data);
        }
        $sPos = strpos($data, 'stream', $start);
        $stream = null;
        if ($sPos !== false && $sPos < $end) {
            $dict = substr($data, $start, $sPos - $start);
            $dataStart = $sPos + 6;
            if (($data[$dataStart] ?? '') === "\r") {
                $dataStart++;
            }
            if (($data[$dataStart] ?? '') === "\n") {
                $dataStart++;
            }
            $len = preg_match('/\/Length\s+(\d+)(?!\s+\d+\s+R)/', $dict, $lm) ? (int) $lm[1] : -1;
            if ($len >= 0 && substr($data, $dataStart + $len, 30) !== false && preg_match('/^\s*endstream/', substr($data, $dataStart + $len, 30))) {
                $raw = substr($data, $dataStart, $len);
                $after = $dataStart + $len;
            } else {
                $es = strpos($data, 'endstream', $dataStart);
                if ($es === false) {
                    continue;
                }
                $raw = rtrim(substr($data, $dataStart, $es - $dataStart), "\r\n");
                $after = $es;
            }
            $skipUntil = $after;
            $end = strpos($data, 'endobj', $after);
            $end = $end === false ? strlen($data) : $end;
            if ($budget > 0) {
                $stream = resume_pdf_decode($dict, $raw);
                $budget -= strlen((string) $stream);
            }
        } else {
            $dict = substr($data, $start, $end - $start);
        }
        $objs[$num] = ['dict' => $dict, 'stream' => $stream];
    }
    // Objects packed inside object streams (PDF 1.5+, e.g. Word "Save as PDF")
    foreach ($objs as $o) {
        if ($o['stream'] === null || !preg_match('/\/Type\s*\/ObjStm\b/', $o['dict'])) {
            continue;
        }
        $n = preg_match('/\/N\s+(\d+)/', $o['dict'], $a) ? (int) $a[1] : 0;
        $first = preg_match('/\/First\s+(\d+)/', $o['dict'], $a) ? (int) $a[1] : 0;
        $head = preg_split('/\s+/', trim(substr($o['stream'], 0, $first)));
        $pairs = [];
        for ($k = 0; $k + 1 < count($head) && $k < 2 * $n; $k += 2) {
            $pairs[] = [(int) $head[$k], (int) $head[$k + 1]];
        }
        foreach ($pairs as $k => [$onum, $off]) {
            $next = $pairs[$k + 1][1] ?? (strlen($o['stream']) - $first);
            if (!isset($objs[$onum])) {
                $objs[$onum] = ['dict' => substr($o['stream'], $first + $off, $next - $off), 'stream' => null];
            }
        }
    }
    return $objs;
}

function resume_pdf_decode(string $dict, string $raw): ?string
{
    if (!preg_match('/\/Filter\s*(\[[^\]]*\]|\/\w+)/', $dict, $f)) {
        return $raw;
    }
    $filters = preg_match_all('/\/(\w+)/', $f[1], $fm) ? $fm[1] : [];
    foreach ($filters as $flt) {
        if ($flt === 'FlateDecode' || $flt === 'Fl') {
            $out = @gzuncompress($raw);
            if ($out === false) {
                $out = @gzinflate(substr($raw, 2));
            }
            if ($out === false) {
                $out = @gzinflate($raw);
            }
            if ($out === false) {
                return null;
            }
            $raw = $out;
        } elseif ($flt === 'ASCIIHexDecode' || $flt === 'AHx') {
            $raw = (string) @hex2bin(preg_replace('/[^0-9a-f]/i', '', $raw) . (strlen(preg_replace('/[^0-9a-f]/i', '', $raw)) % 2 ? '0' : ''));
        } elseif ($flt === 'ASCII85Decode' || $flt === 'A85') {
            $raw = resume_ascii85($raw);
        } else {
            return null; // images and other encodings hold no text we can use
        }
    }
    return $raw;
}

function resume_ascii85(string $in): string
{
    $in = preg_replace('/\s+/', '', $in);
    if (str_starts_with($in, '<~')) {
        $in = substr($in, 2);
    }
    $e = strpos($in, '~>');
    if ($e !== false) {
        $in = substr($in, 0, $e);
    }
    $out = '';
    $tuple = [];
    for ($i = 0, $n = strlen($in); $i < $n; $i++) {
        $c = $in[$i];
        if ($c === 'z' && !$tuple) {
            $out .= "\0\0\0\0";
            continue;
        }
        $v = ord($c) - 33;
        if ($v < 0 || $v > 84) {
            continue;
        }
        $tuple[] = $v;
        if (count($tuple) === 5) {
            $num = (((($tuple[0] * 85 + $tuple[1]) * 85 + $tuple[2]) * 85 + $tuple[3]) * 85 + $tuple[4]) & 0xFFFFFFFF;
            $out .= pack('N', $num);
            $tuple = [];
        }
    }
    if ($tuple) {
        $k = count($tuple);
        $tuple = array_pad($tuple, 5, 84);
        $num = (((($tuple[0] * 85 + $tuple[1]) * 85 + $tuple[2]) * 85 + $tuple[3]) * 85 + $tuple[4]) & 0xFFFFFFFF;
        $out .= substr(pack('N', $num), 0, $k - 1);
    }
    return $out;
}

/** ToUnicode CMap -> ['w' => bytes per code, 'map' => [code => utf8]] */
function resume_pdf_cmap(string $cm): array
{
    $w = 1;
    if (preg_match('/begincodespacerange\s*<([0-9a-f]+)>/i', $cm, $m)) {
        $w = max(1, intdiv(strlen($m[1]), 2));
    }
    $map = [];
    $u = function (string $hex): string {
        $hex = preg_replace('/[^0-9a-f]/i', '', $hex);
        if (strlen($hex) % 4) {
            $hex = str_pad($hex, (int) ceil(strlen($hex) / 4) * 4, '0', STR_PAD_LEFT);
        }
        $s = @mb_convert_encoding((string) hex2bin($hex), 'UTF-8', 'UTF-16BE');
        return $s === false ? '' : $s;
    };
    if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cm, $blocks)) {
        foreach ($blocks[1] as $b) {
            if (preg_match_all('/<([0-9a-f]+)>\s*<([0-9a-f]*)>/i', $b, $p, PREG_SET_ORDER)) {
                foreach ($p as $x) {
                    $map[hexdec($x[1])] = $u($x[2]);
                }
            }
        }
    }
    if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cm, $blocks)) {
        foreach ($blocks[1] as $b) {
            if (preg_match_all('/<([0-9a-f]+)>\s*<([0-9a-f]+)>\s*(<[0-9a-f]+>|\[[^\]]*\])/i', $b, $p, PREG_SET_ORDER)) {
                foreach ($p as $x) {
                    $lo = hexdec($x[1]);
                    $hi = min(hexdec($x[2]), $lo + 65535);
                    if ($x[3][0] === '[') {
                        preg_match_all('/<([0-9a-f]+)>/i', $x[3], $arr);
                        foreach ($arr[1] as $k => $h) {
                            $map[$lo + $k] = $u($h);
                        }
                    } else {
                        $hex = trim($x[3], '<>');
                        $base = hexdec(substr($hex, -4));
                        $prefix = substr($hex, 0, -4);
                        for ($c = $lo; $c <= $hi; $c++) {
                            $map[$c] = $u($prefix . str_pad(dechex($base + $c - $lo), 4, '0', STR_PAD_LEFT));
                        }
                    }
                }
            }
        }
    }
    return ['w' => $w, 'map' => $map];
}

function resume_pdf_text(string $data): string
{
    if (strncmp(ltrim(substr($data, 0, 1024)), '%PDF', 4) !== 0 && strpos(substr($data, 0, 1024), '%PDF') === false) {
        return '';
    }
    $objs = resume_pdf_objects($data);
    if (!$objs) {
        return '';
    }
    $ref = fn(string $s, string $key) => preg_match('/\/' . $key . '\s+(\d+)\s+\d+\s+R/', $s, $m) ? (int) $m[1] : null;
    $deref = function (string $dict, string $key) use ($objs, $ref): string {
        // value of /Key as a dictionary body (inline << >> or an indirect object)
        if (($n = $ref($dict, $key)) !== null) {
            return $objs[$n]['dict'] ?? '';
        }
        $p = strpos($dict, '/' . $key);
        if ($p === false) {
            return '';
        }
        $s = strpos($dict, '<<', $p);
        if ($s === false) {
            return '';
        }
        $depth = 0;
        for ($i = $s, $L = strlen($dict); $i < $L - 1; $i++) {
            if ($dict[$i] === '<' && $dict[$i + 1] === '<') {
                $depth++;
                $i++;
            } elseif ($dict[$i] === '>' && $dict[$i + 1] === '>') {
                $depth--;
                $i++;
                if ($depth === 0) {
                    return substr($dict, $s + 2, $i - $s - 3);
                }
            }
        }
        return '';
    };
    // Fonts: resource name -> cmap (or null = single-byte text)
    $cmaps = [];
    $fontInfo = function (int $fnum) use (&$cmaps, $objs, $ref) {
        if (array_key_exists($fnum, $cmaps)) {
            return $cmaps[$fnum];
        }
        $d = $objs[$fnum]['dict'] ?? '';
        $tu = $ref($d, 'ToUnicode');
        $cm = $tu !== null && isset($objs[$tu]['stream']) ? resume_pdf_cmap((string) $objs[$tu]['stream']) : null;
        if (!$cm && preg_match('/\/Subtype\s*\/Type0/', $d)) {
            $cm = ['w' => 2, 'map' => []]; // CID font without a map: text cannot be decoded
        }
        return $cmaps[$fnum] = $cm;
    };
    $fontsOf = function (string $resDict) use ($deref, $fontInfo): array {
        $fd = $deref($resDict, 'Font');
        $out = [];
        if (preg_match_all('/\/([^\s\/<>\[\]()]+)\s+(\d+)\s+\d+\s+R/', $fd, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $out[$x[1]] = $fontInfo((int) $x[2]);
            }
        }
        return $out;
    };
    // Pages in document order (Catalog -> Pages tree); falls back to object order
    $pages = [];
    $walk = function (int $n, int $depth, string $inheritRes) use (&$walk, &$pages, $objs, $ref, $deref) {
        if ($depth > 30 || !isset($objs[$n]) || count($pages) > 60) {
            return;
        }
        $d = $objs[$n]['dict'];
        $res = strpos($d, '/Resources') !== false ? $deref($d, 'Resources') : $inheritRes;
        if (preg_match('/\/Type\s*\/Pages\b/', $d) && preg_match('/\/Kids\s*\[([^\]]*)\]/', $d, $k)) {
            preg_match_all('/(\d+)\s+\d+\s+R/', $k[1], $kids);
            foreach ($kids[1] as $kid) {
                $walk((int) $kid, $depth + 1, $res);
            }
        } elseif (preg_match('/\/Type\s*\/Page(?![s\w])/', $d)) {
            $pages[] = [$n, $res];
        }
    };
    foreach ($objs as $n => $o) {
        if (preg_match('/\/Type\s*\/Catalog\b/', $o['dict']) && ($root = $ref($o['dict'], 'Pages')) !== null) {
            $walk($root, 0, '');
            break;
        }
    }
    if (!$pages) {
        foreach ($objs as $n => $o) {
            if (preg_match('/\/Type\s*\/Page(?![s\w])/', $o['dict'])) {
                $pages[] = [$n, $deref($o['dict'], 'Resources')];
            }
        }
    }
    $out = '';
    foreach (array_slice($pages, 0, 60) as [$pn, $res]) {
        $d = $objs[$pn]['dict'];
        $content = '';
        if (preg_match('/\/Contents\s*\[([^\]]*)\]/', $d, $c)) {
            preg_match_all('/(\d+)\s+\d+\s+R/', $c[1], $cs);
            foreach ($cs[1] as $cn) {
                $content .= ($objs[(int) $cn]['stream'] ?? '') . "\n";
            }
        } elseif (($cn = $ref($d, 'Contents')) !== null) {
            $content = (string) ($objs[$cn]['stream'] ?? '');
        }
        $fonts = $fontsOf($res);
        // Text inside form XObjects used on the page
        $xo = $deref($res, 'XObject');
        if ($xo && preg_match_all('/\/([^\s\/<>\[\]()]+)\s+(\d+)\s+\d+\s+R/', $xo, $xm, PREG_SET_ORDER)) {
            foreach ($xm as $x) {
                $xd = $objs[(int) $x[2]]['dict'] ?? '';
                if (preg_match('/\/Subtype\s*\/Form/', $xd) && isset($objs[(int) $x[2]]['stream'])) {
                    $fonts += $fontsOf($deref($xd, 'Resources'));
                    $content .= "\n" . $objs[(int) $x[2]]['stream'];
                }
            }
        }
        $out .= resume_pdf_content_text($content, $fonts) . "\n\n";
    }
    return $out;
}

/** Runs the text operators of a page content stream. */
function resume_pdf_content_text(string $s, array $fonts): string
{
    $out = '';
    $stack = [];
    $arrays = [];
    $font = null;
    $lastY = null;
    $fs = 10.0;      // font size (text space)
    $lineX = 0.0;    // x where the current line started (Td moves are relative to it)
    $curX = 0.0;     // estimated x where the last shown text ended
    $L = strlen($s);
    $decode = function (string $bytes) use (&$font): string {
        if ($font === null) {
            $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $bytes);
            return mb_convert_encoding($t, 'UTF-8', 'Windows-1252');
        }
        $w = $font['w'];
        $r = '';
        for ($i = 0, $n = strlen($bytes); $i + $w <= $n; $i += $w) {
            $code = $w === 1 ? ord($bytes[$i]) : hexdec(bin2hex(substr($bytes, $i, $w)));
            if (isset($font['map'][$code])) {
                $r .= $font['map'][$code];
            } elseif (!$font['map'] && $w === 1) {
                $r .= mb_convert_encoding($bytes[$i], 'UTF-8', 'Windows-1252');
            }
        }
        return $r;
    };
    $emit = function (string $t) use (&$out, &$curX, &$fs) {
        $out .= $t;
        $curX += mb_strlen($t) * $fs * 0.45; // no glyph widths: an average character width is close enough
    };
    $space = function () use (&$out) {
        if ($out !== '' && !in_array(substr($out, -1), [' ', "\n"], true)) {
            $out .= ' ';
        }
    };
    $newline = function () use (&$out) {
        if ($out !== '' && substr($out, -1) !== "\n") {
            $out = rtrim($out, ' ') . "\n";
        }
    };
    for ($i = 0; $i < $L; $i++) {
        $ch = $s[$i];
        if ($ch === '%') {
            while ($i < $L && $s[$i] !== "\n" && $s[$i] !== "\r") {
                $i++;
            }
            continue;
        }
        if (ctype_space($ch)) {
            continue;
        }
        if ($ch === '(') {
            $depth = 1;
            $str = '';
            for ($i++; $i < $L; $i++) {
                $c = $s[$i];
                if ($c === '\\') {
                    $i++;
                    $e = $s[$i] ?? '';
                    $map = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", '(' => '(', ')' => ')', '\\' => '\\'];
                    if (isset($map[$e])) {
                        $str .= $map[$e];
                    } elseif ($e >= '0' && $e <= '7') {
                        $oct = $e;
                        while (strlen($oct) < 3 && isset($s[$i + 1]) && $s[$i + 1] >= '0' && $s[$i + 1] <= '7') {
                            $oct .= $s[++$i];
                        }
                        $str .= chr(octdec($oct) & 0xFF);
                    } elseif ($e === "\r") {
                        if (($s[$i + 1] ?? '') === "\n") {
                            $i++;
                        }
                    } elseif ($e !== "\n") {
                        $str .= $e;
                    }
                    continue;
                }
                if ($c === '(') {
                    $depth++;
                } elseif ($c === ')' && --$depth === 0) {
                    break;
                }
                $str .= $c;
            }
            $tok = ['s', $str];
        } elseif ($ch === '<' && ($s[$i + 1] ?? '') === '<') {
            $i++;
            $tok = ['d', '<<'];
        } elseif ($ch === '>' && ($s[$i + 1] ?? '') === '>') {
            $i++;
            $tok = ['d', '>>'];
        } elseif ($ch === '<') {
            $j = strpos($s, '>', $i);
            $j = $j === false ? $L : $j;
            $hex = preg_replace('/[^0-9a-f]/i', '', substr($s, $i + 1, $j - $i - 1));
            if (strlen($hex) % 2) {
                $hex .= '0';
            }
            $tok = ['s', (string) hex2bin($hex)];
            $i = $j;
        } elseif ($ch === '[') {
            $arrays[] = count($stack);
            continue;
        } elseif ($ch === ']') {
            $from = array_pop($arrays) ?? 0;
            $tok = ['a', array_splice($stack, $from)];
        } elseif ($ch === '/') {
            $j = $i + 1;
            while ($j < $L && !ctype_space($s[$j]) && strpos('/[]()<>{}%', $s[$j]) === false) {
                $j++;
            }
            $tok = ['n', substr($s, $i + 1, $j - $i - 1)];
            $i = $j - 1;
        } else {
            $j = $i;
            while ($j < $L && !ctype_space($s[$j]) && strpos('/[]()<>{}%', $s[$j]) === false) {
                $j++;
            }
            $word = substr($s, $i, max(1, $j - $i));
            $i = max($i, $j - 1);
            if (is_numeric($word)) {
                $tok = ['f', (float) $word];
            } else {
                // operator
                $op = $word;
                switch ($op) {
                    case 'Tf':
                        $name = $stack[count($stack) - 2][1] ?? null;
                        $font = is_string($name) ? ($fonts[$name] ?? null) : null;
                        $size = $stack[count($stack) - 1][1] ?? null;
                        if (is_float($size) && $size > 0) {
                            $fs = $size;
                        }
                        break;
                    case 'Tj':
                        if ($stack && end($stack)[0] === 's') {
                            $emit($decode(end($stack)[1]));
                        }
                        break;
                    case "'":
                    case '"':
                        $newline();
                        if ($stack && end($stack)[0] === 's') {
                            $emit($decode(end($stack)[1]));
                        }
                        break;
                    case 'TJ':
                        if ($stack && end($stack)[0] === 'a') {
                            foreach (end($stack)[1] as $el) {
                                if ($el[0] === 's') {
                                    $emit($decode($el[1]));
                                } elseif ($el[0] === 'f') {
                                    $curX -= $el[1] / 1000 * $fs;
                                    if ($el[1] < -180) {
                                        $space();
                                    }
                                }
                            }
                        }
                        break;
                    case 'Td':
                    case 'TD':
                        $ty = $stack[count($stack) - 1][1] ?? 0;
                        $tx = $stack[count($stack) - 2][1] ?? 0;
                        if (is_float($ty) && abs($ty) > 0.5) {
                            $newline();
                            $lineX = $curX = 0.0;
                        } elseif (is_float($tx)) {
                            $lineX += $tx;
                            if ($lineX - $curX > $fs * 0.25) {
                                $space(); // a real gap between two pieces of text on the same line
                            }
                            $curX = $lineX;
                        }
                        break;
                    case 'T*':
                        $newline();
                        break;
                    case 'Tm':
                        $y = $stack[count($stack) - 1][1] ?? null;
                        $x = $stack[count($stack) - 2][1] ?? null;
                        if (is_float($y)) {
                            if ($lastY !== null && abs($y - $lastY) > 0.5) {
                                $newline();
                            } elseif (!is_float($x) || $x - $curX > $fs * 0.25) {
                                $space();
                            }
                            $lastY = $y;
                            $lineX = $curX = is_float($x) ? $x : 0.0;
                        }
                        break;
                    case 'BT':
                        break;
                    case 'ET':
                        $space();
                        break;
                    case 'ID': // inline image data: skip to EI
                        $e = strpos($s, 'EI', $i);
                        while ($e !== false && !(ctype_space($s[$e - 1] ?? ' ') && (ctype_space($s[$e + 2] ?? ' ')))) {
                            $e = strpos($s, 'EI', $e + 2);
                        }
                        $i = $e === false ? $L : $e + 1;
                        break;
                }
                $stack = [];
                $arrays = [];
                continue;
            }
        }
        $stack[] = $tok;
        if (count($stack) > 2000) {
            $stack = array_slice($stack, -50);
            $arrays = [];
        }
    }
    return $out;
}

/* ------------------------------------------------------------------ field extraction */

/** Common skills (canonical spelling). Requirement skills are added at run time. */
function resume_skill_vocab(): array
{
    static $v = null;
    if ($v !== null) {
        return $v;
    }
    $base = ['Palo Alto', 'Panorama', 'PAN-OS', 'GlobalProtect', 'Fortinet', 'FortiGate', 'Check Point', 'Cisco ASA', 'Cisco', 'Juniper', 'F5', 'Zscaler', 'Sophos',
        'SonicWall', 'Firewall', 'IPS', 'IDS', 'VPN', 'IPSec', 'SSL VPN', 'NAT', 'BGP', 'OSPF', 'EIGRP', 'MPLS', 'SD-WAN', 'VLAN', 'STP', 'Routing', 'Switching',
        'Load Balancer', 'Wireshark', 'TCP/IP', 'DNS', 'DHCP', 'Active Directory', 'LDAP', 'SIEM', 'Splunk', 'QRadar', 'SOC', 'VAPT', 'Nessus', 'CrowdStrike',
        'VMware', 'vSphere', 'vCenter', 'ESXi', 'vSAN', 'NSX', 'Hyper-V', 'Citrix', 'Nutanix', 'Windows Server', 'Linux', 'RHEL', 'Ubuntu', 'Unix', 'Solaris',
        'Exchange', 'Office 365', 'Microsoft 365', 'Intune', 'SCCM', 'Azure', 'AWS', 'GCP', 'Terraform', 'Ansible', 'Kubernetes', 'Docker', 'OpenShift', 'Jenkins',
        'Git', 'DevOps', 'CI/CD', 'Python', 'Java', 'Spring Boot', 'JavaScript', 'TypeScript', 'Node.js', 'React', 'Angular', 'Vue', 'PHP', 'Laravel', '.NET', 'C#',
        'C++', 'Go', 'SQL', 'MySQL', 'PostgreSQL', 'Oracle', 'MongoDB', 'SQL Server', 'Power BI', 'Tableau', 'Excel', 'SAP', 'Salesforce', 'ServiceNow',
        'ITIL', 'Backup', 'Veeam', 'Commvault', 'NetApp', 'SAN', 'NAS', 'Storage', 'Shell Scripting', 'PowerShell', 'Bash', 'Selenium', 'Manual Testing',
        'Automation Testing', 'JIRA', 'Agile', 'Scrum', 'Project Management', 'Data Center', 'Monitoring', 'Patching', 'Troubleshooting', 'Network Security',
        'Cyber Security', 'Cloud Security', 'Penetration Testing', 'IAM', 'PAM', 'CyberArk', 'Okta', 'DLP', 'EDR', 'WAF', 'Proxy', 'Wireless', 'Meraki', 'Aruba'];
    $v = [];
    foreach ($base as $s) {
        $v[mb_strtolower($s)] = $s;
    }
    try {
        $rows = db()->query("SELECT skills, preferred_skills FROM requirements WHERE deleted_at IS NULL AND status IN ('Active','On Hold') ORDER BY id DESC LIMIT 300")->fetchAll();
        foreach ($rows as $r) {
            $orig = $r['skills'] . ' ' . $r['preferred_skills'];
            foreach (array_merge(match_split_skills($r['skills']), match_split_skills($r['preferred_skills'])) as $s) {
                if (mb_strlen($s) >= 2 && mb_strlen($s) <= 40 && substr_count($s, ' ') <= 3 && !isset($v[$s])) {
                    $p = mb_stripos($orig, $s);
                    $v[$s] = $p === false ? $s : mb_substr($orig, $p, mb_strlen($s)); // spelling as typed on the requirement
                }
            }
        }
    } catch (Throwable $t) {
        // vocabulary from requirements is optional
    }
    return $v;
}

const RESUME_CERTS = ['CCNA', 'CCNP', 'CCIE', 'PCNSA', 'PCNSE', 'PCCET', 'NSE 4', 'NSE 7', 'NSE4', 'NSE7', 'CCSA', 'CCSE', 'JNCIA', 'JNCIS', 'VCP', 'VCAP', 'MCSA', 'MCSE',
    'AZ-900', 'AZ-104', 'AZ-305', 'AZ-500', 'AWS Certified Solutions Architect', 'AWS Certified', 'Google Cloud Certified', 'RHCSA', 'RHCE', 'CKA', 'CKAD', 'ITIL', 'PMP',
    'PRINCE2', 'CISSP', 'CISM', 'CISA', 'CEH', 'OSCP', 'CompTIA Security+', 'Security+', 'Network+', 'CCSP', 'ISTQB', 'Scrum Master', 'CSM'];

/** Picks contact details and skills out of resume text. Only non-empty values are returned. */
function resume_fields(string $text): array
{
    $f = [];
    $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn($l) => $l !== ''));
    $head = implode("\n", array_slice($lines, 0, 60));

    if (preg_match('/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $text, $m)) {
        $f['email'] = strtolower(rtrim($m[0], '.'));
    }
    // Phones: Indian mobiles first, then any 10-13 digit number
    $phones = [];
    if (preg_match_all('/(?<![\d])(?:\+?\s?91[\s\-.]*|0)?([6-9]\d{2}[\s\-.]?\d{3}[\s\-.]?\d{4}|[6-9]\d{4}[\s\-.]?\d{5})(?![\d])/', $text, $m)) {
        foreach ($m[1] as $p) {
            $d = preg_replace('/\D/', '', $p);
            if (strlen($d) === 10 && !in_array($d, $phones, true)) {
                $phones[] = $d;
            }
        }
    }
    if (!$phones && preg_match_all('/\+\d[\d\s\-().]{8,16}\d/', $text, $m)) {
        foreach ($m[0] as $p) {
            $d = preg_replace('/\D/', '', $p);
            if (strlen($d) >= 10 && strlen($d) <= 13) {
                $phones[] = '+' . $d;
            }
        }
    }
    if ($phones) {
        $f['phone'] = $phones[0];
        if (isset($phones[1])) {
            $f['alternate_phone'] = $phones[1];
        }
    }
    // Name: "Name: X", else the first short line that looks like a person's name
    if (preg_match('/^\s*(?:full\s+)?name\s*[:\-]\s*([A-Za-z][A-Za-z .\']{2,60})$/mi', $head, $m)) {
        $f['full_name'] = resume_name_case($m[1]);
    } else {
        $stop = '/\b(resume|curriculum|vitae|cv|profile|summary|objective|address|email|e-mail|phone|mobile|contact|career|experience|skills|education|declaration|linkedin|page|engineer|developer|administrator|manager|consultant|analyst|specialist|technical|professional|details|india|years?)\b/i';
        foreach (array_slice($lines, 0, 15) as $l) {
            $l = trim(preg_replace('/\s+/', ' ', $l), " \t-–|•,");
            if (mb_strlen($l) < 4 || mb_strlen($l) > 40 || preg_match('/[@\d:\/]/', $l) || preg_match($stop, $l)) {
                continue;
            }
            $words = explode(' ', $l);
            if (count($words) >= 2 && count($words) <= 4 && preg_match('/^(?:[A-Za-z][A-Za-z\'\-]*\.?\s?)+$/u', $l)) {
                $f['full_name'] = resume_name_case($l);
                break;
            }
        }
    }
    // Total experience
    $yr = '(\d{1,2}(?:\.\d{1,2})?)\s*\+?\s*(?:years?|yrs?)';
    if (preg_match('/' . $yr . '(?:\s+\d{1,2}\s*months?)?\s+(?:of\s+)?(?:total\s+|overall\s+|rich\s+|extensive\s+)?(?:it\s+|professional\s+|industry\s+|work\s+|hands[\s-]on\s+)?experience/i', $text, $m)
        || preg_match('/(?:total|overall)?\s*experience\s*(?:of|:|-|–)?\s*(?:about|over|around|more than)?\s*' . $yr . '/i', $text, $m)) {
        $f['experience'] = rtrim(rtrim(number_format((float) $m[1], 1, '.', ''), '0'), '.') . ' years';
    }
    // Notice period
    if (preg_match('/notice\s*period\s*[:\-–]?\s*([^\n]{2,40})/i', $text, $m)) {
        $f['notice_period'] = rtrim(trim($m[1]), '.,;');
    } elseif (preg_match('/\bimmediate(?:ly)?\s+(?:joiner|available|joining)\b/i', $text)) {
        $f['notice_period'] = 'Immediate';
    }
    // v1.9.2: date of birth and PAN, only when labelled as such
    $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
    if (preg_match('/(?:date\s+of\s+birth|\bd\.?o\.?b\b\.?)\s*[:\-–]?\s*(\d{1,2})(?:st|nd|rd|th)?[\s\/\-.]+(\d{1,2}|[A-Za-z]{3,9})[\s\/\-.,]+(\d{4})/i', $text, $m)) {
        $mon = ctype_digit($m[2]) ? (int) $m[2] : ($months[strtolower(substr($m[2], 0, 3))] ?? 0);
        if ($mon && checkdate($mon, (int) $m[1], (int) $m[3])) {
            $f['dob'] = sprintf('%04d-%02d-%02d', $m[3], $mon, $m[1]);
        }
    }
    if (preg_match('/\bPAN(?:\s*(?:card|no\.?|number))?\s*[:\-–#]?\s*([A-Z]{5}[0-9]{4}[A-Z])\b/i', $text, $m)) {
        $f['pan_number'] = strtoupper($m[1]);
    }
    if (preg_match('/^\s*(?:current\s+(?:company|employer|organi[sz]ation)|present\s+(?:company|employer))\s*[:\-–]\s*([^\n]{2,100})$/mi', $text, $m)) {
        $f['current_company'] = rtrim(trim($m[1]), '.,;');
    }
    // Preferred location(s)
    if (preg_match('/^\s*preferred\s+(?:job\s+|work\s+)?locations?\s*[:\-–]\s*([^\n]{2,120})$/mi', $text, $m)) {
        $f['preferred_locations'] = rtrim(trim($m[1]), '.,;');
    }
    // Location
    if (preg_match('/^\s*(?:current\s+location|location|city|based\s+(?:in|at))\s*[:\-–]\s*([^\n]{2,60})$/mi', $text, $m)) {
        $f['current_location'] = rtrim(trim($m[1]), '.,;');
    }
    // Skills and certifications (whole-word matches, in the order they appear)
    $lower = mb_strtolower($text);
    $found = [];
    foreach (resume_skill_vocab() as $key => $label) {
        $p = match_has($lower, $key) ? mb_strpos($lower, $key) : false;
        if ($p !== false) {
            $found[$label] = $p;
        }
    }
    asort($found);
    // "Cisco" is left out when "Cisco ASA" was found too
    foreach (array_keys($found) as $a) {
        foreach (array_keys($found) as $b) {
            if ($a !== $b && mb_strlen($b) > mb_strlen($a) && match_has(mb_strtolower($b), mb_strtolower($a))) {
                unset($found[$a]);
                break;
            }
        }
    }
    if ($found) {
        $f['skills'] = implode(', ', array_slice(array_keys($found), 0, 30));
    }
    $certs = [];
    foreach (RESUME_CERTS as $c) {
        if (match_has($lower, mb_strtolower($c)) && !array_filter($certs, fn($x) => stripos($x, $c) !== false || stripos($c, $x) !== false)) {
            $certs[] = $c;
        }
    }
    if ($certs) {
        $f['certification'] = mb_substr(implode(', ', array_slice($certs, 0, 6)), 0, 200);
    }
    return $f;
}

function resume_name_case(string $n): string
{
    $n = trim(preg_replace('/\s+/', ' ', $n));
    return $n === mb_strtoupper($n) || $n === mb_strtolower($n) ? mb_convert_case(mb_strtolower($n), MB_CASE_TITLE) : $n;
}

/* ------------------------------------------------------------------ storage and search */

/** Reads a stored candidate resume and saves its text (used after upload and by "Read existing resumes"). */
function resume_text_store(int $candidateId, ?string $storedFile): ?int
{
    if (!v19_ready()) {
        return null;
    }
    if (!$storedFile) {
        db()->prepare('DELETE FROM resume_texts WHERE candidate_id = ?')->execute([$candidateId]);
        return null;
    }
    $path = UPLOAD_DIR . '/' . basename($storedFile);
    // Marked first, so a file that crashes the reader is not tried again and again
    db()->prepare("INSERT INTO resume_texts (candidate_id, content, chars, method) VALUES (?, '', 0, 'reading')
                   ON DUPLICATE KEY UPDATE method = 'reading'")->execute([$candidateId]);
    $res = is_file($path) ? resume_extract_text($path, pathinfo($storedFile, PATHINFO_EXTENSION)) : ['text' => '', 'method' => 'missing'];
    db()->prepare('INSERT INTO resume_texts (candidate_id, content, chars, method, parsed_at) VALUES (?,?,?,?,NOW())
                   ON DUPLICATE KEY UPDATE content = VALUES(content), chars = VALUES(chars), method = VALUES(method), parsed_at = NOW()')
        ->execute([$candidateId, $res['text'], mb_strlen($res['text']), $res['method'] ?: 'none']);
    return mb_strlen($res['text']);
}

/** Counts for Settings: resumes read so far. */
function resume_text_status(): array
{
    $total = (int) db()->query("SELECT COUNT(*) FROM candidates WHERE deleted_at IS NULL AND resume_file IS NOT NULL AND resume_file <> ''")->fetchColumn();
    $done = (int) db()->query("SELECT COUNT(*) FROM candidates c JOIN resume_texts rt ON rt.candidate_id = c.id WHERE c.deleted_at IS NULL AND c.resume_file IS NOT NULL AND c.resume_file <> ''")->fetchColumn();
    $text = (int) db()->query("SELECT COUNT(*) FROM candidates c JOIN resume_texts rt ON rt.candidate_id = c.id WHERE c.deleted_at IS NULL AND rt.chars > 0")->fetchColumn();
    return ['total' => $total, 'done' => $done, 'with_text' => $text, 'pending' => max(0, $total - $done)];
}

/** Reads the next $n resumes that have no text yet. */
function resume_text_backfill(int $n): array
{
    $st = db()->prepare("SELECT c.id, c.resume_file FROM candidates c LEFT JOIN resume_texts rt ON rt.candidate_id = c.id
                         WHERE c.deleted_at IS NULL AND c.resume_file IS NOT NULL AND c.resume_file <> '' AND rt.candidate_id IS NULL ORDER BY c.id LIMIT " . max(1, min(50, $n)));
    $st->execute();
    $read = 0;
    $t0 = microtime(true);
    foreach ($st->fetchAll() as $r) {
        resume_text_store((int) $r['id'], $r['resume_file']);
        $read++;
        if (microtime(true) - $t0 > 20) {
            break; // stay well inside the hosting time limit
        }
    }
    return ['read' => $read] + resume_text_status();
}

/** Short piece of resume text around the search words, for the list. */
function resume_snippet(string $text, string $q, int $width = 160): string
{
    $q = trim($q);
    if ($q === '' || $text === '') {
        return '';
    }
    $p = mb_stripos($text, $q);
    if ($p === false) {
        return '';
    }
    $start = max(0, $p - (int) ($width / 2));
    $s = mb_substr($text, $start, $width);
    $s = preg_replace('/\s+/u', ' ', $s);
    return ($start > 0 ? '…' : '') . trim($s) . ($start + $width < mb_strlen($text) ? '…' : '');
}
