<?php

use yii\helpers\Html;

/** @var string $yupiAvatarUrl YUPI mascot avatar for the Tanya AI launcher. */
$yupiAvatarUrl = $yupiAvatarUrl ?? '';
?>

<style>
/* =========================================================
   JDIH FOOTER — FINAL
   CSS DITEMPATKAN LANGSUNG DI FOOTER AGAR
   TIDAK BENTROK DENGAN CSS GLOBAL
   ========================================================= */

.jdih-footer {
    width: 100% !important;
    max-width: none !important;
    margin: 0 !important;
    padding: 44px 0 0 !important;
    background: #21451a !important;
    color: #d6dfd1 !important;
    display: block !important;
    position: relative !important;
    box-sizing: border-box !important;
}

.jdih-footer *,
.jdih-footer *::before,
.jdih-footer *::after {
    box-sizing: border-box !important;
}


/* =========================================================
   CONTAINER
   ========================================================= */

.jdih-footer > .container {
    width: calc(100% - 80px) !important;
    max-width: 1200px !important;
    margin: 0 auto !important;
    padding: 0 !important;
}


/* =========================================================
   3 KOLOM UTAMA
   ========================================================= */

.jdih-footer__content {
    width: 100% !important;
    max-width: 1200px !important;

    display: grid !important;

    grid-template-columns:
        minmax(0, 1.55fr)
        minmax(180px, 0.75fr)
        minmax(260px, 1fr) !important;

    column-gap: 70px !important;
    row-gap: 0 !important;

    align-items: start !important;
    justify-content: stretch !important;

    margin: 0 !important;
    padding: 0 !important;
}


/* =========================================================
   SEMUA KOLOM
   ========================================================= */

.jdih-footer__col {
    width: auto !important;
    max-width: none !important;
    min-width: 0 !important;
    margin: 0 !important;
    padding: 0 !important;
}


/* =========================================================
   KOLOM 1
   ========================================================= */

.jdih-footer__col--primary {
    grid-column: auto !important;
    grid-row: auto !important;
}


/* =========================================================
   LOGO
   ========================================================= */

.jdih-footer__logo {
    display: flex !important;
    align-items: center !important;
    width: 100% !important;
    margin: 0 0 14px !important;
    padding: 0 !important;
}

/* Emblems only: the PNG's wordmark (x >= 208) is dark green on a transparent
   ground and vanishes on this footer, so the box is clipped at 208/223. */
.jdih-footer__emblem {
    display: block;
    flex: 0 0 auto;
    overflow: hidden;
    width: 124px;
    height: 26px;
}

.jdih-footer__logo-img {
    display: block !important;
    width: 124px !important;
    max-width: none !important;
    height: 26px !important;
    object-fit: cover !important;
    object-position: left center !important;
}

.jdih-footer__wordmark {
    display: flex;
    flex-direction: column;
    justify-content: center;
    min-width: 0;
    margin-left: 10px;
    padding-left: 10px;
    border-left: 1px solid rgba(214, 223, 209, .35);
    line-height: 1.15;
}

.jdih-footer__wordmark strong {
    color: #F5F2E8 !important;
    font-family: Georgia, "Times New Roman", serif !important;
    font-size: 19px !important;
    font-weight: 700 !important;
    letter-spacing: .02em;
}

.jdih-footer__wordmark small {
    margin-top: 2px;
    color: #D4AE52 !important;
    font-family: Arial, Helvetica, sans-serif !important;
    font-size: 10.5px !important;
    letter-spacing: .02em;
    white-space: nowrap;
}


/* =========================================================
   DESKRIPSI
   ========================================================= */

.jdih-footer__desc {
    width: 100% !important;
    max-width: 500px !important;

    margin: 0 0 12px !important;
    padding: 0 !important;

    color: #d6dfd1 !important;
    font-family: Arial, Helvetica, sans-serif !important;
    font-size: 14px !important;
    font-weight: 400 !important;
    line-height: 1.6 !important;
}


/* =========================================================
   SOCIAL MEDIA
   ========================================================= */

.jdih-footer__social {
    display: flex !important;
    align-items: center !important;
    justify-content: flex-start !important;

    width: 100% !important;

    gap: 9px !important;
    margin: 0 !important;
    padding: 0 !important;
}

.jdih-footer__social-link {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;

    width: 44px !important;
    height: 44px !important;
    min-width: 44px !important;
    max-width: 44px !important;

    padding: 0 !important;

    border: 1px solid rgba(214, 223, 209, 0.45) !important;
    border-radius: 50% !important;

    background: transparent !important;
    color: #d6dfd1 !important;

    font-size: 15px !important;
    line-height: 1 !important;

    text-decoration: none !important;
    transition: all .2s ease !important;
}

.jdih-footer__social-link:hover {
    background: #f5cf57 !important;
    border-color: #f5cf57 !important;
    color: #21451a !important;
    transform: translateY(-2px) !important;
}


/* =========================================================
   JUDUL KOLOM
   ========================================================= */

.jdih-footer__heading {
    display: block !important;

    margin: 0 0 14px !important;
    padding: 0 !important;

    color: #f5cf57 !important;

    font-family:
        Georgia,
        "Times New Roman",
        serif !important;

    font-size: 22px !important;
    font-weight: 700 !important;
    line-height: 1.25 !important;
}


/* =========================================================
   TAUTAN
   ========================================================= */

.jdih-footer__list {
    display: flex !important;
    flex-direction: column !important;

    gap: 9px !important;

    width: 100% !important;

    margin: 0 !important;
    padding: 0 !important;

    list-style: none !important;
}

.jdih-footer__list li {
    display: block !important;

    width: 100% !important;

    margin: 0 !important;
    padding: 0 !important;
}

.jdih-footer__list a {
    display: inline-block !important;

    margin: 0 !important;
    padding: 0 !important;

    color: #d6dfd1 !important;

    font-family: Arial, Helvetica, sans-serif !important;
    font-size: 14px !important;
    line-height: 1.5 !important;

    text-decoration: none !important;

    transition: color .2s ease !important;
}

.jdih-footer__list a:hover {
    color: #f5cf57 !important;
}


/* =========================================================
   KONTAK
   ========================================================= */

.jdih-footer__contact {
    width: 100% !important;
    margin: 0 !important;
    padding: 0 !important;
}

.jdih-footer__contact-item {
    display: flex !important;
    align-items: flex-start !important;

    width: 100% !important;

    gap: 12px !important;

    margin: 0 0 15px !important;
    padding: 0 !important;

    color: #d6dfd1 !important;

    font-family: Arial, Helvetica, sans-serif !important;
    font-size: 14px !important;
    line-height: 1.55 !important;
}

.jdih-footer__contact-item:last-child {
    margin-bottom: 0 !important;
}

.jdih-footer__contact-item > i {
    display: block !important;

    flex: 0 0 18px !important;

    width: 18px !important;
    min-width: 18px !important;

    margin-top: 2px !important;

    color: #f5cf57 !important;

    font-size: 16px !important;
    line-height: 1 !important;
}

.jdih-footer__contact-item p {
    display: block !important;

    min-width: 0 !important;
    width: auto !important;

    margin: 0 !important;
    padding: 0 !important;

    color: #d6dfd1 !important;

    overflow-wrap: break-word !important;
}

.jdih-footer__contact-item a {
    color: #d6dfd1 !important;
    text-decoration: none !important;
}

.jdih-footer__contact-item a:hover {
    color: #f5cf57 !important;
}


/* =========================================================
   COPYRIGHT
   ========================================================= */

.jdih-footer__bottom {
    display: block !important;

    width: 100% !important;

    margin: 30px 0 0 !important;
    padding: 16px 0 18px !important;

    border-top:
        1px solid rgba(255, 255, 255, 0.14) !important;

    text-align: left !important;
}

.jdih-footer__copyright {
    display: block !important;

    margin: 0 !important;
    padding: 0 !important;

    color: #d6dfd1 !important;

    font-family: Arial, Helvetica, sans-serif !important;
    font-size: 13px !important;
    font-weight: 400 !important;
    line-height: 1.5 !important;

    opacity: .9 !important;
}


/* =========================================================
   AI BUTTON
   ========================================================= */

/* Floating action stack (right-bottom): back-to-top + Tanya AI FAB share a
   vertical column so they never overlap each other or page content (req P1).
   The accessibility widget stays on the left-bottom; all three keep clear of
   the detail metadata panel and PDF toolbar. */

/* Tanya AI launcher: YUPI mascot + label. Desktop keeps the visible label;
   below 700px it becomes a 44x44 circle with the accessible name
   "Buka Tanya AI" (aria-label) and the label hidden visually only. */
.jdih-ai-float {
    position: fixed !important;

    right: calc(24px + env(safe-area-inset-right, 0px)) !important;
    /* `--jdih-ai-float-lift` is raised by the footer script when the footer is
       on screen, so the launcher slides above the footer instead of covering
       its text. `bottom` is not transitioned, so the lift is applied at once. */
    bottom: calc(74px + env(safe-area-inset-bottom, 0px) + var(--jdih-ai-float-lift, 0px)) !important;

    z-index: 9997 !important;

    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;

    gap: 8px !important;

    min-height: 48px !important;

    padding: 0 18px 0 12px !important;

    border: 0 !important;
    border-radius: 999px !important;

    background: var(--jdih-gold-400, #f5cf57) !important;
    color: var(--jdih-green-900, #21451a) !important;

    font-family: Inter, Arial, Helvetica, sans-serif !important;
    font-size: 14.5px !important;
    font-weight: 700 !important;

    text-decoration: none !important;

    box-shadow: 0 8px 24px rgba(0, 0, 0, .16) !important;

    transition:
        transform .2s ease,
        box-shadow .2s ease !important;
}

.jdih-ai-float__mascot {
    display: block;
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: #fff;
    object-fit: contain;
}

/* Shown only if the mascot image fails to load (text fallback). */
.jdih-ai-float__fallback {
    display: none;
}

.jdih-ai-float__label {
    white-space: nowrap;
}

.jdih-ai-float:hover {
    color: var(--jdih-green-900, #21451a) !important;
    text-decoration: none !important;
    transform: translateY(-2px) !important;

    box-shadow:
        0 12px 28px rgba(0, 0, 0, .22) !important;
}

.jdih-ai-float:focus-visible {
    outline: 3px solid #ffffff !important;
    outline-offset: 3px !important;
    box-shadow: 0 0 0 6px var(--jdih-green-700, #174B2B) !important;
}

.jdih-ai-float i {
    font-size: 16px !important;
}


/* =========================================================
   TABLET
   ========================================================= */

@media (max-width: 900px) {

    .jdih-footer {
        padding-top: 42px !important;
    }

    .jdih-footer > .container {
        width: calc(100% - 48px) !important;
        max-width: none !important;
    }

    .jdih-footer__content {
        grid-template-columns:
            minmax(0, 1.2fr)
            minmax(170px, .8fr)
            minmax(220px, 1fr) !important;

        column-gap: 35px !important;
    }

    .jdih-footer__logo-img {
        width: 185px !important;
    }

    .jdih-footer__desc {
        max-width: 420px !important;
        font-size: 13px !important;
    }

    .jdih-footer__heading {
        font-size: 20px !important;
    }

    .jdih-footer__list a,
    .jdih-footer__contact-item {
        font-size: 13px !important;
    }
}


/* =========================================================
   MOBILE
   ========================================================= */

@media (max-width: 700px) {

    .jdih-footer {
        padding-top: 38px !important;
    }

    .jdih-footer > .container {
        width: calc(100% - 36px) !important;
    }

    .jdih-footer__content {
        display: grid !important;

        grid-template-columns: 1fr 1fr !important;

        column-gap: 25px !important;
        row-gap: 32px !important;
    }

    .jdih-footer__col--primary {
        grid-column: 1 / -1 !important;
    }

    .jdih-footer__desc {
        max-width: 600px !important;
    }

    .jdih-footer__bottom {
        margin-top: 30px !important;
    }

}


/* =========================================================
   FLOATING TANYA AI CONTROL
   The icon-only circle starts at 900px, not 700px. Between 701px and
   900px the labelled pill (about 127px wide) floated over the third
   statistic tile, which is a three-column grid until 700px, so the
   mascot sat on top of the tile icon. Collapsing to a 44x44 circle here
   keeps the control clear of the content and keeps a full touch target.
   ========================================================= */

@media (max-width: 900px) {

    .jdih-ai-float {
        right: calc(16px + env(safe-area-inset-right, 0px)) !important;
        /* Clear the 44px back-to-top control above it (44 + 22 + gap).
           88px also keeps the circle above the "Lihat Detail" button at the
           bottom of a catalogue card, which would otherwise be clipped. */
        bottom: calc(88px + env(safe-area-inset-bottom, 0px) + var(--jdih-ai-float-lift, 0px)) !important;
        min-height: 44px !important;
        /* Circle: 44x44 touch target; the word label is not shown and the
           aria-label "Buka Tanya AI" names the control for everyone. */
        width: 44px !important;
        height: 44px !important;
        padding: 0 !important;
        gap: 0 !important;
        max-width: none !important;
        align-self: flex-end !important;
        justify-self: end !important;
    }

    .jdih-ai-float__label {
        display: none !important;
    }

    .jdih-ai-float__mascot {
        width: 26px;
        height: 26px;
    }

    .jdih-ai-float i {
        font-size: 18px !important;
    }
}


/* =========================================================
   SMALL MOBILE
   ========================================================= */

@media (max-width: 480px) {

    .jdih-footer > .container {
        width: calc(100% - 32px) !important;
    }

    .jdih-footer__content {
        grid-template-columns: 1fr !important;
        row-gap: 28px !important;
    }

    .jdih-footer__col--primary {
        grid-column: auto !important;
    }

    .jdih-footer__logo-img {
        width: 180px !important;
    }

    .jdih-footer__bottom {
        text-align: center !important;
    }

    .jdih-ai-float {
        right: calc(12px + env(safe-area-inset-right, 0px)) !important;
        bottom: calc(80px + env(safe-area-inset-bottom, 0px) + var(--jdih-ai-float-lift, 0px)) !important;
        padding: 0 !important;
    }
}
</style>


<footer class="jdih-footer" role="contentinfo">

    <div class="container">

        <div class="jdih-footer__content">


            <!-- =================================================
                 KOLOM 1 — INFORMASI JDIH
            ================================================== -->

            <div class="jdih-footer__col jdih-footer__col--primary">

                <div class="jdih-footer__logo">

                    <?php /* The official PNG pairs colored emblems with a dark-green
                             wordmark that disappears on the forest-green footer.
                             Show the emblems unchanged (clipped at their right edge,
                             x=208 of 223) and set the wordmark as ivory text. */ ?>
                    <span class="jdih-footer__emblem" aria-hidden="true">
                        <?= Html::img(
                            '@web/images/upnvjt-logo-yellow.png',
                            ['class' => 'jdih-footer__logo-img', 'alt' => '']
                        ) ?>
                    </span>
                    <span class="jdih-footer__wordmark">
                        <strong>JDIH</strong>
                        <small>UPN Veteran Jawa Timur</small>
                    </span>
                    <span class="visually-hidden">JDIH UPN "Veteran" Jawa Timur</span>

                </div>


                <p class="jdih-footer__desc">
                    Portal Jaringan Dokumentasi dan Informasi Hukum UPN
                    "Veteran" Jawa Timur sebagai sarana pelayanan informasi
                    hukum yang terpadu, akurat, dan mudah diakses.
                </p>


                <div class="jdih-footer__social">

                    <?= Html::a(
                        '<i class="bi bi-facebook" aria-hidden="true"></i>',
                        'https://facebook.com',
                        [
                            'class' => 'jdih-footer__social-link',
                            'target' => '_blank',
                            'rel' => 'noopener noreferrer',
                            'aria-label' => 'Facebook',
                        ]
                    ) ?>

                    <?= Html::a(
                        '<i class="bi bi-twitter" aria-hidden="true"></i>',
                        'https://twitter.com',
                        [
                            'class' => 'jdih-footer__social-link',
                            'target' => '_blank',
                            'rel' => 'noopener noreferrer',
                            'aria-label' => 'Twitter',
                        ]
                    ) ?>

                    <?= Html::a(
                        '<i class="bi bi-linkedin" aria-hidden="true"></i>',
                        'https://linkedin.com',
                        [
                            'class' => 'jdih-footer__social-link',
                            'target' => '_blank',
                            'rel' => 'noopener noreferrer',
                            'aria-label' => 'LinkedIn',
                        ]
                    ) ?>

                    <?= Html::a(
                        '<i class="bi bi-youtube" aria-hidden="true"></i>',
                        'https://youtube.com',
                        [
                            'class' => 'jdih-footer__social-link',
                            'target' => '_blank',
                            'rel' => 'noopener noreferrer',
                            'aria-label' => 'YouTube',
                        ]
                    ) ?>

                </div>

            </div>


            <!-- =================================================
                 KOLOM 2 — TAUTAN CEPAT
            ================================================== -->

            <div class="jdih-footer__col">

                <h3 class="jdih-footer__heading">
                    Tautan Cepat
                </h3>

                <ul class="jdih-footer__list">

                    <li>
                        <?= Html::a(
                            'JDIHN',
                            'https://jdihn.go.id',
                            [
                                'target' => '_blank',
                                'rel' => 'noopener noreferrer',
                            ]
                        ) ?>
                    </li>

                    <li>
                        <?= Html::a(
                            'UPN Veteran Jatim',
                            'https://upnjatim.ac.id',
                            [
                                'target' => '_blank',
                                'rel' => 'noopener noreferrer',
                            ]
                        ) ?>
                    </li>

                    <li>
                        <?= Html::a(
                            'Kontak Kami',
                            ['/site/kontak']
                        ) ?>
                    </li>

                    <li>
                        <?= Html::a(
                            'Peta Situs',
                            ['/sitemap']
                        ) ?>
                    </li>

                </ul>

            </div>


            <!-- =================================================
                 KOLOM 3 — KONTAK
            ================================================== -->

            <div class="jdih-footer__col">

                <h3 class="jdih-footer__heading">
                    Kontak
                </h3>

                <div class="jdih-footer__contact">

                    <div class="jdih-footer__contact-item">

                        <i
                            class="bi bi-geo-alt"
                            aria-hidden="true"
                        ></i>

                        <p>
                            Jl. Raya Rungkut Madya,<br>
                            Gunung Anyar, Surabaya,<br>
                            Jawa Timur 60294
                        </p>

                    </div>


                    <div class="jdih-footer__contact-item">

                        <i
                            class="bi bi-telephone"
                            aria-hidden="true"
                        ></i>

                        <p>
                            +62 (031) 870 6369
                        </p>

                    </div>


                    <div class="jdih-footer__contact-item">

                        <i
                            class="bi bi-envelope"
                            aria-hidden="true"
                        ></i>

                        <p>

                            <?= Html::a(
                                'humas@upnjatim.ac.id',
                                'mailto:humas@upnjatim.ac.id'
                            ) ?>

                        </p>

                    </div>

                </div>

            </div>

        </div>


        <!-- =================================================
             COPYRIGHT
        ================================================== -->

        <div class="jdih-footer__bottom">

            <p class="jdih-footer__copyright">
                &copy; 2026 JDIH UPN Veteran Jawa Timur.
                All Rights Reserved.
            </p>

        </div>

    </div>

</footer>


<!-- =========================================================
     TANYA AI JDIH
========================================================= -->

<?php
// Hide the floating Tanya AI widget on the AI page itself to avoid a
// duplicate self-referential control (requirement 19.13).
// NOTE: the public Tanya AI page is served by the `ai` module/controller
// (`ai/index`), reachable via the /site/tanya-ai URL alias.
$__ctrl = Yii::$app->controller;
// Also hide it on the document detail page: it is a fixed bottom-right FAB
// (z-index 1020) that sits on top of the "Lihat Ringkasan" link in the
// Informasi Detail sidebar while scrolling. That page already has its own
// "Lihat Ringkasan AI" action in the hero, so the floating control is redundant.
$onAiPage = ($__ctrl->id === 'ai')
    || ($__ctrl->id === 'site' && $__ctrl->action->id === 'tanya-ai')
    || ($__ctrl->id === 'dokumen' && $__ctrl->action->id === 'view');
if (!$onAiPage): ?>
<?= Html::a(
    '<img class="jdih-ai-float__mascot" src="' . Html::encode($yupiAvatarUrl) . '" alt="" width="28" height="28" decoding="async" onerror="this.style.display=\'none\'">'
        . '<i class="bi bi-stars jdih-ai-float__fallback" aria-hidden="true"></i>'
        . '<span class="jdih-ai-float__label">Tanya AI</span>',
    ['/site/tanya-ai'],
    [
        'class' => 'jdih-ai-float',
        // The visible label names the control on desktop; the aria-label makes
        // the icon-only mobile circle announce the same name.
        'aria-label' => 'Buka Tanya AI',
    ]
) ?>
<?php endif; ?>


<?php
// Keep the fixed Tanya AI launcher clear of the footer. It is the only public
// entry point to Tanya AI (the header menu has no link to it), so it is moved
// above the footer rather than hidden. On short pages -- such as the 404/410
// error page -- the footer is already on screen at load and the 44x44 circle
// used to sit on top of the footer description at 390x844.
$this->registerJs(<<<'JS'
(function () {
    var fab = document.querySelector('.jdih-ai-float');
    var footer = document.querySelector('.jdih-footer');
    if (!fab || !footer) return;

    var GAP = 12;
    var raf = 0;

    // Raise the launcher just enough that its bottom edge sits GAP above the
    // footer's top edge, whenever the footer is on screen. The lift is a CSS
    // custom property consumed by `bottom`, so it is not affected by the
    // button's transform transition or its :hover transform.
    function place() {
        raf = 0;
        fab.style.removeProperty('--jdih-ai-float-lift');

        var top = footer.getBoundingClientRect().top;
        var vh = window.innerHeight || document.documentElement.clientHeight;
        if (top >= vh) return; // footer is still below the fold

        var box = fab.getBoundingClientRect();
        var lift = box.bottom - top + GAP;
        if (lift <= 0) return;

        // Never push the control off the top of the viewport.
        var maxLift = Math.max(0, box.top - GAP);
        fab.style.setProperty('--jdih-ai-float-lift', Math.ceil(Math.min(lift, maxLift)) + 'px');
    }

    function schedule() {
        if (raf) return;
        raf = window.requestAnimationFrame(place);
    }

    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    window.addEventListener('load', schedule);

    // Lazy images, web fonts and the splash teardown all move the footer after
    // the initial paint; without this the offset would stay at its first value.
    if ('ResizeObserver' in window) {
        var ro = new ResizeObserver(schedule);
        ro.observe(document.body);
        ro.observe(footer);
    }
    if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(schedule).catch(function () {});
    }

    schedule();
}());
JS
, \yii\web\View::POS_END);
?>
