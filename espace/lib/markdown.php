<?php
/* Mise en forme simple et sûre pour le blog et les fiches produits.
 *   ## Titre      ### Sous-titre      **gras**      *italique*
 *   - liste       1. liste numérotée  > citation     [texte](https://lien)
 *   Une ligne vide sépare les paragraphes. Tout le HTML saisi est échappé. */
declare(strict_types=1);

function md_inline(string $s): string
{
    $s = htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $s = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function ($m) {
        $href = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
        if (!preg_match('#^(https?://|/|mailto:|tel:)#i', $href)) {
            return $m[1];
        }
        $ext = preg_match('#^https?://#i', $href) && !str_contains($href, 'skbeautysalon.com');
        return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"' . ($ext ? ' target="_blank" rel="noopener"' : '') . '>' . $m[1] . '</a>';
    }, $s) ?? $s;
    $s = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $s) ?? $s;
    $s = preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/s', '<em>$1</em>', $s) ?? $s;
    return $s;
}

function render_markdown(string $text): string
{
    $text = str_replace(["\r\n", "\r"], "\n", trim($text));
    if ($text === '') {
        return '';
    }
    $out = [];
    foreach (preg_split('/\n{2,}/', $text) as $block) {
        $lines = explode("\n", trim($block));
        if (preg_match('/^(#{2,3})\s+(.+)$/', $lines[0], $m) && count($lines) === 1) {
            $tag = strlen($m[1]) === 2 ? 'h2' : 'h3';
            $out[] = "<$tag>" . md_inline($m[2]) . "</$tag>";
        } elseif (preg_match('/^[-*]\s+/', $lines[0])) {
            $items = array_map(fn($l) => '<li>' . md_inline(preg_replace('/^[-*]\s+/', '', $l) ?? $l) . '</li>', $lines);
            $out[] = '<ul>' . implode('', $items) . '</ul>';
        } elseif (preg_match('/^\d+[.)]\s+/', $lines[0])) {
            $items = array_map(fn($l) => '<li>' . md_inline(preg_replace('/^\d+[.)]\s+/', '', $l) ?? $l) . '</li>', $lines);
            $out[] = '<ol>' . implode('', $items) . '</ol>';
        } elseif (str_starts_with($lines[0], '>')) {
            $out[] = '<blockquote>' . implode('<br>', array_map(fn($l) => md_inline(ltrim(substr($l, 1))), $lines)) . '</blockquote>';
        } else {
            $out[] = '<p>' . implode('<br>', array_map('md_inline', $lines)) . '</p>';
        }
    }
    return implode("\n", $out);
}
