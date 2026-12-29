<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use DOMDocument;
use DOMXPath;
use RuntimeException;
use Slothsoft\Core\DOMHelper;
use Slothsoft\FinalFantasy\XmlElements;
use XSLTProcessor;

/** @internal */
final readonly class Catalog implements EquipmentCatalog {
    public function __construct(private DOMDocument $document) {
    }
    
    public static function fromDataset(DOMDocument $dataset, string $romHash = GameData::US_PRG_SHA256): self {
        // The manifest reads and bounds the names. Decode the game's glyphs for the catalog.
        $input = clone $dataset;
        $xpath = new DOMXPath($input);
        $xpath->registerNamespace('sse', DOMHelper::NS_SAVEGAME_EDITOR);
        foreach (XmlElements::query($xpath, '//sse:string[@name="text"]') as $node) {
            $bytes = mb_convert_encoding($node->getAttribute('value'), 'ISO-8859-1', 'UTF-8');
            $node->setAttribute('value', TextCodec::decode($bytes));
            $node->appendChild(TextCodec::createLabel($input, $bytes));
        }
        $stylesheet = new DOMDocument();
        if (! $stylesheet->load(dirname(__DIR__, 2) . '/assets/i/xsl/data.xsl')) {
            throw new RuntimeException('Could not load the game data transformation.');
        }
        $processor = new XSLTProcessor();
        $processor->importStylesheet($stylesheet);
        $processor->setParameter('', 'rom-sha256', $romHash);
        $document = $processor->transformToDoc($input);
        if (! $document instanceof DOMDocument) {
            throw new RuntimeException('Could not transform the game data.');
        }
        SpellEffects::appendTo($document);
        ItemSources::appendTo($document, $dataset);
        return new self($document);
    }
    
    public function toDocument(): DOMDocument {
        return clone $this->document;
    }
    
    /** @return array<int, string> */
    public function getClasses(): array {
        return array_map(static fn(array $record): string => (string) $record['name'], $this->records('classes'));
    }
    
    /** @return array<int, array<string, mixed>> */
    public function getWeapons(): array {
        return $this->records('weapons');
    }
    
    /** @return array<int, array<string, mixed>> */
    public function getArmor(): array {
        return $this->records('armor');
    }
    
    /** @return array<int, array<string, mixed>> */
    public function getSpells(): array {
        return $this->records('spells');
    }
    
    /** @return array<int, array<string, mixed>> */
    private function records(string $group): array {
        $xpath = new DOMXPath($this->document);
        $xpath->registerNamespace('sf1', GameData::XML_NAMESPACE);
        $records = [];
        foreach (XmlElements::query($xpath, '/sf1:final-fantasy/sf1:' . $group . '/*') as $node) {
            $record = [];
            foreach ($node->attributes as $attribute) {
                $key = preg_replace_callback('/-([a-z])/', static fn(array $match): string => strtoupper($match[1]), $attribute->name);
                $record[$key] = in_array($key, ['name', 'school'], true) ? $attribute->value : (int) $attribute->value;
            }
            $record['classes'] = [];
            if ($group === 'spells') {
                $record['effectDescription'] = [];
                foreach (XmlElements::query($xpath, 'sf1:effect-description/sf1:line', $node) as $line) {
                    $record['effectDescription'][] = $line->textContent;
                }
            }
            foreach (XmlElements::query($xpath, 'sf1:class-ref', $node) as $class) {
                $record['classes'][] = (int) $class->getAttribute('id');
            }
            $records[(int) $node->getAttribute('id')] = $record;
        }
        return $records;
    }
}
