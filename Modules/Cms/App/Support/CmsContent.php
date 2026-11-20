<?php

declare(strict_types=1);

namespace Modules\Cms\App\Support;

use DOMElement;
use DOMNode;
use DOMText;
use League\CommonMark\CommonMarkConverter;
use Masterminds\HTML5;

final class CmsContent
{
    public const MAX_LENGTH = 250_000;

    private const ELEMENTS = [
        'a', 'b', 'blockquote', 'br', 'caption', 'code', 'dd', 'div', 'dl', 'dt',
        'em', 'figure', 'figcaption', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr',
        'i', 'img', 'li', 'ol', 'p', 'pre', 's', 'span', 'strong', 'sub', 'sup',
        'table', 'tbody', 'td', 'th', 'thead', 'tr', 'u', 'ul',
    ];

    private const OMIT_CONTENT = [
        'applet', 'embed', 'iframe', 'math', 'noscript', 'object', 'script',
        'style', 'svg', 'template', 'textarea',
    ];

    /**
     * @param  bool  $httpsImages  drop `<img>` whose absolute `src` is not https;
     *                             pass true on write paths (see {@see imageUrl()})
     */
    public function html(?string $value, bool $httpsImages = false): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }
        if (strlen($value) > self::MAX_LENGTH * 4 || ! mb_check_encoding($value, 'UTF-8')) {
            return '';
        }

        $fragment = (new HTML5(['disable_html_ns' => true]))->loadHTMLFragment($value);

        return $this->children($fragment, 0, $httpsImages);
    }

    public function markdown(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }
        if (strlen($value) > self::MAX_LENGTH * 4 || ! mb_check_encoding($value, 'UTF-8')) {
            return '';
        }

        $converter = new CommonMarkConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 32,
        ]);

        return $this->html($converter->convert($value)->getContent());
    }

    public function url(?string $value): ?string
    {
        if ($value === null || $value === '' || preg_match('/[\x00-\x20\x7f\\\\]/u', $value) !== 0) {
            return null;
        }

        if (str_starts_with($value, '/')) {
            $path = rawurldecode($value);

            return str_starts_with($path, '//') || preg_match('/[\x00-\x1f\x7f\\\\]/u', $path) !== 0
                ? null
                : $value;
        }

        $url = parse_url($value);
        if (! is_array($url)
            || ! in_array(strtolower($url['scheme'] ?? ''), ['https', 'http'], true)
            || empty($url['host'])
            || isset($url['user'])
            || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        return $value;
    }

    /**
     * {@see url()} for media: a storefront-relative path, or an absolute URL
     * that uses https. Plain http is mixed content on the storefront.
     */
    public function imageUrl(?string $value): ?string
    {
        $url = $this->url($value);
        if ($url === null || str_starts_with($url, '/')) {
            return $url;
        }

        return strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https' ? $url : null;
    }

    private function children(DOMNode $node, int $depth, bool $httpsImages = false): string
    {
        if ($depth >= 64) {
            return '';
        }

        $markup = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $markup .= $this->escape($child->data);
            } elseif ($child instanceof DOMElement) {
                $markup .= $this->element($child, $depth + 1, $httpsImages);
            }
        }

        return $markup;
    }

    private function element(DOMElement $node, int $depth, bool $httpsImages): string
    {
        $name = strtolower($node->tagName);
        if ($node->namespaceURI !== null || in_array($name, self::OMIT_CONTENT, true)) {
            return '';
        }
        if (! in_array($name, self::ELEMENTS, true)) {
            return $this->children($node, $depth, $httpsImages);
        }

        $attributes = [];
        $direction = $node->getAttribute('dir');
        if (in_array($direction, ['rtl', 'ltr', 'auto'], true)) {
            $attributes['dir'] = $direction;
        }
        $classes = array_filter(explode(' ', $node->getAttribute('class')), static fn (string $class): bool => in_array($class, ['ql-align-center', 'ql-align-right', 'ql-align-justify', 'ql-direction-rtl'], true));
        if ($classes !== []) {
            $attributes['class'] = implode(' ', array_unique($classes));
        }

        if ($name === 'a') {
            $href = $node->getAttribute('href');
            $attributes['href'] = $this->url($href) ?? $this->documentLink($href);
            if ($attributes['href'] !== null && $node->getAttribute('target') === '_blank') {
                $attributes['target'] = '_blank';
                $attributes['rel'] = 'noopener noreferrer';
            }
        }
        if ($name === 'img') {
            $source = $httpsImages
                ? $this->imageUrl($node->getAttribute('src'))
                : $this->url($node->getAttribute('src'));
            if ($source === null) {
                return '';
            }
            $attributes += ['src' => $source, 'alt' => $node->getAttribute('alt'), 'loading' => 'lazy', 'decoding' => 'async'];
            foreach (['width', 'height'] as $dimension) {
                $size = $node->getAttribute($dimension);
                if (ctype_digit($size) && (int) $size > 0 && (int) $size <= 8192) {
                    $attributes[$dimension] = $size;
                }
            }
        }

        $markup = '<'.$name;
        foreach (array_filter($attributes, static fn (?string $value): bool => $value !== null) as $key => $value) {
            $markup .= ' '.$key.'="'.$this->escape($value).'"';
        }
        $markup .= '>';

        return in_array($name, ['br', 'hr', 'img'], true)
            ? $markup
            : $markup.$this->children($node, $depth, $httpsImages).'</'.$name.'>';
    }

    private function documentLink(string $value): ?string
    {
        if (preg_match('/^#[a-z0-9_-]+$/iD', $value) === 1) {
            return $value;
        }

        return str_starts_with($value, 'mailto:') && filter_var(substr($value, 7), FILTER_VALIDATE_EMAIL)
            ? $value
            : null;
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}
