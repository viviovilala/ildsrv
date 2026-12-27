import sys
from pathlib import Path
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'ai-service'))
from app.main import app
from fastapi.testclient import TestClient
c=TestClient(app)
D={'id':42,'title':'Peraturan pembayaran UKT','text':'Ketentuan umum untuk pengajuan permohonan.\fPasal 2 Pembayaran UKT dilakukan berdasarkan jadwal akademik resmi.','index_status':'indexed'}
def test_health(): assert c.get('/health').json()['mode']=='extractive'
def test_search():
    r=c.post('/api/ai/search',json={'query':'UKT','documents':[D]}).json()
    assert r['results'][0]['document_id']==42

def test_chat_page():
    r=c.post('/api/ai/chat',json={'query':'UKT','documents':[D]}).json()
    assert r['sources'][0]['page']==2 and r['sources'][0]['excerpt'] in D['text']

def test_summary():
    r=c.post('/api/ai/summary',json={'documents':[D]}).json()
    assert r['sources'] and all(x['excerpt'] in D['text'] for x in r['sources'])

def test_no_hallucination():
    assert c.post('/api/ai/chat',json={'query':'fasilitas kesehatan','documents':[D]}).json()['sources']==[]
    assert c.post('/api/ai/summary',json={'documents':[dict(D,text='',index_status='ocr_required')]}).json()['sources']==[]

def test_validation():
    assert c.post('/api/ai/summary',json={'documents':[D,D]}).status_code==422
    assert c.post('/api/ai/chat',json={'query':'a'*501,'documents':[D]}).status_code==422
    assert c.post('/api/ai/ocr').status_code==501
