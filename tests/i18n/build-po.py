"""Build languages/tablex-fa_IR.po from languages/tablex.pot and tests/i18n/fa_IR.py.

Usage: python tests/i18n/build-po.py   (run from the plugin root)
Fails if any msgid has no translation, or if placeholders differ.
"""
import os
import re
import sys

sys.path.insert(0, os.path.dirname(__file__))
from fa_IR import FA  # noqa: E402

BS = chr(92)  # backslash
QUOTE = chr(34)


def unescape(s):
    out, i = [], 0
    while i < len(s):
        if s[i] == BS and i + 1 < len(s):
            n = s[i + 1]
            out.append({'n': chr(10), 't': chr(9)}.get(n, n))
            i += 2
        else:
            out.append(s[i])
            i += 1
    return ''.join(out)


def escape(s):
    return s.replace(BS, BS + BS).replace(QUOTE, BS + QUOTE).replace(chr(10), BS + 'n')


def field(lines, name):
    """Return the joined, unescaped value of msgid/msgctxt (handles wrapped lines)."""
    val, on = None, False
    for ln in lines:
        if ln.startswith(name + ' '):
            val, on = ln[len(name) + 2:-1], True
        elif on and ln.startswith(QUOTE):
            val += ln[1:-1]
        else:
            on = False if val is not None else on
    return None if val is None else unescape(val)


pot = open('languages/tablex.pot', encoding='utf-8').read().strip()
blocks = pot.split(chr(10) * 2)
ph = re.compile(r'%(?:\d+\$)?[sd]')

header_lines = blocks[0].split(chr(10))
new_header = []
for ln in header_lines:
    if ln.startswith(QUOTE + 'Language-Team:'):
        ln = QUOTE + 'Language-Team: Persian' + BS + 'n' + QUOTE
    new_header.append(ln)
    if ln == 'msgstr ' + QUOTE + QUOTE:
        new_header.append(QUOTE + 'Language: fa_IR' + BS + 'n' + QUOTE)
        new_header.append(QUOTE + 'Plural-Forms: nplurals=1; plural=0;' + BS + 'n' + QUOTE)
out = [chr(10).join(new_header)]

missing, bad = [], []
for b in blocks[1:]:
    lines = b.split(chr(10))
    mid = field(lines, 'msgid')
    if mid is None:
        continue
    ctx = field(lines, 'msgctxt')
    key = (ctx + '||' if ctx else '') + mid
    tr = FA.get(key)
    if tr is None:
        missing.append(key)
        tr = ''
    elif sorted(ph.findall(mid)) != sorted(ph.findall(tr)):
        bad.append(key)
    kept = [ln for ln in lines if not ln.startswith('msgstr')]
    # Drop continuation lines that belonged to the old (empty) msgstr: none for POT entries.
    kept.append('msgstr ' + QUOTE + escape(tr) + QUOTE)
    out.append(chr(10).join(kept))

open('languages/tablex-fa_IR.po', 'w', encoding='utf-8', newline=chr(10)).write((chr(10) * 2).join(out) + chr(10))
print('entries', len(out) - 1, 'missing', len(missing), 'placeholder mismatches', len(bad))
for k in missing:
    print('MISSING:', k)
for k in bad:
    print('PLACEHOLDER:', k)
sys.exit(1 if missing or bad else 0)
