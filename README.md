# Maidenhead-ITU_osm — Maidenhead locator → ITU zone

**Live demo:** <https://ha8tks.github.io/Maidenhead-ITU_osm/demo/>

Which ITU zone (or zones) does a 2-, 4- or 6-character Maidenhead locator (field, square or cell) belong to?
This repository answers that for every cell of the world (land and sea), for the 90 ITU zones: where the official ITU line cuts through a province it is kept, elsewhere the zone border follows the OpenStreetMap border; straight lines at sea.

| File | What it is |
|---|---|
| `data/itu_osm.bin` | world raster, run-length coded, **385 KB** — the fast lookup |
| `data/itu_osm.dat` | the same, one text line per zone (locator ranges), 167 KB |
| `lists/<zone>.txt` | the source lists: every 6-character cell of the zone, one per line |
| `php/ItuOsmLookup.php` | reader for `itu_osm.bin` (PHP 7.4+) |
| `php/lookup.php` | demo page / JSON service over the reader |
| `python/itu_osm.py` | reader for `itu_osm.bin` (Python 3, no dependencies) |
| `js/qra6rle.js` | reader for the browser / Node.js |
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
0   'QRA6RLE1'                      8 bytes
8   uint32 rows (4320), uint32 combos, uint32 combo_offset, uint32 rows_offset
24  uint32 row_start[rows + 1]      relative to rows_offset
rows_offset:  per row: varint nruns, then nruns × (varint skip, varint len, varint combo)
              skip = empty cells before the run, counted from the end of the previous run
combo_offset: per combo id 1..combos: varint n, n × varint zone
```

Varints are LEB128 (7 bits per byte, high bit = more). A lookup reads one `row_start` pair and one row.

## itu_osm.dat format

One line per zone (`#` = comment):

```
<zone>:[<block>, <block>, ...]
```

A block is one of:

* `JN86` — a whole 4-character square; `JN97XA` — one 6-character cell;
* `JN86-JN89` — whole squares, counted as numbers: JN86, JN87, JN88, JN89. A run may go on into the next column:
  `CO71-CO99` = CO71…CO79, CO80…CO89, CO90…CO99; a whole 2-character field is `AA00-AA99`;
* `JN97[{AA-QX;RB-RX}]` — a square with its cells listed, separated by `;`: a single cell (`QX`) or the rectangle
  between two cells (`AA-QX` = columns A…Q, rows A…X; first letter: longitude, second: latitude);
* `JN86-JN89[{…}]` — the same cells in every square of the run.

A cell on a border is listed in the line of every code it belongs to. (The same format as the classic `qra.dat`.)

## License

* **Data** (`data/`, `lists/`): derived from OpenStreetMap, © OpenStreetMap contributors, available under the
  [Open Database License (ODbL) 1.0](https://opendatacommons.org/licenses/odbl/1-0/). If you use it, credit
  “© OpenStreetMap contributors”; a modified database you publish must stay under the ODbL.
* **Code** (`php/`, `python/`, `js/`, `demo/`): MIT, see `LICENSE`.

## Related

* [Maidenhead-DXCC_osm](https://github.com/ha8tks/Maidenhead-DXCC_osm) — locator → DXCC entity
* [Maidenhead-CQ_osm](https://github.com/ha8tks/Maidenhead-CQ_osm) — locator → CQ zone
* [Maidenhead-ITU_osm](https://github.com/ha8tks/Maidenhead-ITU_osm) — locator → ITU zone
* [Maidenhead_DXCC_CQ_ITU](https://github.com/ha8tks/Maidenhead_DXCC_CQ_ITU) — one demo page for all three

Made by HA8TKS.
