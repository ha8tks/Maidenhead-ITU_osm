# Maidenhead-ITU_osm — Maidenhead locator → ITU zone

**Live demo:** <https://ha8tks.github.io/Maidenhead-ITU_osm/demo/>

Which ITU zone (or zones) does a 2-, 4- or 6-character Maidenhead locator (field, square or cell) belong to?
This repository answers that for every cell of the world (land and sea), for the 90 ITU zones: where the official ITU line cuts through a province it is kept, elsewhere the zone border follows the OpenStreetMap border; straight lines at sea.

| File | What it is |
|---|---|
| `data/itu_osm.bin` | world raster, run-length coded and compressed, **30 KB** — the fast lookup |
| `data/itu_osm.dat` | the same, one text line per zone (locator rectangles), 170 KB |
| `php/ItuOsmLookup.php` | reader for `itu_osm.bin` (PHP 7.4+) |
| `php/lookup.php` | demo page / JSON service over the reader |
| `python/itu_osm.py` | reader for `itu_osm.bin` (Python 3, no dependencies) |
| `js/qra6rle.js` | reader for the browser / Node.js |
| `python/qra_dat.py`, `php/QraDat.php`, `js/qradat.js` | readers for the `.dat` file (Python, PHP, JavaScript) |
| `demo/index.html` | demo page (HTML + JavaScript, no server code) |

Numbers: 90 zones, all 18,662,400 cells of the world, 18,707,056 cell–zone memberships,
279 different zone combinations (a border cell belongs to every zone it touches).

## Usage

```python
from itu_osm import ItuOsm
q = ItuOsm('data/itu_osm.bin')
q.lookup('JN97KM')   # [28]   Hungary
q.lookup('FN31PR')   # [8]    New York
q.lookup('IM12NP')   # [36]   Madeira
```

```php
require 'php/ItuOsmLookup.php';
$q = new ItuOsm\ItuOsmLookup('data/itu_osm.bin');
$q->lookup('JN97KM');                     // [28]
ItuOsm\ItuOsmLookup::inZone('JN97KM', '28');   // true
```

```js
const q = await Qra6Rle.load('data/itu_osm.bin');
q.lookup('JN97KM');   // [28]
```

2-character fields (`JN`) and 4-character squares (`JN97`) work too: the answer is every code the field or square
overlaps. 8- and 10-character locators: the first 6 characters count.

### Reading the .dat file instead

The same answers come from the text file `data/itu_osm.dat` (readers: `python/qra_dat.py`, `php/QraDat.php`,
`js/qradat.js`, identical in every repository). The file is read once (0.1–0.2 s) into rectangles of cells;
a lookup then takes a few microseconds. The `.bin` readers are faster to open and need less memory.

```python
from qra_dat import QraDat
q = QraDat('data/itu_osm.dat')
q.lookup('JN97KM')   # [28]
```

```php
require 'php/QraDat.php';
$q = new QraDat('data/itu_osm.dat');
$q->lookup('JN97KM');
```

```js
const q = await QraDat.load('data/itu_osm.dat');
q.lookup('JN97KM');
```

## How the lists were made

1. **Zones**: the 90 ITU zones: where the official ITU line cuts through a province it is kept, elsewhere the zone border follows the OpenStreetMap border; straight lines at sea. Islands far from their country (≥ ~100 km) are in the zone of their own
   location where the list says so (e.g. Madeira, Andaman & Nicobar Is., Socotra).
2. **Cells**: a 6-character cell (2.5′ × 5′) belongs to every zone it overlaps (border cells: several zones).
   

## itu_osm.bin format

Little endian. The world is 4320 × 4320 cells; `x` = column (longitude), `y` = row (latitude):

```
x = (L0-'A')*240 + D2*24 + (L4-'A')        locator L0 L1 D2 D3 L4 L5
y = (L1-'A')*240 + D3*24 + (L5-'A')
```

```
0   'QRA6RLE2'                      8 bytes
8   uint32 rows (4320), uint32 combos, uint32 K (rows per group, 64), uint32 groups
24  uint32 group_start[groups + 1]  relative to D = 24 + 4*(groups + 1)
D + group_start[g]:       group g (rows g*K .. g*K+K-1), raw deflate (zlib wbits -15)
D + group_start[groups]:  per combo id 1..combos: varint n, n × varint zone
```

A row is a list of segments (len, combo) covering x = 0..4319 west to east; combo 0 = no code.
Inside an inflated group:

```
first row:    varint nseg, nseg × (varint len, varint combo)
other rows:   varint 3 = the same as the row before; otherwise operations on the row before, ended by 4:
                0 n  copy the next n segments, each followed by a zigzag varint: how far its east end moved
                1 n  drop the next n segments
                2 n  n new segments: n × (varint len, varint combo)
```

Varints are LEB128 (7 bits per byte, high bit = more); zigzag: 0, -1, 1, -2, … = 0, 1, 2, 3, ….
A lookup inflates one group (a few KB) and walks its rows; the readers keep the decoded rows.
The readers also open the older `QRA6RLE1` files (rows not compressed).

## itu_osm.dat format

One line per zone (`#` = comment):

```
<zone>:[<block>, <block>, ...]
```

A block is one of:

* `NP` — a whole 2-character field; `JN86` — a whole 4-character square; `JN97XA` — one 6-character cell;
* `AA-RA`, `JN26-JN59` — a **rectangle** of whole fields / whole squares between its south-west and north-east
  corner (first character: longitude, second: latitude): `JN26-JN59` = JN26..JN29, JN36..JN39, JN46..JN49, JN56..JN59;
* `JN97[{AA-QX;RB-RX}]` — a square with its cells listed, as rectangles of the last two letters in the same way
  (`AA-QX` = columns A..Q, rows A..X), separated by `;`.

A cell on a border is listed in the line of every code it belongs to.

## License

* **Data** (`data/`): derived from OpenStreetMap, © OpenStreetMap contributors, available under the
  [Open Database License (ODbL) 1.0](https://opendatacommons.org/licenses/odbl/1-0/). If you use it, credit
  “© OpenStreetMap contributors”; a modified database you publish must stay under the ODbL.
* **Code** (`php/`, `python/`, `js/`, `demo/`): MIT, see `LICENSE`.

## Related

* [Maidenhead-DXCC_osm](https://github.com/ha8tks/Maidenhead-DXCC_osm) — locator → DXCC entity
* [Maidenhead-CQ_osm](https://github.com/ha8tks/Maidenhead-CQ_osm) — locator → CQ zone
* [Maidenhead-ITU_osm](https://github.com/ha8tks/Maidenhead-ITU_osm) — locator → ITU zone
* [Maidenhead_DXCC_CQ_ITU_6char](https://github.com/ha8tks/Maidenhead_DXCC_CQ_ITU_6char) — one demo page for all three
* [Maidenhead_DXCC_CQ_ITU_10char](https://github.com/ha8tks/Maidenhead_DXCC_CQ_ITU_10char) — the same for 8- and 10-character locators

Made by HA8TKS.
