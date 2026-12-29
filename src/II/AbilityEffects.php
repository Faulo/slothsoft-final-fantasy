<?php
declare(strict_types = 1);

namespace Slothsoft\FinalFantasy\II;

/**
 * Describes the effect dispatch at 0C/BE8A and its unmodified per-target range.
 *
 * @internal
 */
final class AbilityEffects {
    private const EFFECTS = [
        'damage', 'damage', 'heal-hp', 'inflict-status', 'inflict-status', 'slow', 'haste', 'fear',
        'cure-permanent-status', 'cure-temporary-status', 'protect', 'barrier', 'aura', 'dispel', 'blink', 'shell',
        'revive', 'sap', 'swap-hp-mp', 'drain-hp', 'drain-mp', 'berserk', 'wall', 'remove-status',
        'family-damage', 'damage-undead', 'heal-hp-mp', 'heal-hp-mp', 'ultima', 'self-destruct', 'heal-mp', 'set-casting-stat',
        'reduce-evasion-and-berserk', 'damage',
    ];
    
    /**
     * Bounds use the base spell power, all possible hit counts and a neutral single target.
     * @param array<string, int> $magic
     * @return array<string, int|string>
     */
    public static function properties(array $magic, ?int $level = null): array {
        $kind = self::EFFECTS[$magic['effect']] ?? 'unknown';
        $properties = ['effect-kind' => $kind];
        if ($kind === 'self-destruct') {
            $properties['effect-condition'] = 'below-max-hp';
        } elseif ($kind === 'damage-undead') {
            $properties['effect-condition'] = 'undead-target';
        }
        if ($level === null) {
            return $properties;
        }
        $amount = $magic['power'] * $level;
        [$minimum, $maximum, $unit] = match ($kind) {
            'damage', 'family-damage', 'damage-undead' => [$amount, 4 * $amount, 'hp-damage'],
            'ultima' => [2 * $magic['power'], 6 * $magic['power'], 'hp-damage'],
            'self-destruct' => [$amount, 2 * $amount, 'hp-damage'],
            'heal-hp' => [$amount, 4 * $amount, 'hp-restored'],
            'heal-mp' => [$amount, 4 * $amount, 'mp-restored'],
            'heal-hp-mp' => [$amount, 4 * $amount, 'hp-and-mp-restored'],
            'drain-hp' => [$amount, 4 * $amount, 'hp-drained'],
            'drain-mp' => [$amount, 4 * $amount, 'mp-drained'],
            'berserk' => [0, min(255, $amount), 'attack'],
            'fear' => [0, min(255, $amount), 'fear'],
            'haste', 'slow', 'blink', 'shell', 'wall' => [0, $level, 'levels'],
            'set-casting-stat' => [$magic['parameter-1'], $magic['parameter-1'], 'stat-value'],
            default => [0, $level, 'successes'],
        };
        return $properties + ['effect-min' => $minimum, 'effect-max' => $maximum, 'effect-unit' => $unit];
    }
}
