<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use HTMLPurifier;
use HTMLPurifier_Config;

class HtmlSanitizer
{
    /** @var list<string> */
    private const ALLOWED_TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 'ul', 'ol', 'li', 'h3', 'h4'];

    /** @var list<string> */
    private const DROP_WITH_CONTENT_TAGS = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'noscript', 'template'];

    private ?HTMLPurifier $purifier = null;

    public function __construct()
    {
        if (class_exists(HTMLPurifier_Config::class) && class_exists(HTMLPurifier::class)) {
            $config = HTMLPurifier_Config::createDefault();
            $config->set('Cache.DefinitionImpl', null);
            $config->set('HTML.AllowedElements', self::ALLOWED_TAGS);
            $config->set('HTML.AllowedAttributes', []);
            $config->set('AutoFormat.RemoveEmpty', true);

            $this->purifier = new HTMLPurifier($config);
        }
    }

    public function sanitize(string $html): string
    {
        if ($this->purifier !== null) {
            return trim($this->purifier->purify($html));
        }

        return $this->sanitizeWithDomAllowlist($html);
    }

    public function toPlainText(string $html): string
    {
        $withSpaces = preg_replace('/<\/?(p|br|li|h3|h4|ul|ol)\b[^>]*>/i', ' ', $html) ?? $html;
        $stripped = strip_tags($withSpaces);
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = preg_replace('/\s+/u', ' ', $decoded) ?? $decoded;

        return trim($collapsed);
    }

    /**
     * Strict zero-dependency DOM allowlist sanitizer for production (--no-dev) environments.
     * Drops dangerous tags with their subtrees, strips every HTML attribute, and retains only
     * the exact allowlisted formatting elements.
     */
    private function sanitizeWithDomAllowlist(string $html): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return '';
        }

        // Remove dangerous tags and their inner payloads before parsing
        $cleaned = preg_replace('/<('.implode('|', self::DROP_WITH_CONTENT_TAGS).')\b[^>]*>.*?<\/\1>/is', '', $trimmed) ?? $trimmed;

        $dom = new DOMDocument('1.0', 'UTF-8');
        $prevUseErrors = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="__mitlance_root">'.$cleaned.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        $root = $dom->getElementById('__mitlance_root');
        if (! $root instanceof DOMElement) {
            return trim(strip_tags($cleaned, '<p><br><strong><b><em><i><u><ul><ol><li><h3><h4>'));
        }

        $this->cleanNodeChildren($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return trim($output);
    }

    private function cleanNodeChildren(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($child);

                continue;
            }

            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                if (in_array($tag, self::DROP_WITH_CONTENT_TAGS, true)) {
                    $parent->removeChild($child);

                    continue;
                }

                // First clean nested descendants
                $this->cleanNodeChildren($child);

                if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                    // Unwrap disallowed tag while keeping safe cleaned child text/nodes
                    while ($child->firstChild !== null) {
                        $parent->insertBefore($child->firstChild, $child);
                    }
                    $parent->removeChild($child);

                    continue;
                }

                // Strip ALL attributes (zero onclick, style, href, javascript:, etc.)
                while ($child->attributes->length > 0) {
                    $attr = $child->attributes->item(0);
                    if ($attr !== null) {
                        $child->removeAttributeNode($attr);
                    }
                }

                // Remove empty non-br formatting nodes
                if ($tag !== 'br' && trim($child->textContent) === '' && $child->getElementsByTagName('br')->length === 0) {
                    $parent->removeChild($child);
                }
            }
        }
    }
}
