import json, sys
rows = [json.loads(l) for l in open(sys.argv[1], encoding='utf-8')]
for r in rows:
    k, v = r['k'], r['v']
    if k == 'end': continue
    if k == 'page':
        flag = '' if (not v['exception'] and not v['AdsDefender']) else '  <<<'
        print(f"[{r['step']}] page {v['id']}: {v['bytes']}B exc={v['exception'] or '-'} AdsDefender={v['AdsDefender'] or '-'}{flag}")
        continue
    if k == 'open': continue
    s = json.dumps(v, ensure_ascii=False)
    print(f"[{r['step']}] {k}: {s[:1500]}")
