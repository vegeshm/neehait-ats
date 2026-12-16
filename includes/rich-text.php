<?php
/**
 * Rich text (v1.9.11): formatted HTML from the TinyMCE editor (Job Description, Roles and
 * Responsibilities, skills, instructions, profile summary, interview feedback).
 *
 *  - rich_clean()     cleans what the browser sends before it is saved (allowlist sanitizer).
 *  - rich_to_text()   plain text for emails, CSV export, skill matching and change checks.
 *  - rich_is_html()   true for editor HTML; older values are plain text and are shown as before.
 *
 * Only the tags and attributes below survive. Scripts, styles, event handlers, iframes, forms,
 * images, Word/Office markup (o:p, mso classes, conditional comments) and javascript: links are removed.
 */
defined('APP_ROOT') or exit;

const RICH_TAGS = [
    'p' => [], 'br' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
    'strong' => [], 'em' => [], 'u' => [], 's' => [], 'sub' => [], 'sup' => [], 'span' => [], 'div' => [],
    'ul' => [], 'ol' => ['start', 'type', 'reversed'], 'li' => [], 'blockquote' => [], 'hr' => [], 'pre' => [], 'code' => [],
    'a' => ['href', 'title'],
    'table' => ['border', 'cellpadding', 'cellspacing'], 'caption' => [], 'colgroup' => ['span'], 'col' => ['span'],
    'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [], 'th' => ['colspan', 'rowspan', 'scope'], 'td' => ['colspan', 'rowspan'],
];
/** Tags renamed on the way in (b -> strong, h1 -> h2 so a pasted title does not outshout the page). */
const RICH_RENAME = ['b' => 'strong', 'i' => 'em', 'strike' => 's', 'del' => 's', 'ins' => 'u', 'h1' => 'h2', 'font' => 'span', 'center' => 'p', 'dl' => 'div', 'dt' => 'p', 'dd' => 'p', 'section' => 'div', 'article' => 'div', 'header' => 'div', 'footer' => 'div', 'main' => 'div', 'aside' => 'div', 'nav' => 'div', 'figure' => 'div', 'figcaption' => 'p', 'address' => 'p', 'small' => 'span', 'big' => 'span', 'mark' => 'span', 'label' => 'span', 'tt' => 'code', 'kbd' => 'code', 'samp' => 'code', 'var' => 'em', 'cite' => 'em', 'abbr' => 'span', 'q' => 'span'];
/** Removed together with everything inside them. */
const RICH_DROP = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template', 'svg', 'math',
    'form', 'input', 'button', 'select', 'option', 'textarea', 'img', 'video', 'audio', 'source', 'track', 'canvas', 'picture',
    'head', 'title', 'meta', 'link', 'base', 'xml', 'map', 'area'];
/** CSS properties kept in style="" (value checked by rich_css_value()). */
const RICH_CSS = ['text-align', 'padding-left', 'margin-left', 'text-decoration', 'list-style-type', 'width', 'border-collapse', 'vertical-align', 'font-weight', 'font-style'];

/** True when the value is editor HTML (anything else is treated as plain text). */
function rich_is_html(?string $s): bool
{
    return $s !== null && $s !== '' && (bool) preg_match('~<\s*/?\s*(p|br|ul|ol|li|h[1-6]|table|tr|td|th|div|strong|b|em|i|u|span|blockquote|hr|a|pre)\b[^>]*>~i', $s);
}

/**
 * Cleans HTML from the editor. Returns '' when nothing readable is left (e.g. "<p><br></p>").
 * Plain text (CSV import, old clients) is returned unchanged apart from trimming.
 */
function rich_clean(?string $s, int $max = 0): string
{
    $s = trim(str_replace("\0", '', (string) $s));
    if ($s === '') {
        return '';
    }
    if (!rich_is_html($s)) {
        return $max ? mb_substr($s, 0, $max) : $s;
    }
    $html = rich_sanitize($s);
    return rich_to_text($html) === '' && !preg_match('~<(table|hr)\b~i', $html) ? '' : $html;
}

function rich_sanitize(string $html): string
{
    // Word / Outlook leftovers that DOMDocument would otherwise keep as text
    $html = preg_replace('~<!--\[if.*?<!\[endif\]-->~is', '', $html);
    $html = preg_replace('~<!--.*?-->~s', '', $html);
    $html = preg_replace('~</?(o|w|v|m|st1):[^>]*>~i', '', $html);
    if (!class_exists('DOMDocument')) {
        // Fallback without the PHP dom extension: keep the text only (always safe)
        return nl2br(e(rich_to_text($html)), false);
    }
    $doc = new DOMDocument('1.0', 'UTF-8');
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"?><html><body><div id="rich-root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $root = $doc->getElementById('rich-root');
    if (!$root) {
        return nl2br(e(rich_to_text($html)), false);
    }
    rich_clean_node($root, $doc);
    $out = '';
    foreach (iterator_to_array($root->childNodes) as $child) {
        $out .= $doc->saveHTML($child);
    }
    // Tidy: at most two empty paragraphs in a row
    $out = preg_replace('~(<p>(?:&nbsp;|\xC2\xA0|\s|<br>)*</p>\s*){3,}~u', '<p>&nbsp;</p>', $out);
    return trim($out);
}

function rich_clean_node(DOMNode $node, DOMDocument $doc): void
{
    foreach (iterator_to_array($node->childNodes) as $child) {
        if ($child instanceof DOMText) {
            continue;
        }
        if (!$child instanceof DOMElement) {
            $node->removeChild($child); // comments, processing instructions, CDATA
            continue;
        }
        $tag = strtolower($child->localName ?? $child->nodeName);
        if (in_array($tag, RICH_DROP, true)) {
            $node->removeChild($child);
            continue;
        }
        if (isset(RICH_RENAME[$tag])) {
            $new = $doc->createElement(RICH_RENAME[$tag]);
            foreach (iterator_to_array($child->attributes) as $a) {
                $new->setAttribute($a->nodeName, $a->nodeValue);
            }
            while ($child->firstChild) {
                $new->appendChild($child->firstChild);
            }
            $node->replaceChild($new, $child);
            $child = $new;
            $tag = RICH_RENAME[$tag];
        }
        if (!isset(RICH_TAGS[$tag])) {
            // Unknown tag: keep its content, drop the tag itself
            rich_clean_node($child, $doc);
            while ($child->firstChild) {
                $node->insertBefore($child->firstChild, $child);
            }
            $node->removeChild($child);
            continue;
        }
        // Attributes: only the allowed ones, plus a filtered style=""
        foreach (iterator_to_array($child->attributes) as $a) {
            $name = strtolower($a->nodeName);
            if ($name === 'style') {
                $css = rich_css($a->nodeValue);
                $child->removeAttribute($a->nodeName);
                if ($css !== '') {
                    $child->setAttribute('style', $css);
                }
                continue;
            }
            if (!in_array($name, RICH_TAGS[$tag], true)) {
                $child->removeAttribute($a->nodeName);
                continue;
            }
            $v = trim($a->nodeValue);
            if ($name === 'href') {
                if (!preg_match('~^(https?://|mailto:|tel:)~i', $v)) {
                    $child->removeAttribute('href');
                }
            } elseif (in_array($name, ['colspan', 'rowspan', 'span', 'start', 'border', 'cellpadding', 'cellspacing'], true)) {
                $child->setAttribute($name, (string) max(0, min(1000, (int) $v)));
            } elseif ($name === 'type' && !preg_match('~^[1aAiI]$~', $v)) {
                $child->removeAttribute('type');
            } elseif ($name === 'scope' && !in_array(strtolower($v), ['row', 'col', 'rowgroup', 'colgroup'], true)) {
                $child->removeAttribute('scope');
            } elseif ($name === 'reversed') {
                $child->setAttribute('reversed', 'reversed');
            }
        }
        if ($tag === 'a') {
            if ($child->hasAttribute('href')) {
                $child->setAttribute('target', '_blank');
                $child->setAttribute('rel', 'noopener noreferrer');
            }
        }
        rich_clean_node($child, $doc);
        if ($tag === 'span' && !$child->hasAttributes()) {
            // A span without style does nothing: keep its content only
            while ($child->firstChild) {
                $node->insertBefore($child->firstChild, $child);
            }
            $node->removeChild($child);
        }
    }
}

/** Keeps the allowed CSS properties with simple values (no url(), expression(), etc.). */
function rich_css(string $style): string
{
    $keep = [];
    foreach (explode(';', $style) as $decl) {
        if (!str_contains($decl, ':')) {
            continue;
        }
        [$prop, $val] = array_map('trim', explode(':', $decl, 2));
        $prop = strtolower($prop);
        $val = preg_replace('~\s*!important$~i', '', $val);
        if (!in_array($prop, RICH_CSS, true) || !rich_css_value($prop, $val)) {
            continue;
        }
        $keep[$prop] = $prop . ': ' . strtolower($val);
    }
    return implode('; ', $keep);
}

function rich_css_value(string $prop, string $val): bool
{
    $val = strtolower(trim($val));
    return match ($prop) {
        'text-align'      => in_array($val, ['left', 'right', 'center', 'justify'], true),
        'padding-left', 'margin-left' => (bool) preg_match('~^\d{1,3}(\.\d+)?(px|pt|em|rem|%)$~', $val) && (float) $val <= 400,
        'width'           => (bool) preg_match('~^\d{1,4}(\.\d+)?(px|pt|em|%)$~', $val),
        'text-decoration' => in_array($val, ['underline', 'line-through', 'none'], true),
        'list-style-type' => in_array($val, ['disc', 'circle', 'square', 'decimal', 'lower-alpha', 'upper-alpha', 'lower-roman', 'upper-roman', 'lower-greek', 'none'], true),
        'border-collapse' => in_array($val, ['collapse', 'separate'], true),
        'vertical-align'  => in_array($val, ['top', 'middle', 'bottom', 'baseline'], true),
        'font-weight'     => in_array($val, ['bold', 'normal', '700', '600', '400'], true),
        'font-style'      => in_array($val, ['italic', 'normal'], true),
        default           => false,
    };
}

/**
 * Plain text version: bullets as "• ", numbered items as "1. ", table cells separated by " | ".
 * Plain text input comes back unchanged.
 */
function rich_to_text(?string $s): string
{
    $s = (string) $s;
    if (!rich_is_html($s)) {
        return trim($s);
    }
    if (class_exists('DOMDocument')) {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"?><html><body><div id="rich-root">' . $s . '</div></body></html>', LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('rich-root');
        if ($root) {
            $t = rich_text_node($root, 0);
            $t = str_replace("\xC2\xA0", ' ', $t);
            $t = preg_replace('~[ \t]+\n~u', "\n", $t);
            $t = preg_replace('~\n[ \t]+(?=[^ \t•\d])~u', "\n", $t);
            $t = preg_replace('~\n{3,}~', "\n\n", $t);
            $t = preg_replace('~\n\n(?=[ \t]*(• |\d+\. ))~u', "\n", $t);
            return trim($t);
        }
    }
    // Without the dom extension: a simple tag strip with line breaks
    $s = preg_replace('~<li\b[^>]*>~i', "\n• ", $s);
    $s = preg_replace('~</(td|th)>~i', ' | ', $s);
    $s = preg_replace('~<br\s*/?>|</?(p|div|h[1-6]|ul|ol|li|tr|table|blockquote|pre|hr)\b[^>]*>~i', "\n", $s);
    $s = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('~\n{3,}~', "\n\n", preg_replace('~[ \t]+~u', ' ', $s)));
}

/** Text of one node: lists as "• " / "1. " lines (indented when nested), tables as "a | b" rows. */
function rich_text_node(DOMNode $node, int $depth): string
{
    $out = '';
    foreach ($node->childNodes as $n) {
        if ($n instanceof DOMText) {
            $out .= preg_replace('~\s+~u', ' ', $n->nodeValue);
            continue;
        }
        if (!$n instanceof DOMElement) {
            continue;
        }
        $t = strtolower($n->nodeName);
        if ($t === 'br') {
            $out .= "\n";
        } elseif ($t === 'ul' || $t === 'ol') {
            $k = $t === 'ol' ? max(1, (int) $n->getAttribute('start') ?: 1) : 0;
            $lines = [];
            foreach ($n->childNodes as $li) {
                if ($li instanceof DOMElement) {
                    $lines[] = str_repeat('   ', $depth) . ($t === 'ol' ? ($k++) . '. ' : '• ') . preg_replace('~\n{2,}~', "\n", trim(rich_text_node($li, $depth + 1)));
                }
            }
            $out .= "\n" . implode("\n", $lines) . "\n";
        } elseif ($t === 'table') {
            $rows = [];
            foreach ($n->getElementsByTagName('tr') as $tr) {
                $cells = [];
                foreach ($tr->childNodes as $td) {
                    if ($td instanceof DOMElement) {
                        $cells[] = trim(preg_replace('~\s+~u', ' ', rich_text_node($td, $depth)));
                    }
                }
                $rows[] = implode(' | ', $cells);
            }
            $out .= "\n" . implode("\n", $rows) . "\n";
        } elseif (preg_match('~^(p|div|h[1-6]|blockquote|pre|hr|caption)$~', $t)) {
            $out .= "\n" . rich_text_node($n, $depth) . "\n";
        } else {
            $out .= rich_text_node($n, $depth);
        }
    }
    return $out;
}

/**
 * Comparison key: the words only, without bullets, numbering, line breaks or spacing. Used so that
 * opening an old plain-text field in the editor and saving it unchanged is not reported as a change.
 */
function rich_compare_key(?string $s): string
{
    $t = rich_to_text($s);
    $t = preg_replace('~^\s*(?:[•\-*–·▪●◦o]|\d{1,2}[.)])\s+~mu', '', $t);
    return preg_replace('~\s+~u', '', $t);
}

/** Server-side display: sanitized HTML, or escaped plain text with its line breaks. */
function rich_html(?string $s): string
{
    $s = (string) $s;
    return rich_is_html($s) ? rich_sanitize($s) : nl2br(e(trim($s)), false);
}

/** v1.9.11: true when migration 016 (extra requirement fields, candidate profile summary) is imported. */
function rich_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            db()->query('SELECT r.responsibilities, r.candidate_requirements, r.client_instructions, c.profile_summary FROM requirements r, candidates c LIMIT 1');
            $ok = true;
        } catch (PDOException $e) {
            $ok = false;
        }
    }
    return $ok;
}
