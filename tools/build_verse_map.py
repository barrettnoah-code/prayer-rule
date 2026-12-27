#!/usr/bin/env python3
"""Where each verse of the Douay-Rheims, Wycliffe and Brenton is in the King James:
data/verse-map.json, from data/bible-*.json.gz.   python3 tools/build_verse_map.py

translation => book => chapter => list, one for each verse shown: "chapter:verse" of the King
James ("NEH 2:3" when the book is another; "4:40+4:41" when it holds two), or 0 for none. Chapters numbered alike are left out. The Psalms are
matched as each file numbers them. Verses are matched by their words, in order.
"""
import gzip, json, re, sys
from pathlib import Path

data = Path(sys.argv[1]) if len(sys.argv) > 1 else Path(__file__).resolve().parent.parent / 'data'
load = lambda t: {b['code']: {c['n']: c['verses'] for c in b['chapters']} for b in json.load(gzip.open(data / f'bible-{t}.json.gz'))['books']}
PLAIN = set('the of and to in is that for he his i my me thou thy thee unto a be shall not with they them their him all hath have are as it which will was who you your on by but this we us our so had were ye from o'.split())
told = lambda s: frozenset(re.findall(r"[a-z']+", s.lower().replace('\u2019', "'"))) - PLAIN
kjv = load('kjv')
GAP, BAND = -.05, 60


def flat(chapters, code):
    return [(code, c, v[0], told(v[1])) for c, vs in sorted(chapters.items()) for v in vs]


def hebrew(n):
    if n <= 8 or n >= 148: parts = [(n, 1, 999)]
    else: parts = {9: [(9, 1, 999), (10, 1, 999)], 113: [(114, 1, 999), (115, 1, 999)], 114: [(116, 1, 9)], 115: [(116, 10, 999)],
                   146: [(147, 1, 11)], 147: [(147, 12, 999)]}.get(n, [(n + 1, 1, 999)])
    return [('PSA', h, v[0], told(v[1])) for h, a, z in parts for v in kjv['PSA'][h] if a <= int(re.match(r'\d+', v[0])[0]) <= z]


def like(x, y):
    a, b = x[3], y[3]
    s = len(a & b) / max(1, (len(a) * len(b)) ** .5) if a and b else 0
    return s + (.04 if x[1:3] == y[1:3] else 0)


def walk(a, b):
    """index in a => (index in b, how alike)"""
    n, m = len(a), len(b)
    if not n or not m: return {}
    slope, best, frm = m / n, [{0: 0.0}], []
    for j in range(1, BAND + 1): best[0][j] = j * GAP
    for i in range(1, n + 1):
        mid, row, f, up = int(i * slope), {}, {}, best[-1]
        for j in range(max(0, mid - BAND), min(m, mid + BAND) + 1):
            opts = []
            if j in up: opts.append((up[j] + GAP, 1))
            if j - 1 in row: opts.append((row[j - 1] + GAP, 2))
            if j and j - 1 in up: opts.append((up[j - 1] + like(a[i - 1], b[j - 1]), 0))
            if opts: row[j], f[j] = max(opts)
        best.append(row); frm.append(f)
    i, j, out = n, m, {}
    while i and j:
        k = frm[i - 1].get(j)
        if k is None: break
        if k == 0: out[i - 1] = (j - 1, like(a[i - 1], b[j - 1])); i, j = i - 1, j - 1
        elif k == 1: i -= 1
        else: j -= 1
    return out


def pairs(t, bible):
    for code, chapters in bible.items():
        if code == 'PSA':
            if t != 'wyc':
                for n in chapters:
                    if n <= 150: yield flat({n: chapters[n]}, code), hebrew(n)
            continue
        if t == 'brenton':
            if code == 'EZR':
                yield flat(chapters, code), flat(kjv['EZR'], 'EZR') + flat(kjv['NEH'], 'NEH'); continue
            if code in ('JER', 'PRO'):
                last = 24 if code == 'JER' else 23
                yield flat({c: v for c, v in chapters.items() if c <= last}, code), flat({c: v for c, v in kjv[code].items() if c <= last}, code)
                yield flat({c: v for c, v in chapters.items() if c > last}, code), []; continue
        if code in ('DAG', 'DAN'):
            three = flat({c: v for c, v in kjv['DAN'].items() if c <= 3}, 'DAN')
            at = next(i for i, x in enumerate(three) if x[1:3] == (3, '24'))
            tail = flat(kjv['SUS'], 'SUS') + flat(kjv['BEL'], 'BEL') if max(chapters) > 12 else []
            yield flat(chapters, code), three[:at] + flat(kjv['S3Y'], 'S3Y') + three[at:] + flat({c: v for c, v in kjv['DAN'].items() if c > 3}, 'DAN') + tail; continue
        if code == 'LJE': yield flat(chapters, code), flat({6: kjv['BAR'][6]}, 'BAR'); continue
        if code == 'ESG': yield flat(chapters, code), (flat(kjv['EST'], 'EST') if t == 'brenton' else flat(kjv['ESG'], 'ESG')); continue
        if code == 'EST' and max(chapters) > 10: yield flat(chapters, code), flat(kjv['EST'], 'EST') + flat(kjv['ESG'], 'ESG'); continue
        yield flat(chapters, code), flat(kjv.get(code, {}), code)


out, seen = {}, {}
for t in ('dra', 'wyc', 'brenton'):
    bible = load(t); count = [0, 0, 0]; res = {}
    for a, b in pairs(t, bible):
        got = walk(a, b)
        there = {(x[0], x[1], x[2]) for x in b}
        within = lambda p, q: len(p & q) >= 2 and len(p & q) / len(p) >= .5
        pair = {}
        for i in range(len(a)):
            j, s = got.get(i, (None, 0))
            ok = j is not None and s >= .12
            # few words in common, but the verses on both sides agree with it
            if j is not None and not ok:
                near = [got.get(i + d) for d in (-1, 1)]
                if all(k and k[0] == j + d and k[1] >= .12 for k, d in zip(near, (-1, 1))): ok = True
            if ok: pair[i] = [j]
        # verses in another order, and one that is part of another
        near = lambda i: [k for d in (-1, 1, -2, 2) for k in pair.get(i + d, [])[:1]]
        for i in [i for i in range(len(a)) if i not in pair]:
            around = {k + d for k in near(i) for d in (-2, -1, 0, 1, 2) if 0 <= k + d < len(b)}
            best = max(around, key=lambda k: len(a[i][3] & b[k][3]), default=None)
            if best is not None and within(a[i][3], b[best][3]): pair[i] = [best]
        used = {k for js in pair.values() for k in js}
        back = {js[0]: i for i, js in pair.items()}
        for j in [j for j in range(len(b)) if j not in used]:
            for i in [back[k] for k in (j - 1, j + 1) if k in back]:
                if within(b[j][3], a[i][3]): pair[i] = sorted(pair[i] + [j]); break
        for i, x in enumerate(a):
            to = [b[j][:3] for j in pair.get(i, [])]
            count[0 if to == [x[:3]] else 1 if to else 2] += 1
            res.setdefault(x[0], {}).setdefault(x[1], []).append('+'.join(f'{k[1]}:{k[2]}' if k[0] == x[0] else f'{k[0]} {k[1]}:{k[2]}' for k in to) or 0)
    for code, cs in res.items():
        for c in list(cs):
            if cs[c] == [f'{c}:{v[0]}' for v in bible[code][c]]: del cs[c]
    out[t] = {k: v for k, v in res.items() if v}
    print(t, 'alike, moved, none:', count, '| chapters kept:', sum(map(len, out[t].values())))
(data / 'verse-map.json').write_text(json.dumps(out, separators=(',', ':')))
