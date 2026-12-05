#!/usr/bin/env python3
"""Guideline 5 text checks for bin/wporg-check.sh: stale translations and free formats in the readme's Pro list.
Prints level|file|message lines. Usage: python3 -I bin/wporg-strings.py <plugin-dir>"""
import json, os, re, sys
d = sys.argv[1]
lang = os.path.join(d, 'languages')

def msgids(path):
    ids, cur, key = set(), None, None
    for line in open(path, encoding='utf-8'):
        line = line.rstrip('\n')
        m = re.match(r'^(msgctxt|msgid|msgid_plural|msgstr(?:\[\d+\])?) "(.*)"$', line)
        if m:
            if key == 'msgid' and cur is not None:
                ids.add(cur)
            key, cur = m.group(1), m.group(2)
        elif line.startswith('"') and key is not None:
            cur += line[1:-1]
        else:
            if key == 'msgid' and cur is not None:
                ids.add(cur)
            key, cur = None, None
    if key == 'msgid' and cur is not None:
        ids.add(cur)
    ids.discard('')
    return {bytes(i, 'utf-8').decode('unicode_escape').encode('latin-1').decode('utf-8') for i in ids}

pot = os.path.join(lang, '3d-viewer.pot')
if not os.path.isfile(pot):
    sys.exit()
known = msgids(pot)
for name in sorted(os.listdir(lang)):
    path = os.path.join(lang, name)
    rel = 'languages/' + name
    if re.match(r'3d-viewer-.+\.po$', name):
        stale = msgids(path) - known
        if stale:
            print(f'error|{rel}|{len(stale)} string(s) the code no longer has, e.g. "{sorted(stale)[0][:70]}". Run npm run i18n.')
    elif re.match(r'3d-viewer-.+-[0-9a-f]{32}\.json$', name):
        data = json.load(open(path, encoding='utf-8'))
        src = data.get('source', '')
        if not os.path.isfile(os.path.join(d, src)):
            print(f'error|{rel}|source {src} is not in the plugin; WordPress never loads this file')
        msgs = (data.get('locale_data', {}).get('messages', {}))
        stale = [k.split('\x04')[-1] for k in msgs if k and k.split('\x04')[-1] not in known]
        if stale:
            print(f'error|{rel}|{len(stale)} string(s) the code no longer has, e.g. "{stale[0][:70]}"')
for s in sorted(known):
    if re.search(r'\bunlock|\blocked\b|available (only )?(in|with) (the )?(premium|pro)\b|(premium|pro) version only|requires? (a )?(premium|pro)\b', s, re.I):
        print(f'warning|languages/3d-viewer.pot|User-facing string reads as gating: "{s[:80]}"')

# The readme's Pro list must not name a format free can upload (Utils::SUPPORTED_MIME_TYPES).
utils = open(os.path.join(d, 'inc/Helper/Utils.php'), encoding='utf-8').read()
block = re.search(r'SUPPORTED_MIME_TYPES\s*=\s*\[(.*?)\];', utils, re.S)
exts = set(re.findall(r"'([a-z0-9]+)'\s*=>", block.group(1))) if block else set()
readme = open(os.path.join(d, 'readme.txt'), encoding='utf-8').read()
pro = re.search(r'^### 3D Viewer Pro.*?(?=^###|^== )', readme, re.S | re.M)
if pro:
    named = sorted(e.upper() for e in exts if re.search(r'\b' + re.escape(e.upper()) + r'\b', pro.group(0)))
    if named:
        print(f'error|readme.txt|The Pro section names formats free supports: {", ".join(named)}')
