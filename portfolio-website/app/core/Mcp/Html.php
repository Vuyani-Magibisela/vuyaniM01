<?php
namespace App\Core\Mcp;

/**
 * Cleans HTML that Claude writes before it is stored. Post previews and project
 * pages print content as written, so anything that can run code is removed.
 * Keeps what the admin's Quill editor produces.
 */
final class Html {
    /** Removed together with everything inside them. */
    private const DROP = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea',
        'select', 'option', 'link', 'meta', 'base', 'svg', 'math', 'template', 'noscript', 'video', 'audio', 'source', 'track', 'canvas', 'title', 'head'];
    /** Allowed elements and the attributes each may keep, besides class. */
    private const ALLOW = ['p' => [], 'br' => [], 'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [], 'strong' => [], 'b' => [], 'em' => [],
        'i' => [], 'u' => [], 's' => [], 'sub' => [], 'sup' => [], 'span' => [], 'div' => [], 'blockquote' => [], 'pre' => [], 'code' => [], 'hr' => [],
        'ul' => [], 'ol' => [], 'li' => [], 'a' => ['href', 'title', 'target'], 'img' => ['src', 'alt', 'title', 'width', 'height'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'], 'figure' => [], 'figcaption' => []];

    /** @param bool $markdown keep text that is not HTML as written (blog posts render it with Parsedown in safe mode) */
    public static function clean(string $html, bool $markdown = false): string {
        $html = trim($html);
        if ($html === '') return '';
        // Same rule as BlogController::parseContent(): HTML starts with a tag. Anything else is text.
        if (!preg_match('/^<[a-z!]/i', $html)) {
            if ($markdown) {
                // The admin editor prints saved content as HTML, so Markdown must not carry tags.
                if (preg_match('/<\s*[a-z!\/?]/i', $html)) throw new \InvalidArgumentException('Markdown content cannot contain HTML tags. Write it all as Markdown, or all as HTML starting with a tag.', 422);
                return $html;
            }
            $paragraphs = preg_split('/\R{2,}/', $html);
            return implode('', array_map(fn($p) => '<p>' . nl2br(htmlspecialchars(trim($p), ENT_QUOTES, 'UTF-8'), false) . '</p>', $paragraphs));
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div id="mcp-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $document->getElementById('mcp-root');
        if (!$root) return '';
        self::walk($root);
        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) $out .= $document->saveHTML($child);
        return trim($out);
    }

    private static function walk(\DOMNode $parent): void {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof \DOMText) continue;
            if (!$node instanceof \DOMElement) { $parent->removeChild($node); continue; } // Comments and processing instructions.
            $tag = strtolower($node->tagName);
            if (in_array($tag, self::DROP, true)) { $parent->removeChild($node); continue; }
            self::walk($node);
            if (!isset(self::ALLOW[$tag])) {
                // Unknown element: keep its (already cleaned) content.
                while ($node->firstChild) $parent->insertBefore($node->firstChild, $node);
                $parent->removeChild($node);
                continue;
            }
            foreach (iterator_to_array($node->attributes) as $attribute) {
                $name = strtolower($attribute->name);
                $keep = $name === 'class' || in_array($name, self::ALLOW[$tag], true);
                if ($keep && in_array($name, ['href', 'src'], true)) $keep = self::safeUrl($attribute->value);
                if ($keep && $name === 'target') $keep = $attribute->value === '_blank';
                if (!$keep) $node->removeAttribute($attribute->name);
            }
            if ($tag === 'a' && $node->getAttribute('target') === '_blank') $node->setAttribute('rel', 'noopener noreferrer');
        }
    }

    /** http, https and mailto links, and addresses on this site. */
    private static function safeUrl(string $url): bool {
        $url = preg_replace('/[\x00-\x20\x7f]+/', '', $url);
        if ($url === '' || str_starts_with($url, '//')) return false;
        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $scheme)) return in_array(strtolower($scheme[1]), ['http', 'https', 'mailto'], true);
        return true;
    }
}
