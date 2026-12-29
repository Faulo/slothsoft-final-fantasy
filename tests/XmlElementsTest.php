<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy;

use DOMDocument;
use DOMException;
use PHPUnit\Framework\TestCase;

final class XmlElementsTest extends TestCase {
    /** @throws DOMException */
    public function testAppendUsesTheParentNamespaceAndPrefix(): void {
        $document = new DOMDocument();
        $root = $document->createElementNS('urn:test', 't:root');
        $document->appendChild($root);
        $child = XmlElements::append($root, 'child', ['id' => 3, 'ratio' => 0.5, 'name' => 'Potion']);
        self::assertSame('<t:root xmlns:t="urn:test"><t:child id="3" ratio="0.5" name="Potion"/></t:root>', $document->saveXML($root));
        self::assertSame('urn:test', $child->namespaceURI);
        
        $plain = $document->createElement('plain');
        $document->documentElement?->appendChild($plain);
        self::assertSame('<plain><item/></plain>', $document->saveXML(XmlElements::append($plain, 'item')->parentNode));
    }
}
