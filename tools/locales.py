#!/usr/bin/env python3
"""Translations of the plugin (no external tool needed).

- Extracts the strings of the 'hourbank' domain from PHP and Twig files into locales/hourbank.pot.
- Checks that every locales/*.po translates all of them (exit code 1 if not).
- Compiles each .po into the .mo that GLPI loads.

Usage: python tools/locales.py   (from the plugin folder or anywhere)
"""
import ast
import re
import struct
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
STR = r"'((?:[^'\\]|\\.)*)'"
SINGLE = re.compile(r"(?<![\w$])(?:__|_x)\(\s*" + STR + r"\s*,\s*'hourbank'\s*\)")
PLURAL = re.compile(r"(?<![\w$])_n\(\s*" + STR + r"\s*,\s*" + STR + r"\s*,[^,()]+,\s*'hourbank'\s*\)")


def unq(s):
    return s.replace("\\'", "'").replace("\\\\", "\\")


def extract():
    singles, plurals = set(), {}
    for f in list(ROOT.rglob('*.php')) + list(ROOT.rglob('*.twig')):
        if 'tests' in f.parts:
            continue
        text = f.read_text(encoding='utf-8')
        singles.update(unq(m) for m in SINGLE.findall(text))
        for a, b in PLURAL.findall(text):
            plurals[unq(a)] = unq(b)
    return singles, plurals


def po_quote(s):
    return '"' + s.replace('\\', '\\\\').replace('"', '\\"').replace('\n', '\\n') + '"'


def parse_po(path):
    """Returns {msgid: str | [plural forms]} and the header."""
    entries, cur, key = [], {}, None
    for line in path.read_text(encoding='utf-8').splitlines() + ['']:
        line = line.strip()
        if not line:
            if cur:
                entries.append(cur)
            cur, key = {}, None
            continue
        if line.startswith('#'):
            continue
        m = re.match(r'(msgid_plural|msgid|msgstr(?:\[\d+\])?)\s+(".*")$', line)
        if m:
            key = m.group(1)
            cur[key] = ast.literal_eval(m.group(2))
        elif line.startswith('"') and key:
            cur[key] += ast.literal_eval(line)
    out, header = {}, ''
    for e in entries:
        mid = e.get('msgid', '')
        if mid == '':
            header = e.get('msgstr', '')
        elif 'msgid_plural' in e:
            out[mid] = (e['msgid_plural'], [e[k] for k in sorted(x for x in e if x.startswith('msgstr['))])
        else:
            out[mid] = e.get('msgstr', '')
    return out, header


def write_mo(path, entries, header):
    pairs = [(b'', header.encode('utf-8'))]
    for mid, val in entries.items():
        if isinstance(val, tuple):
            plural, forms = val
            pairs.append(((mid + '\0' + plural).encode('utf-8'), '\0'.join(forms).encode('utf-8')))
        else:
            pairs.append((mid.encode('utf-8'), val.encode('utf-8')))
    pairs.sort()
    n = len(pairs)
    ids = b''.join(k + b'\0' for k, _ in pairs)
    strs = b''.join(v + b'\0' for _, v in pairs)
    start = 7 * 4 + 16 * n
    ko, vo, off = [], [], 0
    for k, _ in pairs:
        ko += [len(k), start + off]
        off += len(k) + 1
    off2 = 0
    for _, v in pairs:
        vo += [len(v), start + len(ids) + off2]
        off2 += len(v) + 1
    data = struct.pack('<7I', 0x950412de, 0, n, 28, 28 + 8 * n, 0, 0)
    data += struct.pack(f'<{2 * n}I', *ko) + struct.pack(f'<{2 * n}I', *vo) + ids + strs
    path.write_bytes(data)


# Languages of GLPI (locales/*.mo of the core). When the user's language has no file,
# GLPI loads the plugin file of the SERVER default language (e.g. pt_BR) instead of
# English (Plugin::loadLang). An empty .mo per language keeps the English base texts.
GLPI_LANGS = """ar_IQ ar_SA ar_SY az_AZ be_BY bg_BG bn_BD ca_ES cs_CZ da_DK de_DE el_GR en_GB en_US eo
es_419 es_AR es_CL es_CO es_EC es_ES es_MX es_VE et_EE eu_ES fa_IR fi_FI fr_BE fr_CA fr_FR gl_ES he_IL
hi_IN hr_HR hu_HU id_ID is_IS it_IT ja_JP ka_GE km_KH kn ko_KR lt_LT lv_LV mk_MK mn_MN ms_MY nb_NO nl_BE
nl_NL nn_NO pl_PL pt_BR pt_PT ro_RO ru_RU sk_SK sl_SI sq_AL sr_RS sv_SE th_TH tr_TR uk_UA vi_VN zh_CN
zh_HK zh_TW""".split()


def main():
    singles, plurals = extract()
    pot = ['msgid ""', 'msgstr ""', '"Project-Id-Version: hourbank\\n"', '"Content-Type: text/plain; charset=UTF-8\\n"', '']
    for s in sorted(singles):
        pot += ['msgid ' + po_quote(s), 'msgstr ""', '']
    for a, b in sorted(plurals.items()):
        pot += ['msgid ' + po_quote(a), 'msgid_plural ' + po_quote(b), 'msgstr[0] ""', 'msgstr[1] ""', '']
    (ROOT / 'locales' / 'hourbank.pot').write_text('\n'.join(pot), encoding='utf-8')

    ok = True
    for po in sorted((ROOT / 'locales').glob('*.po')):
        entries, header = parse_po(po)
        missing = [s for s in sorted(singles | set(plurals)) if not entries.get(s)]
        unused = [s for s in entries if s not in singles and s not in plurals]
        if missing:
            ok = False
            print(f'{po.name}: MISSING {len(missing)}: ' + ' | '.join(missing))
        if unused:
            print(f'{po.name}: unused (kept): ' + ' | '.join(unused))
        write_mo(po.with_suffix('.mo'), {k: v for k, v in entries.items() if v}, header)
        print(f'{po.name}: {len(entries)} strings -> {po.with_suffix(".mo").name}')
    # Regional variants use the translation of the base language (fr_CA -> fr_FR, es_MX -> es_ES...).
    bases = {po.stem.split('_')[0]: po for po in (ROOT / 'locales').glob('*.po')}
    english = 0
    for lang in GLPI_LANGS:
        if (ROOT / 'locales' / f'{lang}.po').exists():
            continue
        base = bases.get(lang.split('_')[0])
        if base is not None:
            entries, header = parse_po(base)
            write_mo(ROOT / 'locales' / f'{lang}.mo', {k: v for k, v in entries.items() if v}, header)
            continue
        if True:
            write_mo(ROOT / 'locales' / f'{lang}.mo', {}, f'Language: {lang}\nContent-Type: text/plain; charset=UTF-8\n')
            english += 1
    print(f'{english} languages without translation -> English (empty .mo)')
    print(f'pot: {len(singles) + len(plurals)} strings')
    return 0 if ok else 1


if __name__ == '__main__':
    sys.exit(main())
