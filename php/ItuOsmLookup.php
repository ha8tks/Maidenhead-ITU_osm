<?php
declare(strict_types=1);

namespace ItuOsm;

// 2-, 4- or 6-character Maidenhead locator -> ITU zone number(s), read from itu_osm.bin (format: README.md).
// One lookup reads one row index entry and one row (~25 runs); the combination table is loaded on first use.
final class ItuOsmLookup
{
    /** @var resource */
    private $fh;
    private int $rows;
    private int $nCombos;
    private int $comboOff;
    private int $rowsOff;
    /** @var array<int, list<int>>|null */
    private ?array $combos = null;

    public function __construct(string $file)
    {
        $fh = @fopen($file, 'rb');
        if ($fh === false) {
            throw new \RuntimeException('cannot open ' . $file);
        }
        $h = (string) fread($fh, 24);
        if (strlen($h) !== 24 || substr($h, 0, 8) !== 'QRA6RLE1') {
            fclose($fh);
            throw new \RuntimeException('not a QRA6RLE1 file: ' . $file);
        }
        $v = unpack('Vrows/Vcombos/Vcoff/Vroff', substr($h, 8));
        $this->fh = $fh;
        $this->rows = (int) $v['rows'];
        $this->nCombos = (int) $v['combos'];
        $this->comboOff = (int) $v['coff'];
        $this->rowsOff = (int) $v['roff'];
    }

    private static function varint(string $s, int &$p): int
    {
        $v = 0;
        $sh = 0;
        do {
            $b = ord($s[$p++]);
            $v |= ($b & 127) << $sh;
            $sh += 7;
        } while ($b >= 128);
        return $v;
    }

    private function loadCombos(): void
    {
        fseek($this->fh, $this->comboOff);
        $s = (string) stream_get_contents($this->fh);
        $p = 0;
        $this->combos = [];
        for ($i = 1; $i <= $this->nCombos; $i++) {
            $n = self::varint($s, $p);
            $c = [];
            for ($k = 0; $k < $n; $k++) {
                $c[] = self::varint($s, $p);
            }
            $this->combos[$i] = $c;
        }
    }

    private static ?self $shared = null;
    private static bool $sharedTried = false;

    /** the instance over ../data/itu_osm.bin, or null when the file is missing / unreadable */
    public static function shared(): ?self
    {
        if (!self::$sharedTried) {
            self::$sharedTried = true;
            try {
                self::$shared = new self(__DIR__ . '/../data/itu_osm.bin');
            } catch (\Throwable $e) {
                self::$shared = null;
            }
        }
        return self::$shared;
    }

    /**
     * Is the locator (6, 8 or 10 characters; the first 6 count) inside the ITU zone?
     * true / false, or null when it cannot be checked (no itu_osm.bin) -- callers then do not block.
     */
    public static function inZone(string $locator, string $zone): ?bool
    {
        $q = self::shared();
        if ($q === null) {
            return null;
        }
        $zone = trim($zone);
        if ($zone === '' || !ctype_digit($zone)) {
            return false;
        }
        return in_array((int) $zone, $q->lookup(substr(strtoupper(trim($locator)), 0, 6)), true);
    }

    /**
     * The cell range [x0, x1, y0, y1] (x0 <= x < x1) of a 2-character field, a 4-character square or a 6-character
     * cell (8 / 10 characters: the first 6 count); null when the locator is invalid.
     * @return array{0:int,1:int,2:int,3:int}|null
     */
    public static function cellRange(string $loc): ?array
    {
        $l = strtoupper(trim($loc));
        if (preg_match('/^[A-R]{2}$/', $l) === 1) {
            $x = (ord($l[0]) - 65) * 240;
            $y = (ord($l[1]) - 65) * 240;
            return [$x, $x + 240, $y, $y + 240];
        }
        if (preg_match('/^[A-R]{2}[0-9]{2}$/', $l) === 1) {
            $x = (ord($l[0]) - 65) * 240 + (int) $l[2] * 24;
            $y = (ord($l[1]) - 65) * 240 + (int) $l[3] * 24;
            return [$x, $x + 24, $y, $y + 24];
        }
        if (preg_match('/^[A-R]{2}[0-9]{2}[A-X]{2}(?:[0-9]{2}(?:[A-X]{2})?)?$/', $l) !== 1) {
            return null;
        }
        $c = self::cellXY(substr($l, 0, 6));
        return [$c[0], $c[0] + 1, $c[1], $c[1] + 1];
    }

    /** @return array{0:int,1:int}|null */
    public static function cellXY(string $loc): ?array
    {
        $l = strtoupper(trim($loc));
        if (preg_match('/^[A-R]{2}[0-9]{2}[A-X]{2}$/', $l) !== 1) {
            return null;
        }
        return [(ord($l[0]) - 65) * 240 + (int) $l[2] * 24 + ord($l[4]) - 65,
                (ord($l[1]) - 65) * 240 + (int) $l[3] * 24 + ord($l[5]) - 65];
    }

    /** codes of the field / square / cell (2, 4 or 6 characters; of 8 or 10 the first 6 count): every code whose
     *  area it overlaps, sorted; [] = none / invalid. @return list<int> */
    public function lookup(string $loc): array
    {
        $r = self::cellRange($loc);
        if ($r === null) {
            return [];
        }
        [$x0, $x1, $y0, $y1] = $r;
        $y1 = min($y1, $this->rows);
        if ($y0 >= $y1) {
            return [];
        }
        fseek($this->fh, 24 + 4 * $y0);
        $st = array_values(unpack('V*', (string) fread($this->fh, 4 * ($y1 - $y0 + 1))));
        $out = [];
        for ($y = $y0; $y < $y1; $y++) {
            $a = $st[$y - $y0];
            $e = $st[$y - $y0 + 1];
            if ($e <= $a) {
                continue;
            }
            fseek($this->fh, $this->rowsOff + $a);
            $s = (string) fread($this->fh, $e - $a);
            $p = 0;
            $n = self::varint($s, $p);
            $pos = 0;
            for ($i = 0; $i < $n; $i++) {
                $pos += self::varint($s, $p);
                $len = self::varint($s, $p);
                $cid = self::varint($s, $p);
                if ($pos >= $x1) {
                    break;
                }
                if ($pos + $len > $x0) {
                    if ($this->combos === null) {
                        $this->loadCombos();
                    }
                    foreach ($this->combos[$cid] ?? [] as $c) {
                        $out[$c] = true;
                    }
                }
                $pos += $len;
            }
        }
        $out = array_keys($out);
        sort($out);
        return $out;
    }
}
