<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\I;

use DOMDocument;
use DOMElement;
use DOMException;
use DOMXPath;
use Slothsoft\FinalFantasy\XmlElements;

/**
 * Interprets the original US spell routines; all balance values come from the manifest.
 *
 * @internal
 */
final class SpellEffects {
    private const AILMENTS = [1 => 'Death', 2 => 'Stone', 4 => 'Poison', 8 => 'Blindness', 16 => 'Paralysis', 32 => 'Sleep', 64 => 'Silence', 128 => 'Confusion'];
    private const ELEMENTS = [1 => 'Status', 2 => 'Poison, Stone', 4 => 'Time', 8 => 'Death', 16 => 'Fire', 32 => 'Ice', 64 => 'Lightning', 128 => 'Earth'];
    private const DISASSEMBLY_URL = 'https://github.com/Entroper/FF1Disassembly/blob/ea16eae0dc214eca85ad629cd8b778e3371797f7/Final%20Fantasy%20Disassembly/bank_0C.asm';
    private const EFFECT_SOURCE_LINES = [
        13 => '#L8066-L8068', // TMPR and SABR
        17 => '#L8754-L8764' // XFER
    ];
    
    /** @throws DOMException */
    public static function appendTo(DOMDocument $document): void {
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sf1', GameData::XML_NAMESPACE);
        $rules = XmlElements::query($xpath, '/sf1:final-fantasy/sf1:spell-rules')[0] ?? null;
        if (! $rules instanceof DOMElement) {
            return;
        }
        foreach (XmlElements::query($xpath, '/sf1:final-fantasy/sf1:spells/sf1:spell | /sf1:final-fantasy/sf1:abilities/sf1:ability') as $spell) {
            $description = $document->createElementNS(GameData::XML_NAMESPACE, 'sf1:effect-description');
            $sourceLines = self::EFFECT_SOURCE_LINES[(int) $spell->getAttribute('effect')] ?? null;
            if ($sourceLines !== null) {
                $description->setAttribute('source', self::DISASSEMBLY_URL . $sourceLines);
            }
            foreach (self::describe($spell, $rules) as $text) {
                $line = $document->createElementNS(GameData::XML_NAMESPACE, 'sf1:line');
                $line->appendChild($document->createTextNode($text));
                $description->appendChild($line);
            }
            $spell->appendChild($description);
        }
    }
    
    /** @return list<string> */
    public static function describe(DOMElement $spell, DOMElement $rules): array {
        $id = (int) $spell->getAttribute('id');
        $effect = (int) $spell->getAttribute('effect');
        $power = (int) $spell->getAttribute('effectivity');
        $element = (int) $spell->getAttribute('element-mask');
        $targetId = (int) $spell->getAttribute('target');
        $isAbility = $spell->localName === 'ability';
        $target = match (true) {
            (bool) ($targetId & 1) => $isAbility ? 'each party member' : 'each enemy',
            (bool) ($targetId & 2) => $isAbility ? 'one party member' : 'one enemy',
            (bool) ($targetId & 4) => 'the caster',
            (bool) ($targetId & 8) => 'each ally',
            default => 'one ally'
        };
        $elementName = $element ? self::mask($element, self::ELEMENTS) : 'non-elemental';
        $lines = match ($effect) {
            0 => [match ($id) {
                34 => 'Outside battle, revives one fallen ally with ' . $rules->getAttribute('life-hp') . ' HP.',
                39 => 'Returns the party to the previous floor.',
                41 => 'Outside battle, removes Stone from one ally.',
                42 => 'Returns the party to the overworld.',
                57 => 'Outside battle, revives one fallen ally with full HP.',
                default => 'No effect in battle.'
            }],
            1, 2 => [sprintf('Deals %d-%d %s damage to %s.', $power, $power * 2,
                $effect === 2 ? 'non-elemental' : $elementName, $target)],
            3 => ['Inflicts ' . self::mask($power, self::AILMENTS) . " on $target."],
            4 => ["Inflicts a one-hit limit on $target."],
            5 => ["Inflicts $power morale loss on $target."],
            6, 7 => [self::healing($id, $target, $rules)],
            8 => ['Removes ' . self::mask($power, self::AILMENTS) . " from $target."],
            9 => ["Grants $power defense to $target."],
            10 => ['Grants ' . self::mask($power, self::ELEMENTS) . " resistance to $target."],
            11, 13 => ['No effect.'],
            12 => ["Grants doubled hit count to $target."],
            14 => ['Always misses.'],
            15 => ["Restores all HP to $target."],
            16 => ["Grants $power evasion to $target."],
            17 => ['No effect.'],
            18 => ['Inflicts ' . self::mask($power, self::AILMENTS) . " on $target with at most " . $rules->getAttribute('hp-limit') . ' current HP.'],
            default => ['Unknown spell effect.']
        };
        if ($effect === 2) {
            $lines[] = 'Only affects undead enemies.';
        }
        return $lines;
    }
    
    private static function healing(int $id, string $target, DOMElement $rules): string {
        foreach ($rules->getElementsByTagNameNS(GameData::XML_NAMESPACE, 'field-healing') as $healing) {
            if ((int) $healing->getAttribute('spell') === $id) {
                $minimum = (int) $healing->getAttribute('minimum');
                $maximum = $minimum + (int) $healing->getAttribute('spread');
                return "Restores $minimum-$maximum HP to $target.";
            }
        }
        return "Restores HP to $target.";
    }
    
    /** @param array<int, string> $names */
    private static function mask(int $mask, array $names): string {
        $result = [];
        foreach ($names as $bit => $name) {
            if ($mask & $bit) {
                $result[] = $name;
            }
        }
        return implode(', ', $result);
    }
}
