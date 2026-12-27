\set ON_ERROR_STOP on
SELECT last_success_at, now()-last_success_at AS age FROM public.jdih_siridum_sync WHERE id=1;
SELECT count(*) AS linked, count(*) FILTER(WHERE is_publish=1) AS marked_published FROM public.document WHERE siridum_id IS NOT NULL;
SELECT active,index_status,count(*) FROM public.jdih_siridum_state GROUP BY active,index_status ORDER BY active,index_status;
SELECT count(*) AS actually_public FROM public.jdih_public_document_ids p JOIN public.document d ON d.id=p.id WHERE d.siridum_id IS NOT NULL;
SELECT count(*) AS duplicate_source_ids FROM (SELECT siridum_id FROM public.document WHERE siridum_id IS NOT NULL GROUP BY siridum_id HAVING count(*)>1) x;
