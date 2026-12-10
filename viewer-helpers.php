<?php
declare(strict_types=1);

/**
 * Pure-PHP ZIP central-directory reader (works even when ext-zip is disabled).
 * Extracts entries whose names match any prefix/exact name in $wantedPrefixes.
 */
function zip_extract_entries(string $filePath, array $wantedPrefixes): array
{
    if (!is_file($filePath) || filesize($filePath) > 30 * 1024 * 1024) {
        return [];
    }

    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return [];
        }
        $out = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string)$zip->getNameIndex($i);
            foreach ($wantedPrefixes as $prefix) {
                if (strpos($name, $prefix) === 0) {
                    $content = $zip->getFromIndex($i);
                    if (is_string($content) && strlen($content) <= 5 * 1024 * 1024) {
                        $out[$name] = $content;
                    }
                    break;
                }
            }
        }
        $zip->close();
        return $out;
    }

    $data = @file_get_contents($filePath);
    if (!is_string($data) || strlen($data) < 22) {
        return [];
    }

    $eocdPos = strrpos($data, "\x50\x4b\x05\x06");
    if ($eocdPos === false || $eocdPos + 22 > strlen($data)) {
        return [];
    }

    $eocd = unpack('vtotalEntries/VcdSize/VcdOffset', substr($data, $eocdPos + 10, 10));
    if (!$eocd) {
        return [];
    }

    $offset = (int)$eocd['cdOffset'];
    $cdEnd = $offset + (int)$eocd['cdSize'];
    $len = strlen($data);
    $out = [];

    while ($offset + 46 <= $cdEnd && $offset + 46 <= $len) {
        if (substr($data, $offset, 4) !== "\x50\x4b\x01\x02") {
            break;
        }
        $hdr = unpack(
            'vmethod/vmodTime/vmodDate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdisk/vintAttr/VextAttr/VlocalOffset',
            substr($data, $offset + 10, 36)
        );
        if (!$hdr) {
            break;
        }
        $namePos = $offset + 46;
        $nameLen = (int)$hdr['nameLen'];
        $nextOffset = $namePos + $nameLen + (int)$hdr['extraLen'] + (int)$hdr['commentLen'];
        if ($namePos + $nameLen > $len) {
            break;
        }

        $name = ltrim(str_replace('\\', '/', substr($data, $namePos, $nameLen)), './');
        $matched = false;
        foreach ($wantedPrefixes as $prefix) {
            if (strpos($name, $prefix) === 0) {
                $matched = true;
                break;
            }
        }

        if ($matched && (int)$hdr['uncompSize'] <= 5 * 1024 * 1024) {
            $localOffset = (int)$hdr['localOffset'];
            if ($localOffset + 30 <= $len && substr($data, $localOffset, 4) === "\x50\x4b\x03\x04") {
                $lh = unpack('vnameLen/vextraLen', substr($data, $localOffset + 26, 4));
                $dataStart = $localOffset + 30 + (int)$lh['nameLen'] + (int)$lh['extraLen'];
                $compSize = (int)$hdr['compSize'];
                if ($dataStart + $compSize <= $len) {
                    $raw = substr($data, $dataStart, $compSize);
                    $method = (int)$hdr['method'];
                    if ($method === 0) {
                        $out[$name] = $raw;
                    } elseif ($method === 8 && function_exists('gzinflate')) {
                        $inflated = @gzinflate($raw);
                        if (is_string($inflated)) {
                            $out[$name] = $inflated;
                        }
                    }
                }
            }
        }

        $offset = $nextOffset;
    }

    return $out;
}

function load_xml_safe(string $xml): ?DOMDocument
{
    if ($xml === '') {
        return null;
    }
    $dom = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    return $ok ? $dom : null;
}

function render_docx_runs(DOMXPath $xp, DOMNode $pNode): string
{
    $html = '';
    $runs = $xp->query('.//w:r', $pNode);
    if (!$runs) {
        return '';
    }

    foreach ($runs as $r) {
        $text = '';
        $tNodes = $xp->query('.//w:t | .//w:tab | .//w:br', $r);
        if ($tNodes) {
            foreach ($tNodes as $tn) {
                if ($tn->localName === 'tab') {
                    $text .= '    ';
                } elseif ($tn->localName === 'br') {
                    $text .= "\n";
                } else {
                    $text .= $tn->nodeValue;
                }
            }
        }
        if ($text === '') {
            continue;
        }
        $escaped = nl2br(e($text));
        $isBold = $xp->query('./w:rPr/w:b[not(@w:val="0") and not(@w:val="false")]', $r)->length > 0;
        $isItalic = $xp->query('./w:rPr/w:i[not(@w:val="0") and not(@w:val="false")]', $r)->length > 0;
        $isUnderline = $xp->query('./w:rPr/w:u[@w:val!="none"]', $r)->length > 0;

        if ($isBold) {
            $escaped = '<strong>' . $escaped . '</strong>';
        }
        if ($isItalic) {
            $escaped = '<em>' . $escaped . '</em>';
        }
        if ($isUnderline) {
            $escaped = '<u>' . $escaped . '</u>';
        }
        $html .= $escaped;
    }

    return $html;
}

function render_docx_html(string $filePath): string
{
    $entries = zip_extract_entries($filePath, ['word/document.xml']);
    if (empty($entries['word/document.xml'])) {
        return '';
    }

    $dom = load_xml_safe($entries['word/document.xml']);
    if (!$dom) {
        return '';
    }

    $xp = new DOMXPath($dom);
    $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

    $body = $xp->query('/w:document/w:body')->item(0);
    if (!$body) {
        return '';
    }

    $out = '';
    $inList = false;

    foreach ($body->childNodes as $node) {
        if ($node->localName === 'p') {
            $content = trim(render_docx_runs($xp, $node));
            $isList = $xp->query('./w:pPr/w:numPr', $node)->length > 0;
            $styleNode = $xp->query('./w:pPr/w:pStyle/@w:val', $node)->item(0);
            $style = $styleNode ? (string)$styleNode->nodeValue : '';

            if ($isList && $content !== '') {
                if (!$inList) {
                    $out .= '<ul>';
                    $inList = true;
                }
                $out .= '<li>' . $content . '</li>';
                continue;
            }

            if ($inList) {
                $out .= '</ul>';
                $inList = false;
            }

            if ($content === '') {
                continue;
            }

            if (stripos($style, 'Title') !== false || strcasecmp($style, 'Heading1') === 0) {
                $out .= '<h1>' . $content . '</h1>';
            } elseif (strcasecmp($style, 'Heading2') === 0 || stripos($style, 'Subtitle') !== false) {
                $out .= '<h2>' . $content . '</h2>';
            } elseif (stripos($style, 'Heading') !== false) {
                $out .= '<h3>' . $content . '</h3>';
            } else {
                $out .= '<p>' . $content . '</p>';
            }
        } elseif ($node->localName === 'tbl') {
            if ($inList) {
                $out .= '</ul>';
                $inList = false;
            }
            $out .= '<div class="table-wrap"><table class="gdoc-table">';
            $rows = $xp->query('./w:tr', $node);
            if ($rows) {
                foreach ($rows as $rowIdx => $tr) {
                    $out .= '<tr>';
                    $cells = $xp->query('./w:tc', $tr);
                    if ($cells) {
                        foreach ($cells as $tc) {
                            $cellHtml = [];
                            $ps = $xp->query('./w:p', $tc);
                            if ($ps) {
                                foreach ($ps as $p) {
                                    $t = trim(render_docx_runs($xp, $p));
                                    if ($t !== '') {
                                        $cellHtml[] = $t;
                                    }
                                }
                            }
                            $tag = $rowIdx === 0 ? 'th' : 'td';
                            $out .= "<{$tag}>" . implode('<br>', $cellHtml) . "</{$tag}>";
                        }
                    }
                    $out .= '</tr>';
                }
            }
            $out .= '</table></div>';
        }
    }

    if ($inList) {
        $out .= '</ul>';
    }

    return $out;
}

function render_pptx_slides(string $filePath): array
{
    $entries = zip_extract_entries($filePath, ['ppt/slides/slide']);
    $slides = [];

    foreach ($entries as $name => $xml) {
        if (!preg_match('#^ppt/slides/slide(\d+)\.xml$#', $name, $m)) {
            continue;
        }
        $num = (int)$m[1];
        $dom = load_xml_safe($xml);
        if (!$dom) {
            continue;
        }

        $xp = new DOMXPath($dom);
        $xp->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
        $xp->registerNamespace('p', 'http://schemas.openxmlformats.org/presentationml/2006/main');

        $title = '';
        $lines = [];
        $shapes = $xp->query('//p:sp');
        if ($shapes) {
            foreach ($shapes as $sp) {
                $phNode = $xp->query('.//p:ph/@type', $sp)->item(0);
                $phType = $phNode ? (string)$phNode->nodeValue : '';
                $isTitle = ($phType === 'title' || $phType === 'ctrTitle');

                $paras = $xp->query('.//a:p', $sp);
                if (!$paras) {
                    continue;
                }
                foreach ($paras as $p) {
                    $txt = '';
                    $ts = $xp->query('.//a:t', $p);
                    if ($ts) {
                        foreach ($ts as $t) {
                            $txt .= $t->nodeValue;
                        }
                    }
                    $txt = trim($txt);
                    if ($txt === '') {
                        continue;
                    }
                    if ($isTitle && $title === '') {
                        $title = $txt;
                    } else {
                        $lines[] = $txt;
                    }
                }
            }
        }

        if ($title === '' && $lines) {
            $title = array_shift($lines);
        }

        $slides[$num] = [
            'number' => $num,
            'title' => $title !== '' ? $title : 'Slide ' . $num,
            'lines' => $lines,
        ];
    }

    ksort($slides);
    return array_values($slides);
}

function extract_pdf_text_basic(string $filePath, int $maxChars = 18000): string
{
    $raw = @file_get_contents($filePath, false, null, 0, 12 * 1024 * 1024);
    if (!is_string($raw) || $raw === '') {
        return '';
    }

    $chunks = [];
    if (preg_match_all('/stream\s*\r?\n(.*?)\r?\n?endstream/s', $raw, $streams)) {
        foreach ($streams[1] as $streamData) {
            $decoded = $streamData;
            if (function_exists('gzuncompress')) {
                $try = @gzuncompress($streamData);
                if (is_string($try)) {
                    $decoded = $try;
                } elseif (function_exists('gzinflate')) {
                    $try2 = @gzinflate($streamData);
                    if (is_string($try2)) {
                        $decoded = $try2;
                    }
                }
            }
            if (strpos($decoded, 'BT') === false && strpos($decoded, 'Tj') === false && strpos($decoded, 'TJ') === false) {
                continue;
            }
            if (preg_match_all('/\(([^()]*)\)\s*Tj/s', $decoded, $tj)) {
                foreach ($tj[1] as $txt) {
                    $chunks[] = $txt;
                }
            }
            if (preg_match_all('/\[(.*?)\]\s*TJ/s', $decoded, $tjArr)) {
                foreach ($tjArr[1] as $arrBody) {
                    if (preg_match_all('/\(([^()]*)\)/s', $arrBody, $inner)) {
                        $chunks[] = implode('', $inner[1]);
                    }
                }
            }
            if (strlen(implode(' ', $chunks)) >= $maxChars) {
                break;
            }
        }
    }

    $text = preg_replace('/\\\\([()\\\\])/', '$1', implode(' ', $chunks));
    $text = preg_replace('/[^\P{C}\n\t]+/u', ' ', (string)$text);
    $text = trim((string)preg_replace('/\s+/', ' ', (string)$text));
    return substr($text, 0, $maxChars);
}

function extract_note_text(array $note, string $filePath, int $maxChars = 18000): string
{
    $ext = strtoupper((string)($note['file_type'] ?? ''));
    $body = '';

    if (is_file($filePath)) {
        if ($ext === 'TXT') {
            $body = (string)@file_get_contents($filePath, false, null, 0, $maxChars);
        } elseif ($ext === 'DOCX') {
            $html = render_docx_html($filePath);
            $body = html_entity_decode(strip_tags(str_replace(['</p>', '</h1>', '</h2>', '</h3>', '</li>', '</tr>'], "\n", $html)), ENT_QUOTES, 'UTF-8');
        } elseif ($ext === 'PPTX') {
            $slides = render_pptx_slides($filePath);
            $parts = [];
            foreach ($slides as $sl) {
                $parts[] = $sl['title'] . "\n" . implode("\n", $sl['lines']);
            }
            $body = implode("\n\n", $parts);
        } elseif ($ext === 'PDF') {
            $body = extract_pdf_text_basic($filePath, $maxChars);
        }
    }

    $header = "Title: " . ($note['title'] ?? '') . "\n"
        . "Subject: " . ($note['subject'] ?? '') . "\n"
        . (!empty($note['topic']) ? "Topic: " . $note['topic'] . "\n" : '')
        . (!empty($note['description']) ? "Description: " . $note['description'] . "\n" : '');

    $full = trim($header . "\n" . trim($body));
    return substr($full, 0, $maxChars);
}
