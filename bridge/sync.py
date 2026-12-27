"""Read approved SIRIDUM projection, upsert JDIH drafts, never write to SIRIDUM."""
import hashlib, os, re, shutil, subprocess, tempfile, time
from pathlib import Path
import psycopg
from psycopg.rows import dict_row

STORE = Path('/private-pdf')
STAGE = Path('/approved-input')
LIMIT = 40 * 1024 * 1024


def prepare_pdf(source_id, sha):
    if not sha:
        return None, 'metadata_only'
    if not re.fullmatch(r'[a-f0-9]{64}', sha):
        raise ValueError('Invalid PDF checksum')
    STORE.mkdir(parents=True, exist_ok=True)
    target = STORE / f'{source_id}-{sha}.pdf'
    src = target if target.is_file() else STAGE / f'{source_id}.pdf'
    if not src.is_file() or src.is_symlink() or src.stat().st_size > LIMIT:
        return None, 'pdf_unavailable'
    if src != target:
        with tempfile.NamedTemporaryFile(dir=STORE, delete=False) as tmp:
            temp = Path(tmp.name)
            try:
                with src.open('rb') as inp:
                    shutil.copyfileobj(inp, tmp)
                tmp.flush()
                if temp.stat().st_size > LIMIT or hashlib.sha256(temp.read_bytes()).hexdigest() != sha or not temp.read_bytes()[:5] == b'%PDF-':
                    return None, 'pdf_hash_mismatch'
                temp.chmod(0o644)
                os.replace(temp, target)
            finally:
                temp.unlink(missing_ok=True)
    if hashlib.sha256(target.read_bytes()).hexdigest() != sha:
        return None, 'pdf_hash_mismatch'
    try:
        output = subprocess.run(['pdftotext','-f','1','-l','200','-layout','-enc','UTF-8',str(target),'-'], capture_output=True, timeout=45, check=True).stdout
        text = output.decode('utf-8', errors='replace').replace('\x00','').strip(' \r\n\t')[:200000]
        return (text or None), ('indexed' if text.strip() else 'ocr_required')
    except (OSError, subprocess.SubprocessError):
        return None, 'extraction_failed'


def connect_source():
    return psycopg.connect(host=os.environ['SIRIDUM_HOST'], port=os.getenv('SIRIDUM_PORT','5432'),
      dbname=os.environ['SIRIDUM_DATABASE'], user=os.environ['SIRIDUM_USER'], password=os.environ['SIRIDUM_PASSWORD'],
      sslmode=os.getenv('SIRIDUM_SSLMODE','verify-full'), connect_timeout=8, row_factory=dict_row,
      options='-c default_transaction_read_only=on -c statement_timeout=30000')


def connect_target():
    return psycopg.connect(host='postgres', dbname=os.environ['DB_DATABASE'], user=os.environ['DB_USER'],
      password=os.environ['DB_PASSWORD'], connect_timeout=8, row_factory=dict_row)


def type_id(c,r):
    c.execute('SELECT document_type_id FROM jdih_siridum_type WHERE source_type_id=%s',(r['source_type_id'],))
    existing=c.fetchone()
    if existing: return existing['document_type_id']
    c.execute('SELECT id FROM document_type WHERE parent_id=1 AND (second_id=%s OR lower(trim(name))=lower(trim(%s))) ORDER BY (second_id=%s) DESC,id LIMIT 1',('siridum:'+str(r['source_type_id']),r['type_name'],'siridum:'+str(r['source_type_id'])))
    found=c.fetchone()
    if not found:
        c.execute('INSERT INTO document_type(second_id,parent_id,name,singkatan,status,integrasi,created_at,updated_at) VALUES(%s,1,%s,%s,\'Aktif\',1,now(),now()) RETURNING id',('siridum:'+str(r['source_type_id']),r['type_name'],r['type_short'] or r['type_name']))
        found=c.fetchone()
    c.execute('INSERT INTO jdih_siridum_type VALUES(%s,%s)',(r['source_type_id'],found['id']))
    return found['id']


def sync():
    with connect_source() as source:
        rows=source.execute('SELECT * FROM jdih_export.approved_documents ORDER BY source_id').fetchall()
    ids=[r['source_id'] for r in rows]
    if len(ids)!=len(set(ids)) or any(not r['title'] or not r['type_name'] for r in rows):
        raise ValueError('Source projection invalid')
    with connect_target() as target:
        c=target.cursor()
        c.execute('SELECT pg_try_advisory_xact_lock(57281012) AS locked')
        if not c.fetchone()['locked']: return
        c.execute("SELECT set_config('jdih.sync_worker','on',true)")
        c.execute('LOCK TABLE document_type IN SHARE ROW EXCLUSIVE MODE')
        for r in rows:
            c.execute('SELECT d.id,d.is_publish,s.revision,s.active,s.pdf_sha256,s.index_status FROM document d LEFT JOIN jdih_siridum_state s ON s.document_id=d.id WHERE d.siridum_id=%s FOR UPDATE OF d',(r['source_id'],))
            prev=c.fetchone()
            changed=not prev or prev['revision']!=r['revision'] or prev['pdf_sha256']!=r['pdf_sha256'] or not prev['active']
            if changed:
                dtype=type_id(c,r)
                legal={'berlaku':'Berlaku','tidak berlaku':'Tidak Berlaku'}.get((r['legal_status'] or '').lower().strip())
                values=(r['title'],r['number'],r['year'],r['enacted_on'],r['promulgated_on'],r['city'],dtype,r['type_name'],r['type_name'],r['type_short'] or r['type_name'],legal)
                if prev:
                    c.execute('UPDATE document SET judul=%s,nomor_peraturan=%s,tahun_terbit=%s,tanggal_penetapan=%s,tanggal_pengundangan=%s,tempat_terbit=%s,dokumen_type_id=%s,jenis_peraturan=%s,bentuk_peraturan=%s,singkatan_jenis=%s,status=%s,tipe_dokumen=1,is_publish=0,updated_at=now() WHERE id=%s RETURNING id',values+(prev['id'],))
                else:
                    c.execute('INSERT INTO document(judul,nomor_peraturan,tahun_terbit,tanggal_penetapan,tanggal_pengundangan,tempat_terbit,dokumen_type_id,jenis_peraturan,bentuk_peraturan,singkatan_jenis,status,siridum_id,tipe_dokumen,is_publish,created_at,updated_at,hit_see,hit_download,slug) VALUES(%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,1,0,now(),now(),0,0,%s) RETURNING id',values+(r['source_id'],'siridum-'+str(r['source_id'])))
                doc_id=c.fetchone()['id']
            else: doc_id=prev['id']
            if changed or prev['index_status'] in ('pdf_unavailable','pdf_hash_mismatch','extraction_failed'):
                text, status=prepare_pdf(r['source_id'],r['pdf_sha256'])
                c.execute('''INSERT INTO jdih_siridum_state(document_id,revision,pdf_sha256,active,last_seen_at,indexed_text,index_status) VALUES(%s,%s,%s,true,now(),%s,%s)
                ON CONFLICT(document_id) DO UPDATE SET revision=excluded.revision,pdf_sha256=excluded.pdf_sha256,active=true,last_seen_at=now(),indexed_text=excluded.indexed_text,index_status=excluded.index_status''',(doc_id,r['revision'],r['pdf_sha256'],text,status))
            else:
                c.execute('UPDATE jdih_siridum_state SET last_seen_at=now() WHERE document_id=%s',(doc_id,))
        c.execute('UPDATE jdih_siridum_state s SET active=false,indexed_text=NULL FROM document d WHERE d.id=s.document_id AND NOT (d.siridum_id=ANY(%s::bigint[]))',(ids,))
        c.execute('UPDATE document SET is_publish=0 WHERE siridum_id IS NOT NULL AND NOT (siridum_id=ANY(%s::bigint[])) AND is_publish IS DISTINCT FROM 0',(ids,))
        c.execute('UPDATE jdih_siridum_sync SET last_success_at=now() WHERE id=1')
    print(f'Sync OK: {len(rows)} source-approved records',flush=True)

if __name__=='__main__':
    import sys
    if '--once' in sys.argv: sync()
    else:
        while True:
            try: sync()
            except Exception as exc: print('Sync failed:',type(exc).__name__,flush=True) # avoid logging secrets/data
            time.sleep(60)
