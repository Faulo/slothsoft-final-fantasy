<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use DOMDocument;
use DOMElement;
use DOMException;
use DOMNode;
use DOMXPath;
use RuntimeException;

/**
 * Checked element-only queries and element construction for the game-data XML contract.
 *
 * @internal
 */
final class XmlElements {
    /** @return list<DOMElement> */
    public static function query(DOMXPath $xpath, string $expression, ?DOMNode $context = null): array {
        $nodes = $xpath->query($expression, $context);
        if ($nodes === false) {
            throw new RuntimeException('Invalid game-data XPath: ' . $expression);
        }
        $elements = [];
        foreach ($nodes as $node) {
            if (! $node instanceof DOMElement) {
                throw new RuntimeException('Expected an element in game-data XPath: ' . $expression);
            }
            $elements[] = $node;
        }
        return $elements;
    }
    
    /**
     * Appends a child in its parent's namespace and with its parent's prefix.
     *
     * @param array<string, int|float|string> $attributes
     * @throws DOMException
     */
    public static function append(DOMElement $parent, string $name, array $attributes = []): DOMElement {
        $document = $parent->ownerDocument;
        assert($document instanceof DOMDocument);
        $prefix = $parent->prefix;
        $node = $document->createElementNS($parent->namespaceURI, $prefix === '' ? $name : "$prefix:$name");
        foreach ($attributes as $attribute => $value) {
            $node->setAttribute($attribute, (string) $value);
        }
        $parent->appendChild($node);
        return $node;
    }
}
