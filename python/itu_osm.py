#!/usr/bin/env python3
"""6-character Maidenhead locator -> ITU zone number(s), read from itu_osm.bin (format: README.md).

    from itu_osm import ItuOsm
    q = ItuOsm('data/itu_osm.bin')
    q.lookup('JN97KM')      # [28]

Command line:  python itu_osm.py data/itu_osm.bin JN97KM KP00NH ...
"""
import struct
import sys


class ItuOsm:
    def __init__(self, path):
        with open(path, 'rb') as f:
            self.b = f.read()
        if self.b[:8] != b'QRA6RLE1':
            raise ValueError('not a QRA6RLE1 file: %s' % path)
        self.rows, ncombos, coff, self.roff = struct.unpack_from('<4I', self.b, 8)
        self.row_start = struct.unpack_from('<%dI' % (self.rows + 1), self.b, 24)
        self.combos = [()]
        p = coff
        for _ in range(ncombos):
            n, p = self._varint(p)
            c = []
            for _ in range(n):
                d, p = self._varint(p)
                c.append(d)
            self.combos.append(tuple(c))

    def _varint(self, p):
        v = s = 0
        while True:
            x = self.b[p]
            p += 1
            v |= (x & 127) << s
            s += 7
            if x < 128:
                return v, p

    @staticmethod
    def cell_xy(loc):
        l = loc.strip().upper()[:6]
        if len(l) != 6 or not ('A' <= l[0] <= 'R' and 'A' <= l[1] <= 'R' and l[2:4].isdigit()
                               and 'A' <= l[4] <= 'X' and 'A' <= l[5] <= 'X'):
            return None
        return ((ord(l[0]) - 65) * 240 + int(l[2]) * 24 + ord(l[4]) - 65,
                (ord(l[1]) - 65) * 240 + int(l[3]) * 24 + ord(l[5]) - 65)

    def lookup(self, loc):
        """ITU zones of the cell (6, 8 or 10 characters; the first 6 count); [] = invalid."""
        c = self.cell_xy(loc)
        if c is None or c[1] >= self.rows:
            return []
        x, y = c
        a, e = self.row_start[y], self.row_start[y + 1]
        if e <= a:
            return []
        p = self.roff + a
        n, p = self._varint(p)
        pos = 0
        for _ in range(n):
            skip, p = self._varint(p)
            ln, p = self._varint(p)
            cid, p = self._varint(p)
            pos += skip
            if x < pos:
                return []
            if x < pos + ln:
                return list(self.combos[cid])
            pos += ln
        return []


if __name__ == '__main__':
    if len(sys.argv) < 3:
        sys.exit('usage: itu_osm.py <itu_osm.bin> <locator> [...]')
    q = ItuOsm(sys.argv[1])
    for l in sys.argv[2:]:
        print(l, q.lookup(l))
