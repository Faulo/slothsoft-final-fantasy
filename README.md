# slothsoft/final-fantasy

A Farah module for Final Fantasy game data and save editing. It supports
Final Fantasy I ROMs using the US NES layout and reference data for
Final Fantasy II ROMs compatible with the Neo Demiforce and Chaos Rush data
layout. Requires PHP 8.2 or later, `slothsoft/farah` ^2.2 and
`slothsoft/savegame` ^2.0.

## Installation and private ROM configuration

Install the package with `composer require slothsoft/final-fantasy:^3.1`.
Place private files under `private/` in the site's Farah data directory,
typically `data/private/`. Register the aliases in the site's `assets/config.yaml`.

```yaml
slothsoft:
  final-fantasy:
    i:
      defaultVersion: US
      roms:
        US: final-fantasy-i-us.nes
    ii:
      defaultVersion: NeoDemiforce
      roms:
        NeoDemiforce: ff2-demiforce.zip
        ChaosRush: ff2-chaosrush.zip
```

Use plain filenames ending in `.nes` or `.zip`. Farah exposes the configuration
through `/current-config`, so use public aliases and filenames and keep secrets
out of YAML. Missing files and invalid archives leave their aliases unavailable.
The FF I default also supplies the unnamed ROM when no explicit path is set.

The package reads these settings on the first ROM lookup after module
registration. Each YAML-configured ZIP is unpacked only when that particular
ROM is requested. Explicit PHP settings take precedence, including `null` to clear
a path or default. The `FF1_ROM_PATH` environment variable sets the unnamed
FF I path at Composer startup. You can override it in PHP:

```php
use Slothsoft\FinalFantasy\Configuration;

Configuration::setRomPath('i', '/private/games/Final Fantasy (USA).nes');
```

The path may also point to a ZIP containing exactly one `.nes` file (case
insensitive, including nested entries). Other files in the archive are ignored.
Configuration reuses a private, unpacked copy for unchanged ZIP contents and
returns its path from `getRomPath()`. Plain ROMs are read in place. Invalid archives,
multiple ROMs and oversized entries are rejected when configuring the path.
The package checks the iNES container and the US name-table layout when it
loads game data.
ZIP support requires PHP's `ext-zip` extension.

The path belongs to the PHP runtime (a container path in DDEV). There is no
default ROM path in the package. Passing `null` clears the configuration. Store
the application's ROM outside public document roots and published assets.
The source repository includes a ROM fixture under `test-files/` for testing;
that directory is excluded from distribution archives. The published package
ships without a ROM.
The XML API reports unavailable game data without exposing the configured
filesystem path when the ROM cannot be read.

Final Fantasy I assets also accept a host-configured `version` alias. For
example, register a second path and request `i/api/data?version=US`:

```php
Configuration::setRomPath('i', '/private/games/Final Fantasy (USA).nes', 'US');
// Optional default for assets whose URLs omit version.
Configuration::setDefaultRomVersion('US', title: 'i');
```

Multiple aliases can point to the same file. Without a named default,
unversioned assets use the path configured through `FF1_ROM_PATH` or
`Configuration::setRomPath('i', $path)`. A named catalog reports its alias
as `rom-version` and the selected PRG's digest as `rom-sha256`.
The original US ROM remains the reference fixture. Other ROMs need the
same table, menu graphics, and save layouts.

For both titles, Farah resolves the default alias before caching the asset's
arguments and executable. Changing the default affects the next lookup without
a cache reset. An explicit `version` continues to select that alias.

Pass `version` to the catalog, font, maps, graphics, and editor, either in the
asset query or through an inherited Farah parameter. Host templates preserve
the alias in dependent URLs and editor forms. With `i/css/default`, place
`data-ff-game="i"` and `data-ff-version` on a container to select its alias's
font, cursor, and item images. The default editor keeps the legacy save store.
Other aliases have separate save stores.

Each font is named after its ROM alias, for example `Final Fantasy I US` or
`Final Fantasy II ChaosRush`. The stylesheets use the same name as the alias's
`@font-face` family, so fonts from different aliases remain distinct when
installed or embedded. A request without `version` uses the default alias's
name. Without a named default, the Final Fantasy I font keeps the name
`Final Fantasy I`. Aliases of the same ROM have the same glyphs but different
names. The PostScript name omits spaces. If an alias needs other characters
removed or is too long, the name is shortened to 63 characters, including a
hash suffix that keeps it unique.

The catalog XML, PNGs, and font are generated on demand and reused across
requests from the configured server cache directory. Copying in different ROM
bytes or changing generation inputs creates a new cache entry. The cache
is private and can be cleared to regenerate these files. The editor reuses
the catalog and reads each user's save from the private data directory.

`Configuration` is the only public PHP API. Hosts use the Farah assets, their
parameters and the XML schemas. All other classes are `@internal` and can
change in any release.

## Module and schema

### Final Fantasy II reference data

Register private ROMs under host-chosen aliases. A path can point to a plain
NES file or a ZIP containing one NES file. Multiple aliases can share a path.

```php
use Slothsoft\FinalFantasy\Configuration;

Configuration::setRomPath('ii', '/private/ff2-demiforce.zip', 'NeoDemiforce');
Configuration::setRomPath('ii', '/private/ff2-chaosrush.zip', 'ChaosRush');
Configuration::setDefaultRomVersion('NeoDemiforce');
```

Use the Farah `version` asset parameter to select the ROM per request. For example,
`farah://slothsoft@final-fantasy/ii/api/data?version=ChaosRush` returns the
Chaos Rush catalog in the `http://schema.slothsoft.net/final-fantasy/ii`
namespace. A sitemap can also supply `version` with an inherited `sfm:param`.
The host can choose a default for requests that omit `version`. The catalog's
`version` attribute identifies the XML schema and `rom-version` echoes the
selected alias. The catalog reports unavailable data when the selected ROM
cannot be loaded. Compatible ROMs use the same PRG-relative table layout and
shared menu character assignments as the two test fixtures.

The catalog, atlas, font and PNGs are cached like the Final Fantasy I assets,
in a separate `ii` directory under the server cache. Aliases of the same ROM
share their graphics, but each alias has its own catalog, atlas and font.
The battery editor reads the ROM on each request.

The shared `ii/savegame/rom` specification reads equipment, consumables, key
items, spells, enemy stats, and battle actions. Enemy ability IDs identify
individual action records, so different uses of the same spell can have their
own level, accuracy, and target. Learned spells and their tomes share a
catalog entry with separate ROM names and IDs.

- `price` is the item's sell value. `buy-price` is the lowest available shop
  price in gil. Each shop source includes its own price. For example, a Fire
  tome costs 400 gil and sells for 100.
- Weapons expose their evasion factor, element and monster-family masks, and
  on-hit effects. Shields use their element mask for resistance. Armor's
  `magic-defense` is the raw ROM value, and `magic-evasion-bonus` is the
  difference in percentage points from the empty armor slot. The armor
  routine applies a 10-point bonus to the named stat when a piece grants one.
- Battle use records expose the cast name, level, target, power, and element.
  `cast-accuracy` is the action byte and `cast-base-accuracy` is the value
  the player-cast routine reloads from the spell table. The break comparison
  is inclusive against a roll from 0 to 99. A `break-threshold` of 20 includes
  rolls 0 through 20.
- Item sources include shop offers, chest contents, monster drops, and
  starting equipment. Map coordinates are zero-based, and alternate states
  of a map can share a shop or chest ID. A drop's `rolls` counts matching
  integer rolls out of 100. Enemy `average-drop-value` weights gil and the
  sell value of items by those roll counts. Initial player-chosen character names
  appear as party slots in starting equipment sources.
- Each enemy lists its loot table as `drop` children, most likely first.
  Every defeated enemy rolls once from 0 to 99, and the rolls of all drops
  add up to 100. A drop's `kind` is `item` with `item-id` and `name`, `gil`
  with the amount, or `none`. Repeated table slots are merged. `drop-set`
  is the ROM table index shared by enemies with the same loot.
  [Monster drop routine](https://github.com/everything8215/ff2/blob/8d26190877e02151c57fd9124a7831377ab0d57b/ff2j.asm#L5263)

The equipment, consumable, spell, ability, and enemy tables were checked
against Gamer Corner Guides. Both fixtures give Gold Hairpin a 2-point
evasion penalty and zero spell penalty, Wood Golem 14×100% magic evasion,
the final Emperor a stored rank of 1, and the enemy's Sleep 4 action 70%
accuracy. The catalog reports the values loaded by the ROM routines.
[Guide tables](https://guides.gamercorner.net/ffii/)
[Annotated disassembly](https://github.com/everything8215/ff2/blob/8d26190877e02151c57fd9124a7831377ab0d57b/ff2j.asm)

`ii/gfx/menu?version=ChaosRush&id=0x6E` returns the 8×8 hand tile as an indexed
PNG with the menu palette. The endpoint accepts raw ROM tile IDs from `0x6E`
through `0xFF` in decimal or hexadecimal. ID `0x6F` is the shield and
`0x8A` is capital A. The optional `transparent=1` makes the blue background
transparent and retains all foreground shades.

Equipment `name` contains the complete ROM label, including its leading
private-use pictogram when present. A weapon's `kind` identifies its category.
The catalog reads learned spell names directly from their own ROM entries
and battle ability names from the attack-name table.
The legacy `ii/gfx/item-icon-masks` PNG lists the private-use tiles used at
the start of item labels in ascending tile ID order.

The text decoder expands compressed text bytes using the selected ROM's tile
pair tables. The menu font uses standard Unicode for the shared letters, digits,
punctuation, and small capitals `ᴍʜᴘ`. Other menu tiles, including compound
glyphs, use `U+E000` plus the raw tile ID, so shield tile `$6F` renders as
`U+E06F`. Each ROM supplies its own tile outlines. Multicolor
tiles retain the foreground and shade layers, with black and blue ROM pixels
transparent. The panel applies its CSS text shadow to letters and icons.
`ii/gfx/menu-tiles?version=ChaosRush` shows the entire menu tile block in
ROM order. Its 584×16 PNG contains 73 tiles per row across two rows.
`ii/gfx/enemy?version=ChaosRush&id=0` renders a transparent PNG from the
enemy's battle formation, including the ROM's palettes and boss tile layouts.
`ii/css/default` provides the panel theme and selects the configured alias's font from
the panel's `data-ff-version`.

### Final Fantasy II atlas

`ii/api/maps?version=ChaosRush&map=80` returns the atlas index and the
selected map's placed objects, doors, connections, chests and encounters.
`ii/gfx/map?version=ChaosRush&map=80` returns the 512×512 background for
that map. The default `world` map renders the 4096×4096 overworld and
lists its entrances. Field map IDs are decimal values from 0 through 255
and coordinates are zero-based in 16-pixel tiles. The atlas labels known
areas in the shared map layout and identifies each alternate state by its
original map ID.

The item catalog associates chests, shops and NPC interactions with map
coordinates. Guarded chests refer to the formation selected when they are
opened. Quest item entries use the game’s NPC response and reward routines
and the overworld’s item checks, including the Ring’s minimap shortcut.
Scripted awards can carry a prerequisite item or the numeric dialogue keyword
index.

### Final Fantasy II battery saves

`ii/api/editor` accepts the same alias parameter and a private editor URL
with a random `user` identifier. Upload an 8 KiB NES battery save containing
a valid in-game save. Select a slot through `slot`, then submit `ff-action`
as `preview`, `save` or `download` with that slot in `ff-slot` and the
changes in `edit`. Use `ff-action=upload` with the multipart `ff-save`
field to replace the stored battery. Previews leave the stored battery
untouched. Download returns the full updated battery file.

The four 768-byte slot records start at offsets `0x300`, `0x600`, `0x900`
and `0xC00`. The game checks the `0x5A` marker at slot offset `0x2FE`
and requires the sum of all slot bytes modulo 256 to equal 255. The editor
writes the selected slot with its recomputed checksum and preserves the
rest of the battery. The detailed offsets are in
`ii/savegame/battery`. Edits cover gil, base character stats, the seven
equipment and battle-item slots, inventory, weapon and evasion progression,
and learned spell slots with their levels and experience. Held items use
the selected ROM's item IDs. Spell editing uses catalog spell IDs and
converts them to their saved learned-spell bytes.

The editor stores batteries in the host's private data directory under
the configured alias. Keep the editor URL private. Anyone with its
`user` identifier can access that battery through the same alias.

### Final Fantasy II battle effects

The catalog exposes the ROM effect kind and per-target ranges for enemy
actions and for casts from items, weapons and tomes. The ranges use base
power and possible hit counts before caster stat bonuses, target defenses
and elemental or family modifiers. The game halves accuracy and quarters
power on multi-target casts. Restore and drain amounts also depend on
current and maximum HP or MP.

Enemy scripts fall back to physical attacks when they run out of MP or
when Silence or Amnesia blocks a magical action. Sleep, paralysis and
petrification can prevent an action. Confuse changes how the next target
is selected. Self-Destruct only takes effect after the caster has lost HP.
Boss appearances in separate scripted encounters have their own formation
and enemy records.
[Battle action selection](https://github.com/everything8215/ff2/blob/8d26190877e02151c57fd9124a7831377ab0d57b/ff2j.asm#L14291)

Development tests exercise both `test-files/ff2-demiforce.zip` and
`test-files/ff2-chaosrush.zip` in the same process. The ROM tables follow the
[FF II disassembly](https://github.com/everything8215/ff2).

### Equipment acquisition

Each weapon and armor record exposes `shop-count`, `chest-count` and `npc-count`
in XML. These count sources per new
playthrough, independently of the user's save. A positive shop count means
unlimited purchases; otherwise add chest and NPC counts to obtain the finite
number of copies. Spells do not expose these attributes.

The savegame manifest reads map tile properties, placed NPCs, treasure rewards,
shop types and inventories, initial flags, and the operands of the dwarf smith's
reward routine. Only shop and chest IDs actually placed on the 61 standard maps
count. Shared chest IDs count once, since opening one placement opens all copies;
unused table records and initially opened chests do not count. The original US
game has 35 weapon and 51 armor chest rewards, plus the smith's single Xcalber.
Monsters do not drop equipment, and the party starts without equipment.

The format follows the original game's `LoadShopInventory`, `OpenTreasureChest`
and `Talk_Smith` routines, documented in the
[FF1 disassembly](https://github.com/Entroper/FF1Disassembly). Offsets are in the
manifest; no ROM tables or names are bundled. The domain attributes are optional
in the schema so existing documents remain valid.

### Maps

`farah://slothsoft@final-fantasy/i/gfx/map?map=world` renders the overworld as an
opaque 4096×4096 PNG. Map IDs `0`–`60` render the original standard maps as
1024×1024 PNGs.
Invalid IDs return HTTP 400; an unavailable ROM returns HTTP 503 without exposing
its path. Layouts, metatile quadrants, NES 2bpp graphics and palette indices come
from `i/savegame/rom.xml`, including the menu font used for shop signs.

These are static terrain atlases: rooms are revealed, chests remain closed, and
NPCs, vehicles and the party are not overlaid. For simultaneous indoor/outdoor
visibility, palette 0 and the dark part of palette 1 use the indoor colors;
wall highlights and outdoor terrain retain their outdoor colors. Full 64×64
layouts are preserved, including unused space and disconnected cave sections.
Names, floor labels, grouping and routes belong to the consuming site.

Use `<img class="ff-pixel-art" ... />` inside an `ff-ui ff-panel` to retain crisp
pixel edges and aspect ratio while fitting the available width. The package's
`i/examples/maps` page includes an example. No ROM-derived images are shipped.

### Assets

Composer registers the Farah module `slothsoft@final-fantasy`.

| Asset                                                     | Purpose                                                              |
|-----------------------------------------------------------|----------------------------------------------------------------------|
| `farah://slothsoft@final-fantasy/i/api/data`             | Full reference catalog in domain XML                               |
| `farah://slothsoft@final-fantasy/i/api/editor`           | Reference catalog, save-editor state and save actions                |
| `farah://slothsoft@final-fantasy/i/css/default`           | Reusable FF panel, typography, control and sprite utilities          |
| `farah://slothsoft@final-fantasy/i/examples/panels`       | Standalone XHTML examples at 1x and 2x scale                         |
| `farah://slothsoft@final-fantasy/schema/i/1.0`            | Versioned domain XSD                                                 |
| `farah://slothsoft@final-fantasy/i/savegame/rom`          | ROM extraction specification                                         |
| `farah://slothsoft@final-fantasy/i/savegame/equipment`    | SRAM equipment specification                                         |
| `farah://slothsoft@final-fantasy/i/font`                  | ROM-derived TrueType font                                            |
| `farah://slothsoft@final-fantasy/i/gfx/class/2`           | Black Belt battle sprite sheet (class IDs 0–11)                      |
| `farah://slothsoft@final-fantasy/i/gfx/enemy/51`          | PHANTOM battle sprite (enemy IDs 0–127)                              |
| `farah://slothsoft@final-fantasy/i/gfx/items`             | Item-name icon sheet from the menu font                              |
| `farah://slothsoft@final-fantasy/i/gfx/cursor`            | Transparent 16x16 menu hand from the original ROM                    |

The domain namespace is `http://schema.slothsoft.net/final-fantasy/i`, with prefix
`sf1`. Applications consume the XML data API and own their HTML, page routes,
form destinations and browser behavior. The former `/i/html/*` page fragments,
`/i/xsl/page` and `/i/js/item-icons` have moved into the consuming site as part of
the pre-release package/site separation.

Reference pages share `i/api/data`. In a Farah manifest, give each
`use-document` a name such as `abilities`.

```xml
<use-document ref="//slothsoft@final-fantasy/i/api/data" name="abilities" />
```

Farah sets the name on the enclosing `sfm:document-info` element. A site XSL
template can select `sfm:document-info[@name='abilities']/sf1:final-fantasy`,
using the Farah module and Final Fantasy namespaces respectively.

## Utility CSS and host integration

The package provides fourteen composable public classes, semantic HTML defaults
and documented custom-property inputs. Applications can build the reference
tables and native equipment editor without additional CSS. See the
[design-system contract](doc/design-system.md) for the complete API, supported
markup, layout recipes, palette tokens and compatibility helpers.

Load `/slothsoft@final-fantasy/i/css/default` after host styles. Apply `ff-ui`
only to the themed panels, leaving surrounding headings and prose in the host
theme. Combine it with `ff-panel` for a content-sized game frame, bounded by the
available width. Framed controls also fit their contents by default. Legends are framed and aligned automatically. Tables use
continuous row rules, 2ch column spacing, centered pale-blue column headings and
left-aligned body names; use `ff-number` on numeric body cells.

`--ff-scale` defaults to 1. Set `style="--ff-scale: 2"` on a root for 16px text,
24px line height, 48px full sprite height and 2px borders/shadows. `ff-portrait`
crops a class sprite's top half without changing scale. Native `ff-select`
controls take their longest option width in `--ff-option-width`; `ff-equipped`
preserves a real checkbox while showing the game's E marker.

The full 64-entry NES palette is exposed as 55 named color variables, with
duplicate black indices sharing `--ff-black`. Values match the PNG renderer's
conventional 2C02 RGB approximation; they are not RGB values stored in the ROM.
Semantic tokens define foreground, background, frame, heading and link colors.
Links remain gold, ochre when visited, cyan on hover/focus and white when pressed.

The [standalone examples](assets/i/examples/panels.xhtml) demonstrate reference
tables and editor grids at both 1x and 2x, plus uploads and palette swatches.
Examples depend only on package assets; names are illustrative. Actual game
names must come from the XML API. Legacy table, class-list, tooltip and item-icon
helpers remain available but are not needed by new compositions.

For editing, hosts consume `i/api/editor`. It accepts `ff-action=upload`
with the `ff-save` file, or `ff-action=save`/`ff-action=download` with
`equipment[character][weapons|armor][slot][id|equipped]` fields. Carry the returned
`user` ID in the form URL. One multipart form may contain all controls: the
clicked button supplies `ff-action`, and only upload reads `ff-save`.
The host chooses the form action. Successful downloads return the edited save;
errors and loaded party data are represented in the domain XML.

POST `ff-action=preview` with the same equipment fields and user ID to compute
an unsaved editor state. This uses the exact save validation and stat calculation,
including class-specific rules and byte overflow. The response is the usual XML,
with `sf1:error` on invalid equipment. Preview never creates or writes a stored
save, does not consume uploads, and leaves the disk modification time unchanged.

## Class graphics

Class PNGs are generated on demand from the configured private ROM. The ROM
manifest extracts each class's 32 NES two-bitplane tiles, the palette assignments,
palette color indices and eight pose arrangements. No extracted images are shipped.
Each transparent PNG is 128×24 pixels: eight 16×24 poses arranged horizontally in
ROM order (standing, walking, attack back, attack forward, cheer, cheer, crouch,
crouch). The hardware color indices use a conventional 2C02 RGB approximation;
the original composite colors depend on the display and are not RGB data in the ROM.
PNG encoding uses zlib, without requiring GD, ImageMagick or an external converter.

The CSS utilities crop a single pose at the selected scale. Use
`data-allowed="false"` to dim an unavailable class sprite. Hosts supply the
class names and equip/learn descriptions from the XML data. The public HTTP asset
is `/slothsoft@final-fantasy/i/gfx/class/2`. The directory at `i/gfx/class/`
lists all 12 class sprites as a Farah XML index. Invalid class paths return
HTTP 404 and unavailable ROMs return HTTP 503.

Item icons use the same on-demand PNG pipeline. The 112×8 sheet contains the
fourteen menu-font tiles D4–E1 in ROM order. The manifest reads both their pixels
and the menu palette; palette entry 2 (the menu background) becomes transparent.
CSS selects an 8×8 glyph at the configured scale. Weapons and armor expose an optional mixed
`sf1:label` containing text and `sf1:icon` nodes with the original glyph ID and an
accessible label. Existing `@name` text fallbacks remain available to consumers.
Hosts render item names as plain Unicode text, including pictograms in their
original position. The dynamic font maps those characters to the ROM tiles.
The PNG sheet is also available for standalone icon previews.

## Enemy data and graphics

Each enemy has a starting `morale` and, if it can flee at that morale,
`flee-min-leader-level` gives the lowest party leader level at which it can
do so. The actual action depends on the turn's roll and current morale.
FEAR can lower morale in battle. The formation's `no run` flag controls the
party's own RUN command. [Enemy morale check](https://github.com/Entroper/FF1Disassembly/blob/ea16eae0dc214eca85ad629cd8b778e3371797f7/Final%20Fantasy%20Disassembly/bank_0C.asm#L6778-L6813), [Party escape check](https://github.com/Entroper/FF1Disassembly/blob/ea16eae0dc214eca85ad629cd8b778e3371797f7/Final%20Fantasy%20Disassembly/bank_0C.asm#L3762-L3767)

Use `/slothsoft@final-fantasy/i/gfx/enemy/51` as the image URL for PHANTOM.
The last path segment uses the zero-based `sf1:enemy/@id` from the XML
catalog. Each image is a transparent PNG at the original tile dimensions.
Regular enemies use 32×32 or 48×48 pixels, the
Fiends use 64×64 pixels, and CHAOS uses 112×96 pixels. The `ff-pixel-art` CSS
class keeps the pixels crisp when scaled.

The renderer selects the first ROM formation that lists the enemy with a
positive maximum group size on either side. Boss formations assign their
enemy directly. This provides a stable reference sprite when formations
assign different palettes to the same enemy. The Fiends and CHAOS use their
original tile maps and two formation palettes. [NES formation drawing routines](https://github.com/Entroper/FF1Disassembly/blob/ea16eae0dc214eca85ad629cd8b778e3371797f7/Final%20Fantasy%20Disassembly/bank_0B.asm#L2103-L2511)

The focused `i/savegame/battle-graphics` manifest reads the tiles, formations,
boss layouts and palettes from the configured ROM.
The directory at `i/gfx/enemy/` lists all 128 enemy sprites as a Farah XML
index. Both sprite directories use the ID in the path and publish their
indexes independently of ROM availability. Unknown paths return HTTP 404.
An unavailable or invalid ROM returns HTTP 503 for sprite requests.

## Binary extraction and implemented behavior

Like `slothsoft/amber`, this module uses a savegame XML specification to retrieve
game data from the original binary. `assets/i/savegame/rom.xml` owns all record
offsets, strides, little-endian name pointers, prices and class permission masks.
Name and spell-permission pointers use repeated records; the dereferencing
string or repeat-group explicitly opts into `variable-resolution="scoped"`
to select its own record's pointer. Resolution settings do not inherit.
The `NesArchiveExtractor` validates the iNES container and US PRG identity, then
exposes PRG bytes to the savegame parser. It contains no game-data table offsets.
`GameData` reads the configured ROM through Savegame's read-only dataset cache,
decodes the parsed FF text through
`TextCodec`, and applies `assets/i/xsl/data.xsl` to produce domain XML. There is
no second hand-written ROM record parser. Names, including their spelling and
case, come from the ROM; equipment glyphs retain their original tile identity.
`GameData::getDatasetDocument()` returns the parsed savegame dataset with text
in its ISO-8859-1 carrier encoding; `toDocument()` returns decoded domain data.

Weapons and armor include equip permissions and spells cast by items. Spells
include learning permissions, level, school, price and `sf1:effect-description`
concise lines describing the implemented US effects. Healing descriptions use only
menu values; target restrictions are separate lines and cancellation notes are omitted.
Damage descriptions use "Deals X ... damage". Elements remain
available through each spell's `element-mask`, without a separate description line. `getSpells()` also exposes these
lines as `effectDescription`. The optional `sf1:spell-rules` element supplies
ROM-derived hit-roll constants, the HP threshold and menu healing ranges.
The optional `source` attribute on `sf1:effect-description` cites the original US
disassembly. TMPR, SABR and XFER include URLs pinned to the comments explaining
their behavior.
`SpellEffects` interprets parsed values without reading ROM offsets or producing
HTML. See [spell mechanics and extraction sources](doc/spell-effects.md).

`sf1:abilities` contains all 26 enemy battle abilities in ROM order, with
zero-based IDs, raw accuracy, effectivity, element, target and effect values,
and the same `sf1:effect-description` structure as spells. The two abilities
named POISON have distinct IDs and effects.

`sf1:enemies` contains all 128 enemy records in ROM order. Each `sf1:enemy`
has a zero-based ID, its original name, combat stats, rewards, masks and AI
rates. Its `sf1:spell-ref/@id` and `sf1:ability-ref/@id` link to the spell
and ability catalogs respectively. Each rotation preserves the ROM's order
and repeated entries. Enemy names can repeat, so consumers should use IDs
when linking to enemy records.

The reference pages
describe the original US implementation: weapon critical thresholds use the
weapon IDs, ineffective elemental/enemy-category weapon bonuses are omitted,
and armor resistance masks are decoded. Spell descriptions report actual bugs,
including ineffective LOCK, TMPR, SABR and XFER, beneficial enemy evasion from
LOK2. Raw battle and menu healing values remain available in the XML.

`Save` uses `assets/i/savegame/equipment.xml` to edit four weapon and four armor
slots for each character in an 8192-byte battery save, including equipped flags.
Class permissions, one equipped weapon and one item per armor category are
enforced. Inventory may contain unusable items; unchanged pre-existing invalid
equipment is preserved. Character status, learned spells, party items and
general data are outside the editor scope.

Each character exposes read-only `sf1:stats` (also `getCharacters()['stats']`):
current/max HP, one-based level, strength, agility, intelligence, vitality, luck,
and the saved damage, hit, absorb, evade, resistance and magic-defense values.
The savegame manifest reads these fields; no values are estimated from class or
level. Cached combat stats reflect the saved equipment and update on saving
equipment changes, without adding transient battle buffs. Layout is documented
by the [US RAM map](https://github.com/Entroper/FF1Disassembly/blob/master/Final%20Fantasy%20Disassembly/variables.inc).

No-op exports are byte-identical. Changes update equipment slots, the checksum,
and cached combat stats when the equipped set changes, reproducing original
byte overflow and Black Belt/Master rules. Other SRAM bytes are preserved.
The checksum follows the game's interleaved 6502 carry accumulation and the
result is validated before download. The editor persists validated saves under random user IDs; the legacy base64
source field remains accepted on a first submission for compatibility.
The editor XML also exposes `size` in bytes and, when a stored save exists,
`modified` as its actual filesystem modification time in UTC (`xs:dateTime`).
Opening an existing save does not change this timestamp. Saving, uploading and
downloading write the stored save and update its modification time.

## Development and validation

Use DDEV's PHP runtime (`PHP_VERSION` in `.env`):

```sh
ddev start
ddev composer install
ddev exec vendor/bin/phpunit
ddev exec vendor/bin/phpstan analyse --configuration=phpstan.neon.dist --no-progress --error-format=json
```

Tests use synthetic binary data and catalogs alongside `test-files/ff1-us.zip`,
the original US ROM fixture. Composer's development autoloader selects it automatically
for local tests, Jenkins and GitHub CI. `FINAL_FANTASY_I_ROM` can override its
location inside the test runtime, accepting either a ZIP or a plain ROM. A missing or unreadable fixture fails the
bootstrap rather than silently skipping ROM coverage. Tests still explicitly
exercise unavailable-ROM behavior by clearing the configuration.

Tests cover save round-trips, the manifest extraction pipeline, schema validity
and both Farah asset lookup and resolved output. `test-files/` is excluded from
distribution archives; source checkouts include it. The ROM fixture is original
game data and is not covered by this package's MIT license.

## References and license

MIT licensed. Binary layout and behavior were checked against
[Disch's US disassembly, maintained by Entroper](https://github.com/Entroper/FF1Disassembly)
and the MIT-licensed
[Game Tools Collection editor](https://github.com/RyudoSynbios/game-tools-collection/tree/master/src/lib/templates/final-fantasy/saveEditor).
No disassembly binaries or third-party editor source are bundled.

## ROM typography

`farah://slothsoft@final-fantasy/i/font` returns a generated `font/ttf` font.
The savegame manifest reads all 128 menu tiles (80–FF); PHP converts foreground
pixels (palette index 3) to rectangular TrueType contours. No font files or ROM
pixels are shipped, and no external font converter is required. Missing ROMs
return 503, as with the PNG assets.

ASCII letters, digits and decoded punctuation map to their original tiles.
Unicode private-use characters U+E080–U+E0FF expose all tiles, including equipment
icons, as backward-compatible aliases. Item labels use these Unicode equivalents:

| Icon     | Character | Code point |
|----------|-----------|------------|
| Sword    | 🗡        | U+1F5E1    |
| Hammer   | 🔨        | U+1F528    |
| Knife    | 🔪        | U+1F52A    |
| Axe      | 🪓        | U+1FA93    |
| Staff    | 🪄        | U+1FA84    |
| Nunchaku | 🥢        | U+1F962    |
| Armor    | 🦺        | U+1F9BA    |
| Shield   | ⛨        | U+26E8     |
| Helmet   | 🪖        | U+1FA96    |
| Gauntlet | 🧤        | U+1F9E4    |
| Bracelet | 💍        | U+1F48D    |
| Shirt    | 👕        | U+1F455    |
| Potion   | 🧴        | U+1F9F4    |

The font provides BMP format 4 and full-Unicode format 12 `cmap` subtables.
These characters display the original ROM pixels with the font loaded and a
recognizable Unicode symbol when it is unavailable. No emoji variation selectors
are added. Plain-text domain fallbacks and stored save bytes remain unchanged.
Text remains selectable; item options retain accessible text names.
All text inside `.ff-ui` panels uses the ROM font at the configured scale.
Unsupported characters use the browser's fallback font. Existing plain-text
domain names and PNG endpoints are unchanged.

The encoder follows the [OpenType table specification](https://learn.microsoft.com/en-us/typography/opentype/spec/otff).

Native selects and options inherit the panel font and palette through CSS;
Firefox is the rendering target. Panels use the menu's blue, white, gray and
black palette (NES indices 01, 30, 00 and 0F), using the same conventional 2C02
RGB approximation as the generated PNGs. Sprite transparency is preserved.

The FF editor creates a random user ID on opening a fresh page. Its form actions
and bookmark link retain `?user=...`; revisiting that URL loads the stored save.
Save changes and downloads persist edits, while uploads replace that user's save.
Files live privately under `ServerEnvironment::getDataDirectory()` at
`slothsoft/final-fantasy/i/users`. The URL is the access key; no account is required.
A fresh editor starts with the ROM's default party (Fighter, Thief, Black Belt,
Red Mage), blank names, initial stats, flags, gold and empty inventory. These
initial tables are extracted through the savegame manifest; no save is bundled.

The optional browser contract check is `tests/browser/utilities.cjs`. Run it in
DDEV with Playwright Firefox installed, setting `FF_PLAYWRIGHT_MODULE` to its
module path and `FF_EXAMPLE_URL` to a configured host's package example URL.
`FF_EXAMPLE_SCREENSHOT` optionally captures the rendered examples. This verifies
the standalone utility contract without relying on the site's stylesheet.
