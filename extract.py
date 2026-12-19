import re, html

data = open('page.html', encoding='utf-8', errors='replace').read()
i = data.find('id="technicaldebtphan"')
if i < 0:
    open('phan_debt.txt', 'w').write('ERROR: section technicaldebtphan not found. Page size: %d' % len(data))
else:
    j = data.find('</section>', i)
    sec = data[i:j] if j > 0 else data[i:i+400000]
    rows = re.findall(r'<tr[^>]*class="([^"]*)"[^>]*>(.*?)</tr>', sec, re.S)
    out = []
    for cls, row in rows:
        tds = re.findall(r'<td[^>]*>(.*?)</td>', row, re.S)
        if len(tds) < 3:
            continue
        strip = lambda s: html.unescape(re.sub(r'<[^>]+>', '', s)).strip()
        out.append('[%s] %s | line %s | %s' % (cls, strip(tds[0]), strip(tds[1]), strip(tds[2])))
    open('phan_debt.txt', 'w').write(chr(10).join(out))
    print('rows:', len(out))
