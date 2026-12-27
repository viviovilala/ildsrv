<?php
namespace frontend\controllers;

use Yii;
use common\components\SiridumPublic;
use frontend\models\Dokumen;
use yii\db\Query;
use yii\db\Expression;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;

/**
 * Legal AI front controller. Talks to the internal FastAPI service (hybrid FTS +
 * pgvector + RRF + Ollama) and falls back to a local lexical catalogue query when
 * the AI service or model is unavailable, so the site stays usable.
 */
class AiController extends Controller
{
    public function behaviors()
    {
        return ['verbs' => ['class' => VerbFilter::class, 'actions' => [
            'index' => ['GET', 'POST'], 'pdf' => ['GET'], 'recommendation' => ['GET'],
        ]]];
    }

    /**
     * Fixed-window admission control for the AI endpoints. Expensive operations
     * (chat / summarisation via local Ollama; hybrid retrieval for search) run
     * synchronously, so an anonymous client must not be able to drive arbitrary
     * concurrent inference.
     *
     * Identity boundary: endpoint mode + session id + client IP + authenticated
     * user id (or the shared anonymous principal). Yii's getUserIP()
     * only honours X-Forwarded-For when trusted proxies are configured; none are
     * configured here, so it falls back to REMOTE_ADDR (the nginx container),
     * which the client cannot spoof. Session ids are server-issued; a client that
     * drops its cookie shares the IP bucket, so cookie rotation cannot multiply the
     * budget, and clients behind the same NAT share one bucket.
     *
     * Algorithm: a fixed window of `$window` seconds starts at `window_start`. The
     * first `$max` admissions in that window are counted; once `attempt_count`
     * reaches `$max`, every further request in the same window is rejected until
     * the window expires, at which point the next request starts a new window at
     * count 1. The window is not slid per request, so the budget is a fixed-window
     * cap rather than a rolling one.
     *
     * Concurrency: the entire decision — insert, in-window increment, exhausted
     * marker, and rollover reset — is ONE conditional upsert. PostgreSQL evaluates
     * the ON CONFLICT ... DO UPDATE clause against the conflicting row under a row
     * lock, so N parallel requests cannot all observe count = max: exactly `max`
     * of them are admitted and the rest are rejected. A rejected request never
     * bumps a live counter for other requesters.
     *
     * The RETURNINGed attempt_count is the admission signal. Admitted paths return
     * the new count (>= 1). The reject path writes 0, which also marks the window
     * exhausted: the increment branch requires attempt_count > 0, so a rejected
     * request cannot accidentally re-open the budget mid-window. When the window
     * has expired the first branch wins and resets the counter to 1.
     *
     * Returns true when admitted, false when throttled.
     */
    private function throttleAi(string $mode): bool
    {
        static $limits = [
            'chat' => ['window' => 10, 'max' => 5],
            'summary' => ['window' => 10, 'max' => 5],
            // Search still hits the internal service synchronously, so give it a
            // generous but non-zero budget to blunt scripted bursts.
            'search' => ['window' => 10, 'max' => 30],
        ];
        $cfg = $limits[$mode] ?? $limits['search'];
        $now = time();
        $session = Yii::$app->session;
        $ip = Yii::$app->request->getUserIP() ?: '-';
        $userId = Yii::$app->user->isGuest ? 'guest' : (string) Yii::$app->user->getId();
        $identity = implode('|', [$session->getId() ?: '-', $ip, $userId]);
        $key = $mode . ':' . hash('sha256', $identity);

        // The RETURNED attempt_count is the signal: an admitted path yields >= 1,
        // and the reject path writes 0 (also marking the window exhausted, since
        // the increment branch requires attempt_count > 0).
        $sql = 'INSERT INTO {{%ai_rate_limit}} (throttle_key, last_attempt, attempt_count, window_start) '
             . 'VALUES (:key, :now, 1, :now) '
             . 'ON CONFLICT (throttle_key) DO UPDATE SET '
             . 'window_start = CASE WHEN {{%ai_rate_limit}}.window_start <= :cutoff THEN :now '
             . '    ELSE {{%ai_rate_limit}}.window_start END, '
             . 'attempt_count = CASE '
             // Expired window: start a fresh window at 1 (admit).
             . '    WHEN {{%ai_rate_limit}}.window_start <= :cutoff THEN 1 '
             // Live window with budget left: count this admission.
             . '    WHEN {{%ai_rate_limit}}.attempt_count > 0 '
             . '        AND {{%ai_rate_limit}}.attempt_count < :max '
             . '        THEN {{%ai_rate_limit}}.attempt_count + 1 '
             // Live window, exhausted (at ceiling or already marked): reject.
             . '    ELSE 0 END, '
             . 'last_attempt = :now '
             . 'RETURNING attempt_count';

        try {
            $count = Yii::$app->db->createCommand($sql, [
                ':key' => $key, ':now' => $now,
                ':cutoff' => $now - $cfg['window'], ':max' => $cfg['max'],
            ])->queryScalar();
            // A fresh insert, an in-window increment, or an expired reset all
            // return a positive count; only the exhausted-window path returns 0.
            return $count !== false && (int) $count > 0;
        } catch (\Throwable $e) {
            // Fail closed for every mode: if the admission decision cannot be
            // recorded, allowing unbounded inference (or an unbounded
            // retrieval request that still reaches the model-backed service) is
            // worse than refusing the request. The caller shows the same message
            // as a throttled request, and the upstream timeout does not apply
            // because no call is made.
            Yii::warning('ai_rate_limit unavailable (' . $mode . '): '
                . $e::class . ': ' . mb_substr($e->getMessage(), 0, 200), __METHOD__);
            return false;
        }
    }

    /** Internal JSON call to the AI service. */
    protected function api(string $path, array $payload, int $timeout = 130): ?array
    {
        $base = rtrim((string) getenv('JDIH_AI_URL'), '/');
        if ($base === '' || !function_exists('curl_init')) {
            return null;
        }
        // Release the PHP session file lock before waiting on synchronous LLM inference
        // so other browser tabs in the same session stay responsive.
        if (Yii::$app->has('session', true) && method_exists(Yii::$app->session, 'getIsActive') && Yii::$app->session->getIsActive()) {
            Yii::$app->session->close();
        }
        $ch = curl_init($base . $path);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Connection: close'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false || $code >= 500 || $code === 0) {
            return null;
        }
        $j = json_decode($raw, true);
        return is_array($j) ? $j : null;
    }

    /** Local lexical fallback over the public scope (works without Ollama). */
    private function localSearch(string $q, int $id = 0): array
    {
        $query = (new Query())->select([
                'document_id' => 'd.id', 'title' => 'd.judul', 'number' => 'd.nomor_peraturan',
                'year' => 'd.tahun_terbit', 'legal_status' => 'd.status',
                'type' => 'dt.name',
            ])->from(['d' => 'document'])
            ->leftJoin(['dt' => 'document_type'], 'dt.id=d.dokumen_type_id')
            ->where(['in', 'd.id', SiridumPublic::ids()]);
        if ($id > 0) {
            return $query->andWhere(['d.id' => $id])->limit(10)->all();
        }
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
        $stop = explode(' ', 'apa apakah yang dan di ke dari dalam untuk dengan pada oleh ini itu tentang bagaimana jelaskan ringkas rangkuman sebutkan');
        $tokens = array_slice(array_values(array_unique(array_filter($tokens, static function ($v) use ($stop) {
            return mb_strlen($v) >= 2 && !in_array($v, $stop, true);
        }))), 0, 12);
        if (!$tokens) {
            return [];
        }
        $ts = implode(' | ', $tokens);
        $vector = "to_tsvector('simple',concat_ws(' ',d.judul,d.nomor_peraturan,d.tahun_terbit,d.jenis_peraturan))";
        return $query->andWhere(new Expression("$vector @@ to_tsquery('simple', :ts)", [':ts' => $ts]))
            ->orderBy(new Expression("ts_rank_cd($vector,to_tsquery('simple', :ts)) DESC,d.id DESC", [':ts' => $ts]))
            ->limit(10)->all();
    }

    private function enrich(array $rows): array
    {
        foreach ($rows as &$r) {
            $r['url'] = ['/dokumen/view', 'id' => (int) $r['document_id']];
            $r['excerpt'] = (string) ($r['excerpt'] ?? '');
            $r['is_metadata_only'] = !empty($r['is_metadata_only']);
            $r['legal_status'] = $r['legal_status'] ?? null;
            $r['type'] = $r['type'] ?? null;
        }
        return $rows;
    }

    public function actionIndex($id = 0, $q = '')
    {
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        $request = Yii::$app->request;

        /*
         * Post/Redirect/Get (PRG) — fixes ERR_CACHE_MISS on refresh/back.
         * On POST we run the inference exactly once, stash the computed payload
         * in a one-shot session flash, and redirect to an equivalent GET URL.
         * The browser then renders the results from the GET response, so a
         * refresh/back/forward replays a cacheable GET instead of re-submitting
         * the POST (which previously triggered "form resubmission" and, after
         * navigation, ERR_CACHE_MISS). CSRF is still enforced by Yii on POST.
         */
        if ($request->isPost) {
            $postMode = (string) $request->post('mode', 'search');
            if (!in_array($postMode, ['search', 'chat', 'summary'], true)) {
                $postMode = 'search';
            }
            $postId = max(0, (int) $request->post('id', 0));
            $postQ = trim(mb_substr((string) $request->post('q', ''), 0, 500));

            // Server-side throttle before any expensive inference (see throttleAi()).
            if (!$this->throttleAi($postMode)) {
                Yii::$app->session->setFlash('jdih_ai_payload', [
                    'mode' => $postMode, 'id' => $postId, 'q' => $postQ,
                    'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar lalu coba lagi.',
                ]);
                return $this->redirect(array_filter([
                    '/ai/index',
                    'mode' => $postMode !== 'search' ? $postMode : null,
                    'id' => $postId ?: null,
                    'q' => $postQ !== '' ? $postQ : null,
                ]));
            }

            $computed = $this->runAi($postMode, $postId, $postQ);

            Yii::$app->session->setFlash('jdih_ai_payload', $computed);

            return $this->redirect(array_filter([
                '/ai/index',
                'mode' => $postMode !== 'search' ? $postMode : null,
                'id' => $postId ?: null,
                'q' => $postQ !== '' ? $postQ : null,
            ]));
        }

        // GET: prefer a one-shot PRG payload, otherwise fall back to query params.
        $payload = Yii::$app->session->getFlash('jdih_ai_payload');
        if (is_array($payload)) {
            $mode = $payload['mode'] ?? 'search';
            $id = (int) ($payload['id'] ?? 0);
            $q = (string) ($payload['q'] ?? '');
            $results = $payload['results'] ?? [];
            $answer = $payload['answer'] ?? null;
            $summary = $payload['summary'] ?? null;
            $error = $payload['error'] ?? null;
            $status = $payload['status'] ?? null;
            $meta = $payload['meta'] ?? null;
            $degraded = !empty($payload['degraded']);
        } else {
            $mode = (string) $request->get('mode', 'search');
            if (!in_array($mode, ['search', 'chat', 'summary'], true)) {
                $mode = 'search';
            }
            $id = max(0, (int) $id);
            $q = trim(mb_substr((string) $q, 0, 500));

            if (($q !== '' || $id > 0) && !$this->throttleAi($mode)) {
                $computed = [
                    'mode' => $mode, 'id' => $id, 'q' => $q,
                    'results' => [], 'answer' => null, 'summary' => null,
                    'error' => 'Terlalu banyak permintaan. Mohon tunggu sebentar lalu coba lagi.',
                    'status' => null, 'meta' => null, 'degraded' => false,
                ];
            } else {
                $computed = $this->runAi($mode, $id, $q);
            }
            $results = $computed['results'];
            $answer = $computed['answer'];
            $summary = $computed['summary'];
            $error = $computed['error'];
            $status = $computed['status'];
            $meta = $computed['meta'];
            $degraded = $computed['degraded'];
        }

        // Document context for the summary/chat scope banner.
        $current = null;
        if ($id) {
            $current = (new Query())->select(['id', 'judul', 'nomor_peraturan', 'tahun_terbit', 'status'])
                ->from('document')->where(['id' => $id])->andWhere(['in', 'id', SiridumPublic::ids()])->one();
            if ($mode !== 'search' && !$current) {
                throw new NotFoundHttpException('Dokumen tidak tersedia untuk publik.');
            }
        }

        // Canonical drops default/empty parameters (?id=0&q=).
        $canonical = ['/ai/index'];
        if ($mode !== 'search') {
            $canonical['mode'] = $mode;
        }
        if ($id) {
            $canonical['id'] = $id;
        }
        if ($q !== '') {
            $canonical['q'] = $q;
        }
        $this->view->params['canonical'] = Yii::$app->urlManager->createAbsoluteUrl($canonical);
        $this->view->registerMetaTag(['name' => 'twitter:url', 'content' => $this->view->params['canonical']], 'twitter:url');

        return $this->render('/site/tanya-ai', compact(
            'q', 'id', 'mode', 'results', 'answer', 'summary', 'error', 'status', 'meta', 'degraded', 'current'
        ));
    }

    /**
     * Runs a single AI operation (search/chat/summary) against the local
     * inference service, with the existing local-catalog fallback. Extracted
     * so both the PRG POST path and the plain GET path share identical logic.
     */
    private function runAi(string $mode, int $id, string $q): array
    {
        $out = [
            'mode' => $mode, 'id' => $id, 'q' => $q,
            'results' => [], 'answer' => null, 'summary' => null,
            'error' => null, 'status' => null, 'meta' => null, 'degraded' => false,
        ];

        if ($mode === 'summary') {
            if (!$id) {
                $out['error'] = 'Pilih dokumen terlebih dahulu untuk membuat ringkasan.';
            } else {
                $summary = $this->api('/api/ai/summary', ['document_id' => $id], 290);
                if ($summary === null) {
                    $out['error'] = 'Layanan AI tidak tersedia; ringkasan belum dapat dibuat.';
                } elseif (($summary['status'] ?? '') === 'not_found') {
                    $out['error'] = 'Dokumen tidak tersedia untuk publik.';
                } else {
                    $out['summary'] = $summary;
                    $out['status'] = $summary['status'] ?? null;
                }
            }
        } elseif ($mode === 'chat') {
            if ($q === '') {
                $out['error'] = 'Tuliskan pertanyaan terlebih dahulu.';
            } else {
                $last = (int) Yii::$app->session->get('jdih_ai_last', 0);
                if ($last >= time() - 2) {
                    $out['error'] = 'Terlalu banyak permintaan. Mohon tunggu sebentar.';
                } else {
                    Yii::$app->session->set('jdih_ai_last', time());
                    $answer = $this->api('/api/ai/chat', array_filter([
                        'query' => $q, 'document_id' => $id ?: null,
                    ]), 230);
                    if ($answer === null) {
                        $out['error'] = 'Layanan AI tidak tersedia; hasil katalog tetap dapat digunakan.';
                    } else {
                        $out['answer'] = $answer;
                        $out['status'] = $answer['status'] ?? null;
                        $out['meta'] = $answer['retrieval'] ?? null;
                        $out['degraded'] = !empty($answer['degraded']);
                    }
                }
            }
        } else { // search
            if ($q !== '' || $id) {
                $res = $this->api('/api/ai/search', array_filter([
                    'query' => $q, 'limit' => 10, 'document_id' => $id ?: null,
                ]), 60);
                if ($res !== null && isset($res['results'])) {
                    $out['results'] = $this->enrich($res['results']);
                    $out['status'] = $res['status'] ?? null;
                    $out['meta'] = $res['retrieval'] ?? null;
                    $out['degraded'] = !empty($res['degraded']);
                } else {
                    $out['results'] = $this->localSearch($q, $id);
                    $out['error'] = 'Layanan AI sedang tidak tersedia; menampilkan pencarian katalog lokal.';
                }
            }
        }

        return $out;
    }

    /** JSON related-document recommendation for a public document. */
    public function actionRecommendation($id, $limit = 5)
    {
        Yii::$app->response->format = \yii\web\Response::FORMAT_JSON;
        $base = rtrim((string) getenv('JDIH_AI_URL'), '/');
        if ($base === '') {
            return ['status' => 'unavailable', 'results' => []];
        }
        $url = $base . '/api/ai/recommendation?document_id=' . (int) $id . '&limit=' . max(1, min(10, (int) $limit));
        $ctx = stream_context_create(['http' => ['timeout' => 20]]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            return ['status' => 'unavailable', 'results' => []];
        }
        return json_decode($raw, true) ?: ['status' => 'unavailable', 'results' => []];
    }

    public function actionPdf($id, $inline = 0)
    {
        $id = (int) $id;
        // Restricted annexes (personal data) are never served through the AI
        // route, even when a SIRIDUM-side PDF exists: fail closed.
        $restricted = (new Query())->from('data_lampiran')
            ->where(['id_dokumen' => $id])
            ->andWhere(['OR',
                ['AND', ['not', ['akses_lampiran' => null]], ['<>', 'akses_lampiran', '']],
                ['AND', ['not', ['pembatasan_lampiran' => null]], ['<>', 'pembatasan_lampiran', '']],
            ])->exists();
        if ($restricted) {
            throw new NotFoundHttpException('PDF resmi belum tersedia.');
        }
        $path = SiridumPublic::file($id);
        if (!$path) {
            // Native ILDIS documents keep their original upload filename.
            $public = (new Query())->from('public.jdih_public_document_ids')->where(['id' => $id])->exists();
            $lampiran = $public ? (new Query())->select('dl.dokumen_lampiran')
                ->from(['dl' => 'public.data_lampiran'])->where(['dl.id_dokumen' => $id])
                ->andWhere(['OR', ['dl.akses_lampiran' => null], ['dl.akses_lampiran' => '']])
                ->andWhere(['OR', ['dl.pembatasan_lampiran' => null], ['dl.pembatasan_lampiran' => '']])
                ->scalar() : null;
            if ($lampiran) {
                $base = realpath(Yii::getAlias('@frontend/web/uploads/dokumen'));
                $candidate = $base ? realpath($base . DIRECTORY_SEPARATOR . basename((string) $lampiran)) : false;
                if ($base && $candidate && str_starts_with($candidate, $base . DIRECTORY_SEPARATOR) && is_file($candidate)) {
                    $path = $candidate;
                }
            }
        }
        if (!$path) {
            throw new NotFoundHttpException('PDF resmi belum tersedia.');
        }
        Yii::$app->response->headers->set('Cache-Control', 'no-store');
        if (!(int) $inline) {
            \common\components\DocumentCounter::recordDownload($id);
        }
        return Yii::$app->response->sendFile($path, 'dokumen-' . $id . '.pdf', [
            'mimeType' => 'application/pdf', 'inline' => (bool) $inline,
        ]);
    }
}
