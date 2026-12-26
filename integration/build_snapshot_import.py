"""Build private metadata-only SQL from exact original SIRIDUM dump. Standard library only."""
import argparse, hashlib, json, re
from pathlib import Path
HERE=Path(__file__).resolve().parent

def build(source, output, audit_only=False):
    raw=source.read_bytes().replace(b'\r\n',b'\n')
    found=re.findall(rb'^COPY (.*?) FROM stdin;\n(.*?)^\\\.\n',raw,re.M|re.S)
    blocks=dict(found)
    expected=json.loads((HERE/'snapshot-copy-sha256.json').read_text())
    if len(found)!=25 or len(blocks)!=25 or {k.decode():hashlib.sha256(v).hexdigest() for k,v in blocks.items()}!=expected:
        raise SystemExit('COPY blocks do not match the verified original SIRIDUM snapshot; no import file created.')
    def project(table, fields, count):
        [(header, data)]=[(h,d) for h,d in blocks.items() if h.startswith(('public.'+table+' (').encode())]
        names=header.decode().split('(',1)[1].rstrip(')').split(', ')
        indices=[names.index(f) for f in fields.split(', ')]
        rows=[]
        for line in data.splitlines():
            vals=line.split(b'\t')
            if len(vals)!=len(names): raise ValueError('Invalid COPY row width: '+table)
            rows.append(b'\t'.join(vals[i] for i in indices))
        assert len(rows)==count
        return b'\n'.join(rows)
    template=(HERE/'snapshot-import.template.sql').read_bytes()
    for name,table,count in [('TYPES','t_jenis_produk_hukum',18),('PRODUCTS','t_produk_hukum_lembaga',5175)]:
        dst='source_types' if name=='TYPES' else 'source_products'
        match=re.search(rb'COPY '+dst.encode()+rb' \((.*?)\) FROM stdin;',template)
        payload=project(table,match.group(1).decode(),count)
        template=template.replace(('@@'+name+'@@').encode(),payload)
    if b'@@' in template: raise ValueError('Unresolved placeholder')
    reconcile=(HERE/'snapshot-reconcile.sql').read_bytes()
    if audit_only:
        # TEMP COPYs only, no permanent writes, consistent snapshot, rollback at end.
        staging=template[template.index(b'CREATE TEMP TABLE source_types'):template.index(b'-- Preserve existing matching types.')]
        template=b"\\set ON_ERROR_STOP on\nBEGIN ISOLATION LEVEL REPEATABLE READ;\nSET LOCAL search_path=public,pg_catalog;\nSET LOCAL statement_timeout='120s';\n"+staging+b'\n'+reconcile+b'\nROLLBACK;\n'
    else:
        assert template.endswith(b'COMMIT;\n')
        template=template[:-len(b'COMMIT;\n')]+reconcile+b'\nCOMMIT;\n'
    output.parent.mkdir(parents=True,exist_ok=True)
    output.write_bytes(template)
    print('Verified 25 COPY blocks / 24,133 records; generated 5,175 document metadata rows and 18 source types. Mode:', 'audit' if audit_only else 'import')

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('source',type=Path);p.add_argument('output',type=Path);p.add_argument('--audit-only',action='store_true');a=p.parse_args();build(a.source,a.output,a.audit_only)
