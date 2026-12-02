<?php

namespace App\Services\Mail;

use DOMDocument;
use DOMElement;
use DOMXPath;

/** A parsed email body, with the bits the checks need: links, images, visible text, CSS. */
class HtmlDoc
{
    public readonly DOMXPath $xpath;

    public readonly string $css;

    public function __construct(public readonly string $html)
    {
        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?>'.($html !== '' ? $html : '<html></html>'), LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        $this->xpath = new DOMXPath($doc);

        // All CSS in one string: <style> blocks plus every style="" attribute.
        $css = [];
        foreach ($this->xpath->query('//style') ?: [] as $n) {
            $css[] = $n->textContent;
        }
        foreach ($this->xpath->query('//*[@style]') ?: [] as $n) {
            /** @var DOMElement $n */
            $css[] = $n->getAttribute('style');
        }
        $this->css = strtolower(implode("\n", $css));
    }

    /** @return list<array{href: string, text: string}> */
    public function links(): array
    {
        $out = [];
        foreach ($this->xpath->query('//a[@href]') ?: [] as $a) {
            /** @var DOMElement $a */
            $out[] = ['href' => trim($a->getAttribute('href')), 'text' => trim(preg_replace('/\s+/', ' ', $a->textContent) ?? '')];
        }

        return $out;
    }

    /** @return list<array{src: string, alt: ?string, width: ?string}> */
    public function images(): array
    {
        $out = [];
        foreach ($this->xpath->query('//img') ?: [] as $img) {
            /** @var DOMElement $img */
            $out[] = [
                'src' => trim($img->getAttribute('src')),
                'alt' => $img->hasAttribute('alt') ? $img->getAttribute('alt') : null,
                'width' => $img->getAttribute('width') ?: null,
            ];
        }

        return $out;
    }

    public function text(): string
    {
        $body = $this->xpath->query('//body')?->item(0);
        $clone = $body ? $body->cloneNode(true) : null;
        if (! $clone) {
            return '';
        }
        foreach ((new DOMXPath($clone->ownerDocument))->query('.//style|.//script', $clone) ?: [] as $n) {
            $n->parentNode?->removeChild($n);
        }

        return trim(preg_replace('/\s+/u', ' ', $clone->textContent) ?? '');
    }

    public function has(string $tag): bool
    {
        return ($this->xpath->query('//'.$tag)?->length ?? 0) > 0;
    }
}
