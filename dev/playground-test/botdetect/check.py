import glob, json, os, sys
D = os.path.dirname(os.path.abspath(__file__)); bad = 0
for out in sorted(glob.glob(os.path.join(D, 'out-php*'))):
    p = os.path.join(out, 'bot.json')
    R = json.load(open(p, encoding='utf-8')) if os.path.exists(p) else []
    if not R: print(os.path.basename(out), 'KHÔNG CÓ KẾT QUẢ'); bad += 1; continue
    n = sum(1 for r in R if r[1])
    print(f'── {os.path.basename(out)}: {n}/{len(R)}')
    for name, good, d in R:
        if not good: bad += 1
        print(('   ✅ ' if good else '   ❌ ') + name + ('' if good else '  → ' + d))
print('FAIL', bad) if bad else print('ALL OK'); sys.exit(1 if bad else 0)
