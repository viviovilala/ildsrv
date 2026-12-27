# JDIH live SIRIDUM bridge + AI MVP

**Basis:** `ildis(1).zip` (root `ildis/`). `ildsrv-main.zip` contains the same relevant application/AI starter source after line-ending normalization; neither includes the SIRIDUM website source. The earlier SIRIDUM SQL backup confirms source table names/columns but is not used as a live database. This is an overlay, not a replacement website or database dump. No credentials, source records, PDFs or copied SIRIDUM backup are in this package.

## Architecture / responsibility

SIRIDUM remains the system of record. SIRIDUM DB owner creates `jdih_export.approved_documents` and a reader role, then approves individual record revisions after confidentiality/legal review. Approval and validation are distinct: `is_valid=1` alone is not permission for public access. No source record, account, finance field, internal path or private attachment is automatically transferred. The worker pulls only approved metadata every 60 seconds and stores a local projection in JDIH's original `document` and `document_type`; stable `siridum_id` prevents duplicates. It does not write to SIRIDUM. Separate DBs retain original JDIH accounts/RBAC, news/CMS, surveys, visitor stats, catalog, related documents, local CRUD, member/sirkulasi and legislation-formation data. JDIH native verification is required to publish each new or changed projection. Source-owned metadata updates/deletion are handled in SIRIDUM, not JDIH; JDIH manages local classification/enrichment via existing related-data actions and publication. Source type changes require reviewing the type mapping table. The default mapping treats approved source products as catalog type 1, with their specific source type; approve only eligible legal documents, not all cooperation files.

A revoked, deleted or changed source revision disappears from the approved view and is unpublished after a successful sync. New revisions become drafts; no hard delete. If sync is older than 15 minutes, linked documents are hidden from public queries, AI, new source download endpoint and live feed. Existing local documents remain usable. Revocation is eventually consistent, not real-time; documents already downloaded by users or exported to external recipients cannot be recalled.

PDF transfer: a reviewed public copy must be placed by the operator in a directory outside webroot, as `<source_id>.pdf`. Approve with exact SHA256. The worker copies only matching PDF to its private named volume, verifies signature/hash and extracts up to 200 pages / 200,000 characters. Missing file is not fabricated. Scan/no text is flagged `ocr_required`; PDF may still be read if verified. No native JDIH PDF indexing yet, only native metadata search. Do not attach unreviewed internal files through old native upload routes. Legacy native upload and asset URLs must undergo a separate access audit before internet deployment. The new source PDF endpoint is gated; original file download action now checks public owner. Source private volume is not served as a static directory.

## A. Back up and install on existing local ILDIS

Use a test clone and test DB first. These steps assume existing working ILDIS with Docker Compose, `.env`, and database/migration history. **Never run `docker compose down -v`.** Do not import `siridum.backup` into the existing JDIH DB. If starting from fresh ILDIS dump, restore its own schema and reconcile migration history first; this package is not a fresh DB bootstrap installer. Existing legacy schema/migration incompatibility may still require DBA intervention. Back up local `.env` and uploads securely, and take a DB backup with your actual user/name, e.g. from CMD in project folder:

```
docker compose exec -T postgres pg_dump -U ildis -d ildis_v4 -Fc > ildis-before-bridge.dump
```

Store backup outside the project/webroot (the Dockerfile ignores dumps). Check exit status and verify restore in separate test DB. Use File Explorer to open the folder containing `docker-compose.yml`; type `cmd` in its address bar. From that CMD, use exact extraction path of repair ZIP, e.g.:

```
powershell -NoProfile -ExecutionPolicy Bypass -File "C:\path\JDIH_LIVE_BRIDGE\Apply-Bridge.ps1" -ProjectPath "%CD%"
```

The script copies only overlay files, backs up replaced files outside project, checks against the supplied two source variants and previous repair, and refuses unexpected edits. Review any conflicts before using `-AllowModified`. It does not change `.env` or database. Keep existing DB and Compose project name/volumes. Rebuild app and AI first:

```
docker compose -f docker-compose.yml -f docker-compose.bridge.yml config --quiet
docker compose -f docker-compose.yml -f docker-compose.bridge.yml up -d --build postgres app ai-service
docker compose -f docker-compose.yml -f docker-compose.bridge.yml ps
docker compose -f docker-compose.yml -f docker-compose.bridge.yml logs --tail=100 app ai-service
```

Startup migration stops on errors; diagnose rather than bypass. Prior repair source files are included (peraturan transaction/validation, RBAC targeted migration, true error status, cookie HTTP local, selected legacy migrations, Nginx and Docker protections). The legacy seed/classification migrations are intentionally no-op for new installations to prevent unverified seed content and enum failures; existing local records are retained. Other CRUD modules are retained, not exhaustively repaired/tested. Check `PUBLIC_DOMAIN=http://localhost:8080` for local HTTP; set HTTPS in production. Ensure project `.env` has correct existing DB credentials and cookie keys.

## B. On the existing SIRIDUM server (DBA)

Use real database name, host and role. Run `setup/01_siridum_export.sql` via `psql -U <owner> -d <siridum_db> -f ...`. This adds a schema/view/approval and reader role without changing existing source tables. Set password using interactive `\password jdih_reader` in psql. Require TLS with verified certificate, restricted `pg_hba.conf` IP/network and firewall. Review PUBLIC privileges on existing schemas/tables and role memberships; confirm this account cannot read base data or write anything. The source SQL is based on the provided 9.6 dump; compare with live schema before applying. If source DB remains PostgreSQL 9.6, plan supported-version upgrade separately. Do not expose DB to internet. For local test only, Docker Desktop uses `host.docker.internal` for a database on Windows host; `localhost` inside container refers to itself. Keep CA root certificate in approved-input directory as `root.crt` (verify-full). Set a reachable private DNS/IP matching the cert.

Review candidates as DBA:

```
SELECT source_id,type_name,title,number,year,revision FROM jdih_export.review_candidates ORDER BY source_id LIMIT 20;
```

Choose a single document approved for public distribution (including personal-data review). For metadata-only approval (CMD syntax):

```
psql -U <owner> -d <siridum_db> -v source_id=123 -v pdf_sha256= -f 02_approve_document.sql
```

Replace 123 with a reviewed actual ID. For approved PDF, use PowerShell `Get-FileHash "C:\path\123.pdf" -Algorithm SHA256`, stage as `123.pdf`, pass the exact hash with `-v pdf_sha256=<sha256>`. Revoke: `psql ... -v source_id=123 -f 03_revoke_document.sql`. A changed revision must be reviewed again. These are SQL operational workflows; no source web UI is supplied, so integration into source web approval UI requires its code/API.

## C. Connect local JDIH to SIRIDUM

Copy `setup/bridge.env.example` to a file named `jdih-bridge.env` in parent directory of JDIH (outside project); fill actual connection values. Create `siridum-approved-pdf` there, put CA and reviewed PDFs in it. Do not add source passwords to the main `.env` mounted by PHP. Compose uses separate env files and injects source credential only into worker. Use CMD from JDIH project:

```
docker compose --env-file .env --env-file ../jdih-bridge.env -f docker-compose.yml -f docker-compose.bridge.yml --profile siridum config --quiet
docker compose --env-file .env --env-file ../jdih-bridge.env -f docker-compose.yml -f docker-compose.bridge.yml --profile siridum run --rm siridum-sync python sync.py --once
docker compose --env-file .env --env-file ../jdih-bridge.env -f docker-compose.yml -f docker-compose.bridge.yml --profile siridum up -d --build siridum-sync
docker compose --env-file .env --env-file ../jdih-bridge.env -f docker-compose.yml -f docker-compose.bridge.yml --profile siridum logs --tail=100 siridum-sync
```

If run fails, check DNS/firewall/TLS/role/DB and migration first. On initial sync no approved rows is valid, not permission to import all. Use `setup/04_verify_jdih.sql` from psql against JDIH to validate sync. Native admin at `/backend/peraturan/index`; use existing Catatan Verifikasi action to publish; imported record can be viewed but source metadata cannot be updated/deleted from JDIH. Ordinary JDIH records still use original CRUD. Public page `/dokumen/peraturan`, detail, live feed `/feed/document.json` and `/feed/dokumen.json`, and AI `/site/tanya-ai` (redirects to `/ai/index`).

## D. AI protocol and roadmap

Current working MVP: source PDF -> validated checksum -> pdftotext -> local text state -> published-ID check -> PostgreSQL lexical retrieval (up to 8 documents) -> internal FastAPI rerank / extractive summary / question-related passages -> Yii checks source ID, page and substring -> links to original detail. PDF scan and insufficient evidence result in honest refusal to summarize. The front-end uses POST/CSRF and HTML escaping, and the AI has no public host port or external model API. Data sent to AI is limited to public documents. It is **lexical/extractive**, not BGE-M3 semantic search, not generative RAG. Native existing metadata are searchable; native PDF text, OCR and semantic retrieval still need integration. Max 200 pages / 200k characters means summaries may be incomplete. Add Nginx rate limit and resource limits before public access.

Upgrade protocol, not implemented in this package:
1. OCR (PaddleOCR/OCRmyPDF), scan sandbox and page confidence; use approved native documents too. Keep original hash, page ranges, OCR quality and content version. No public raw-upload endpoint.
2. Chunk by Pasal/Bab and page, store `document_id`, `siridum_id`, SHA256, version, page, visibility. BGE-M3 embeddings with pinned model revision, Qdrant or existing pgvector; hybrid keyword + vector retrieval, rerank. Rebuild index on version changes and delete/tombstone revoked chunks; enforce live visibility again at retrieval, generation, citation and download.
3. Local LLM or approved external provider only with approved public context; prompt treats documents as untrusted evidence, no tool execution or permission changes; constrain answer to provided evidence and include page/pasal citations, abstain if insufficient. Never expose SIRIDUM private data or credentials. Verify citation IDs/text at gateway. Test Indonesian legal terminology and conflicting/withdrawn regulations. Human review before production.
4. Keep full legal text, file and status sourced from original. AI summaries are nonauthoritative and distinguish current/revoked rules and unknown dates. No fabricated citations.

## E. Acceptance tests before production

- Source role can select approved view, cannot read base sensitive tables or insert/update. No approval -> zero new JDIH docs. Approve exactly one test doc -> one local draft; repeat sync -> no duplicate; update source revision -> unpublish; reapprove -> same ID draft; revoke -> hidden from detail/search/AI/download/feed. Stop worker 16 minutes -> linked docs hidden, native catalog still works. Confirm existing manually imported IDs from old patch are unpublished until approved.
- Publish via native Catatan Verifikasi; confirm listing/filter, detail slug, view count, PDF preview/download and feed. Missing/wrong hash PDF never visible. Scan PDF yields OCR warning. Verify metadata-only docs don't generate fake summaries. Test CSRF/authorization, invalid IDs, URL manipulation, and revoked PDF direct URL. Check old native static file and feed exports for access policy.
- Verify original backend login/RBAC, Create/Read/Update/Delete local Peraturan, Monografi, Artikel, Putusan, PUU, pengarang/subjek, relasi, berita/CMS, member/sirkulasi, survey/statistik, JDIHN feed and all original menus; run browser tests against test DB, check logs. AI errors should not stop normal catalog. No automatic publish of all SIRIDUM data.
- Verify source update, revoke, outage and recovery on LXC; use private network, TLS, backup/restore and restricted ports. If using Apache instead of Docker Nginx, add equivalent dynamic feed rewrites and deny bridge/private directories; not supplied/tested. No live DB, Docker or LXC was available in authoring environment, so deployment tests remain required.

Rollback: stop `siridum-sync` (and AI if desired); restore code backup and **matching pre-migration DB backup into test/new DB** before switching; never drop original DB or volumes. Preserve newly reviewed data if rolling back production; DBA reconciliation required. Keep source approval schema separate. Do not remove data via migration/down automatically.
