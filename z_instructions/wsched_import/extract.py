import zipfile, re, json, sys, html
def load(path, sheet_name):
    z = zipfile.ZipFile(path)
    wb = z.read('xl/workbook.xml').decode()
    rels = z.read('xl/_rels/workbook.xml.rels').decode()
    rid = {m.group(1): m.group(2) for m in re.finditer(r'<Relationship [^>]*?Id="([^"]+)"[^>]*?Target="([^"]+)"', rels)}
    rid.update({m.group(2): m.group(1) for m in re.finditer(r'<Relationship [^>]*?Target="([^"]+)"[^>]*?Id="([^"]+)"', rels)})
    target = None
    for m in re.finditer(r'<sheet [^>]*?name="([^"]+)"[^>]*?r:id="([^"]+)"', wb):
        if html.unescape(m.group(1)) == sheet_name:
            target = rid[m.group(2)]
    assert target, sheet_name
    target = target.lstrip('/')
    if not target.startswith('xl/'): target = 'xl/' + target
    def clean(x):
        x = re.sub(r'<rPh\b.*?</rPh>', '', x, flags=re.S)   # ふりがなを除く
        x = re.sub(r'<phoneticPr[^>]*/>', '', x)
        return html.unescape(re.sub(r'<[^>]+>', '', x))
    ss = [clean(m) for m in re.findall(r'<si>(.*?)</si>', z.read('xl/sharedStrings.xml').decode(), re.S)]
    x = z.read(target).decode()
    rows = {}
    for row in re.finditer(r'<row [^>]*?r="(\d+)"[^>]*>(.*?)</row>', x, re.S):
        rn = int(row.group(1)); cells = {}
        for c in re.finditer(r'<c r="([A-Z]+)\d+"([^>]*?)(?:/>|>(.*?)</c>)', row.group(2), re.S):
            body = c.group(3) or ''
            v = re.search(r'<v>(.*?)</v>', body, re.S)
            isv = re.search(r'<is>(.*?)</is>', body, re.S)
            if 't="s"' in c.group(2) and v: val = ss[int(v.group(1))]
            elif isv: val = clean(isv.group(1))
            elif v: val = html.unescape(v.group(1))
            else: continue
            val = val.replace('　', ' ').strip() if val else ''
            if val: cells[c.group(1)] = val
        if cells: rows[rn] = cells
    return rows

def records(rows):
    recs = []
    for rn in sorted(rows):
        if rn < 3: continue
        c = rows[rn]
        if 'A' in c or 'B' in c:
            recs.append({'row': rn, 'who': c.get('A',''), 'client': c.get('B',''), 'item': c.get('C',''), 'new': c.get('D','') == '★',
                         'sales': c.get('E',''), 'pages': c.get('F',''), 'note': c.get('G','')})
        elif recs:   # 続き行（品目・備考の追記）
            if 'C' in c: recs[-1]['item'] += '\n' + c['C']
            if 'G' in c: recs[-1]['note'] += ('\n' if recs[-1]['note'] else '') + c['G']
            if 'E' in c and not recs[-1]['sales']: recs[-1]['sales'] = c['E']
    return recs

base = '/home/w229/SunBwork/z_instructions/'
src = [('制作','26週間スケジュール_制作.xlsx','2026_1124-1127'),
       ('矢山G','26週間スケジュール_矢山G.xlsx','2026 1130-1204'),
       ('鈴木G','26週間スケジュール_鈴木G.xlsx','2026 1130-1204')]
out = []
for label, f, sh in src:
    for r in records(load(base+f, sh)):
        r['file'] = label; out.append(r)
json.dump(out, open(sys.argv[1], 'w'), ensure_ascii=False, indent=1)
from collections import Counter
print(len(out), 'records')
for k,v in sorted(Counter((r['file'], r['who']) for r in out).items()): print(k, v)
