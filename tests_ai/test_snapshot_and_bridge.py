import importlib.util, sys, types, hashlib, re, json, os
from pathlib import Path
import pytest
ROOT=Path(__file__).resolve().parents[1]
def module(name,path):
    spec=importlib.util.spec_from_file_location(name,path);m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m);return m
@pytest.fixture
def bridge(monkeypatch,tmp_path):
    # DB driver stand-in only: these tests cover file handling, not PostgreSQL.
    pg=types.ModuleType('psycopg');rows=types.ModuleType('psycopg.rows');rows.dict_row=None
    monkeypatch.setitem(sys.modules,'psycopg',pg);monkeypatch.setitem(sys.modules,'psycopg.rows',rows)
    m=module('sync_under_test',ROOT/'bridge/sync.py');m.STORE=tmp_path/'cache';m.STAGE=tmp_path/'stage';m.STAGE.mkdir();m.STORE.mkdir()
    monkeypatch.setattr(m.subprocess,'run',lambda *a,**kw:types.SimpleNamespace(stdout=b'page one\fpage two'))
    return m

def test_cached_pdf_repaired(bridge):
    b=b'%PDF-1.4\nexample';sha=hashlib.sha256(b).hexdigest();target=bridge.STORE/f'1-{sha}.pdf';target.write_bytes(b'broken')
    (bridge.STAGE/'1.pdf').write_bytes(b)
    text,status=bridge.prepare_pdf(1,sha);assert target.read_bytes()==b and status=='indexed' and text=='page one\fpage two'

def test_reject_bad_hash(bridge):
    (bridge.STAGE/'1.pdf').write_bytes(b'%PDF-1.4\nwrong');assert bridge.prepare_pdf(1,'a'*64)==(None,'pdf_hash_mismatch');assert not list(bridge.STORE.iterdir())

def test_reject_symlink(bridge):
    f=bridge.STAGE/'original.pdf';f.write_bytes(b'%PDF-1.4');(bridge.STAGE/'1.pdf').symlink_to(f)
    assert bridge.prepare_pdf(1,hashlib.sha256(f.read_bytes()).hexdigest())==(None,'pdf_unavailable')

def test_reject_oversize_and_identity(bridge):
    bridge.LIMIT=8;(bridge.STAGE/'1.pdf').write_bytes(b'%PDF-1.4\nlong')
    assert bridge.prepare_pdf(1,'a'*64)==(None,'pdf_unavailable')
    with pytest.raises(ValueError):bridge.prepare_pdf('../1','a'*64)

def test_missing_checksum(bridge):assert bridge.prepare_pdf(1,None)==(None,'metadata_only')

def test_lock_before_source(bridge,monkeypatch):
    events=[]
    class Target:
        def __enter__(self):return self
        def __exit__(self,*a):pass
        def cursor(self):return self
        def execute(self,q,*a):events.append(q)
        def fetchone(self):return {'locked':False}
    monkeypatch.setattr(bridge,'connect_target',lambda:Target())
    monkeypatch.setattr(bridge,'connect_source',lambda:pytest.fail('source must not read without lock'))
    bridge.sync();assert len(events)==1 and 'advisory' in events[0]

def test_snapshot_tamper(tmp_path):
    m=module('builder',ROOT/'integration/build_snapshot_import.py');source=tmp_path/'tamper.sql';source.write_text('COPY bad FROM stdin;\n1\n\\.\n')
    out=tmp_path/'out.sql'
    with pytest.raises(SystemExit):m.build(source,out)
    assert not out.exists()

@pytest.mark.skipif(not os.getenv('SIRIDUM_TEST_DUMP'),reason='Private source dump not distributed')
def test_original_snapshot(tmp_path):
    m=module('builder_actual',ROOT/'integration/build_snapshot_import.py');src=Path(os.environ['SIRIDUM_TEST_DUMP']);out=tmp_path/'audit.sql';m.build(src,out,True)
    raw=out.read_bytes();assert raw.endswith(b'ROLLBACK;\n');assert b'INSERT INTO public.document' not in raw;assert b'metadata_different' in raw
    counts=[len(x.splitlines()) for x in re.findall(rb'^COPY .*? FROM stdin;\n(.*?)^\\\.\n',raw,re.M|re.S)];assert counts==[18,5175]
