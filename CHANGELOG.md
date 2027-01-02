# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [3.1.0] - 2027-01-02

### Added

- Configure private ROM filenames and default versions for Final Fantasy I
  and II in a site's `assets/config.yaml`. Existing PHP settings take precedence.
  Each configured ZIP is unpacked on the first request for that ROM.

## [3.0.0] - 2027-01-02

### Added

- Let hosts select Final Fantasy I ROMs by alias across the catalog, graphics,
  maps, font, and save editor. Keep the existing default routes and saves.
- Add alias-selected Final Fantasy II reference catalogs and menu fonts
  for ROMs compatible with the Neo Demiforce and Chaos Rush data layout.
- Render Final Fantasy II enemy sprites from each ROM's battle graphics.
- Serve every Final Fantasy II menu tile as an individual, version-selected PNG.
- Map Final Fantasy II menu tiles without a standard Unicode equivalent to
  private-use characters and retain their shading in the selected ROM's font.
- Read Final Fantasy II text compression tables and learned spell labels
  from the ROM. Equipment labels include their menu pictograms.
- Expand the Final Fantasy II catalog with equipment effects, item and tome
  battle use, field consumable effects, purchase prices, and acquisition sources.
- Add the Final Fantasy II overworld and field atlas, named acquisition
  locations, scripted quest item interactions, and base battle effect ranges.
- Add a Final Fantasy II battery save editor with separate save slots,
  ROM-aware inventory and equipment, and character, weapon and spell progression.
- Name each Final Fantasy I and II menu font after its ROM alias, matching
  the family declared in the package stylesheets.
- List each Final Fantasy II enemy's loot table with item, gil and empty
  drops and their chances out of 100 rolls.

### Changed

- Require Farah ^2.2 and Savegame ^2.0. Asset builders now read the arguments
  bound by Farah. The test suite uses Farah Testing ^2.0 and PHPUnit 10–13.
- `Configuration` is the only public PHP API. All other classes are marked
  `@internal`. `I\XmlElements`, `I\SaveRepository`, `I\RomOutputCache`,
  `I\MenuFont::encode()`, `I\NesSpriteSheet::toTileStrip()`, `toTileGrid()`
  and `encodePng()` and `I\MapGraphics::decompress()`, `world()`,
  `worldLayout()` and `render()` moved to the shared classes below.
- Move code shared by both games out of the Final Fantasy I namespace.
  `Slothsoft\FinalFantasy\Nes` holds `TrueTypeFont`, `TileSheet`,
  `IndexedPng`, `MapRenderer` and `PrgArchiveExtractor`, which reads the iNES
  PRG for both games. `I\NesArchiveExtractor` extends it with the US
  name-table check. `XmlElements`, which can now also append namespaced
  elements, and `SaveRepository` moved to `Slothsoft\FinalFantasy`.
  The shared `SaveRepository` requires a validator such as
  `Save::validate(...)`. `Configuration::getFontFamily()` names the menu fonts,
  and `Configuration::requireRomPath()` returns a configured, readable ROM path
  or throws `RuntimeException`. The Final Fantasy I and II namespaces no longer
  use each other's classes.
- Cache the Final Fantasy II catalog, atlas, font and graphics like the
  Final Fantasy I assets. A cache entry now changes with any package source
  file or game manifest that can affect it.

### Fixed

- Resolve the default ROM alias before Farah caches arguments and executables.
  Changing the default now takes effect on the next lookup for either game.
- Match Final Fantasy II armor stats to their item names and include the
  leather headgear entry. Report magic evasion bonuses relative to an empty slot.

## [2.2.1] - 2026-12-04

### Changed

- Reuse the Final Fantasy I catalog XML, generated PNGs and font across requests.

## [2.2.0] - 2026-12-04

### Changed

- Read configured ROM files directly through Savegame's read-only dataset cache. Reuse an unpacked ROM when the configured ZIP bytes are unchanged.

## [2.1.0] - 2026-12-04

### Added

- Configure the Final Fantasy I ROM path through the `FF1_ROM_PATH` environment
  variable when Composer loads the package.

## [2.0.0] - 2026-11-21

### Added

- Spell effect descriptions for TMPR, SABR and XFER include optional source URLs
  pointing to the relevant US NES disassembly comments.
- The XML API exposes all 26 original US NES enemy abilities, with battle
  attributes and effect descriptions.
- The XML API includes all 128 enemy records with stats, AI rates and ordered
  references to their spells and abilities. Each enemy that can flee at its
  starting morale gives the minimum party leader level for fleeing.
- A transparent enemy sprite PNG endpoint renders the original battles'
  graphics and palettes for all 128 enemy IDs, including the Fiends and CHAOS.

### Changed

- The reference endpoint `i/api/data` returns the full catalog independently of
  the query string. Consumers select presentation through their own manifest
  document names. The `view` query parameter and root XML attribute were removed.
- Save-editor requests, including preview and download, now go to `i/api/editor`.
- Class and enemy sprite IDs are selected by path, such as `i/gfx/class/2` and
  `i/gfx/enemy/51`. Their parent paths return Farah XML indexes. The sprite query
  parameters were removed.

## [1.1.1] - 2026-11-08

### Fixed

- Nested `ff-ui` roots now keep their own font size, line height and text shadow
  when their scale differs from the surrounding layout.

## [1.1.0] - 2026-11-08

### Added

- ZIP ROM configuration: a single `.nes` entry is unpacked to a managed temporary
  file, preserving support for plain ROM paths. Requires PHP's `ext-zip`.
- The original US ROM as a source-only test fixture, loaded automatically by
  PHPUnit in local and CI runs; `test-files/` remains excluded from distributions.
- ROM-derived `shop-count`, `chest-count` and `npc-count` for weapons and armor.
  Counts include placed shops and obtainable chest rewards, deduplicate shared
  chest flags, and include the dwarf smith's one-time weapon reward.
- On-demand PNGs for the world map and all 61 standard US maps, decoded from
  layouts, metatiles, graphics and palettes extracted by the savegame manifest.
  Static atlas views reveal rooms and leave chests closed.
- The `i/gfx/map?map=world` and `i/gfx/map?map=0`–`60` assets, `GameData::getMap()`
  and the responsive `ff-pixel-art` image utility.
- The `ff-flush` panel modifier for edge-to-edge images with an overlaid legend.

## [1.0.0] - 2026-11-08

### Added

- A reusable Farah module for the original US NES release of Final Fantasy I,
  with the `http://schema.slothsoft.net/final-fantasy/i` domain schema and `sf1`
  namespace prefix.
- ROM and SRAM extraction through savegame manifests, including scoped variable
  resolution for repeated name and spell-permission pointers. Requires
  `slothsoft/savegame` 1.6 or later.
- Private ROM configuration through the package API. No ROMs, saves or extracted
  copyrighted game assets are included in the distribution.
- ROM-derived weapon, armor and spell names, statistics, class permissions,
  equipment spell casts and implemented battle effects. Spell descriptions use
  raw ROM values and menu healing ranges, while the XML API preserves battle
  constants, accuracy, elements, targets, status masks and implemented bugs.
- Equipment editing with four weapon and armor slots per character, equipped
  flags, validation, checksum updates and recalculated combat statistics.
- Private save persistence with bookmarkable user IDs, optional uploads and
  ROM-derived new-game saves. Editor XML exposes file size and modification time,
  character names, classes, levels, HP, attributes and cached combat statistics.
- A read-only equipment preview action that calculates combat statistics without
  writing the save or changing its disk timestamp.
- On-demand transparent PNG class sprite sheets, item pictograms and the menu
  hand cursor, decoded from the private ROM.
- A ROM-derived TrueType menu font, including thirteen Unicode item pictograms
  and private-use aliases. Native Firefox equipment options use the same font.
- Fourteen public CSS utilities for panels, legends, tables, layout, sprites,
  numbers and native editor controls, plus configurable scales and semantic color
  tokens. The design uses the original white-on-blue menus, scaled black text
  shadows, content-sized frames and a complete palette of 55 named NES colors.
- Native menu commands with overlaid hand cursors, cyan widget interaction states,
  E checkbox markers, compact equipment selects and palette-colored links.
- Standalone utility examples at `/i/examples/panels`. Application markup,
  navigation, form actions and browser behavior belong to the consuming site.
- PHPStan level 8 validation, cross-platform PHP integration tests and browser
  checks for the utility contract, with optional private-ROM integration tests.

[Unreleased]: https://github.com/Faulo/slothsoft-final-fantasy/compare/3.1.0...HEAD
[3.1.0]: https://github.com/Faulo/slothsoft-final-fantasy/compare/3.0.0...3.1.0
[3.0.0]: https://github.com/Faulo/slothsoft-final-fantasy/compare/2.2.1...3.0.0
[2.2.1]: https://github.com/Faulo/slothsoft-final-fantasy/compare/2.2.0...2.2.1
[2.2.0]: https://github.com/Faulo/slothsoft-final-fantasy/compare/2.1.0...2.2.0
[2.1.0]: https://github.com/Faulo/slothsoft-final-fantasy/compare/2.0.0...2.1.0
[2.0.0]: https://github.com/Faulo/slothsoft-final-fantasy/compare/1.1.1...2.0.0
[1.1.1]: https://github.com/Faulo/slothsoft-final-fantasy/compare/1.1.0...1.1.1
[1.1.0]: https://github.com/Faulo/slothsoft-final-fantasy/compare/1.0.0...1.1.0
[1.0.0]: https://github.com/Faulo/slothsoft-final-fantasy/releases/tag/1.0.0
