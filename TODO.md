# Final Fantasy roadmap

## Final Fantasy I ROM aliases

- [x] Accept the `version` asset parameter as a host-defined ROM alias across
  the catalog, save editor, maps, menu font, and graphics. Document how host
  templates carry the alias through links and editor form submissions.
- [x] Keep existing URLs without `version` working with the configured default,
  including setups that use `FF1_ROM_PATH`. Use the known US ROM as the fixture
  for the supported ROM layout.
- [x] Verify that two aliases can point to the same ROM, that requests select the
  right source in the same process, and that caches and saved edits use the
  intended ROM. Keep existing saves available on the default route.

## Final Fantasy II catalog audit and item coverage

- [x] Audit the equipment, consumable, learned spell, and enemy stat tables
  against [Gamer Corner Guides](https://guides.gamercorner.net/ffii/) and the
  shared game routines. Expose equipment resistances, stat boosts and attack
  effects, item and tome battle uses, field consumable effects, and buy prices.
- [x] Surface ROM-backed shop, chest, drop, and starting equipment sources.
- [x] Follow the event and NPC scripts for quest-item uses and scripted
  acquisition. Add location names and encounter links to acquisition sources as
  map and encounter data becomes available.
- [x] Compare the guide's enemy ability power, accuracy, level, and target
  with the ROM action records.
- [x] Derive ability damage and effect ranges and document conditions that
  change a monster's actions between battle phases.

## Final Fantasy II maps

- [x] Extract the world map, settlements, and dungeon floors using FF I's map
  assets and pages as the model. Include locations, connections, and placed
  content as supported by the ROM data. Keep map requests tied to the selected
  alias and verify rendering with both fixtures.

## Final Fantasy II save editor

- [x] Build an editor for FF II battery saves using FF I's upload, preview, save,
  and download flow. Document the FF II save layout and expose character stats,
  skill and spell progression, inventory, and equipment as supported by that
  layout. Use the selected ROM's catalog and verify save round trips.

## Farah v2 compatibility

- [x] Add support for the v2 release candidates of `slothsoft/farah` and
  `slothsoft/farah-testing`, alongside v1. Check Composer resolution with
  Savegame and the supported PHP versions, then update the test matrix to
  exercise asset lookup and rendering on both Farah versions.
