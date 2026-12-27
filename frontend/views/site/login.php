<?php

use yii\helpers\Html;
use yii\helpers\Url;
use yii\bootstrap\ActiveForm;

/* Set meta tags */
$this->title = 'Masuk — JDIH UPNVJT';

$campus = Url::to('@web/images/campus/campus-rektorat-desktop.jpg');
$kawung = Url::to('@web/images/patterns/kawung-gold.svg');

$css = <<<CSS
/* Login — split layout: campus visual (left) + form (right). */
.jdih-login {
    min-height: calc(100vh - 76px);
    display: grid;
    grid-template-columns: 1.05fr 1fr;
    background: var(--jdih-bg, #F7F8F5);
}

.jdih-login__visual {
    position: relative;
    isolation: isolate;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    padding: 48px;
    background: #10381F;
    color: #fff;
}

.jdih-login__visual-img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    object-position: center;
    z-index: 0;
}

.jdih-login__visual::after {
    content: "";
    position: absolute;
    inset: 0;
    z-index: 1;
    pointer-events: none;
    background: linear-gradient(180deg, rgba(16,56,31,.34) 0%, rgba(16,56,31,.66) 55%, rgba(11,41,22,.91) 100%);
}

.jdih-login__kawung {
    position: absolute;
    top: 0; right: 0; bottom: 0;
    width: 60%;
    z-index: 1;
    pointer-events: none;
    background-image: url("{$kawung}");
    background-repeat: repeat;
    background-size: 70px 70px;
    opacity: .22;
    -webkit-mask-image: linear-gradient(to left, #000 0%, rgba(0,0,0,.55) 55%, transparent 100%);
    mask-image: linear-gradient(to left, #000 0%, rgba(0,0,0,.55) 55%, transparent 100%);
}

.jdih-login__visual-content { position: relative; z-index: 2; }

.jdih-login__eyebrow {
    display: inline-flex;
    align-items: center;
    gap: .5em;
    font-size: 12.5px;
    font-weight: 700;
    letter-spacing: .14em;
    text-transform: uppercase;
    color: var(--jdih-gold-400, #E8BC38);
}

.jdih-login__eyebrow::before {
    content: "";
    width: 26px;
    height: 2px;
    background: var(--jdih-gold-400, #E8BC38);
}

.jdih-login__visual h2 {
    margin: 14px 0 10px;
    font-family: var(--jdih-font-sans, Inter, sans-serif);
    font-size: 30px;
    font-weight: 700;
    line-height: 1.22;
    letter-spacing: -.02em;
    color: #fff;
}

.jdih-login__visual p {
    max-width: 440px;
    margin: 0;
    font-size: 14.5px;
    line-height: 1.65;
    color: rgba(255,255,255,.88);
}

.jdih-login__brand {
    position: absolute;
    top: 40px;
    left: 48px;
    z-index: 2;
    display: flex;
    align-items: center;
    gap: 12px;
    color: #fff;
    font-weight: 700;
    font-size: 16px;
}

.jdih-login__brand-emblem {
    display: inline-block;
    width: 74px;
    height: 36px;
    overflow: hidden;
    flex: 0 0 74px;
}

.jdih-login__brand img {
    display: block;
    width: 174px !important;
    height: 36px !important;
    max-width: none !important;
    object-fit: fill !important;
}

.jdih-login__form-wrap {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 48px 40px;
    background: #fff;
}

.jdih-login__form {
    width: 100%;
    max-width: 380px;
}

.jdih-login__form h1 {
    margin: 0 0 6px;
    font-family: var(--jdih-font-sans, Inter, sans-serif);
    font-size: 30px;
    font-weight: 700;
    letter-spacing: -.02em;
    color: var(--jdih-text, #1F2923);
}

.jdih-login__form .jdih-login__sub {
    margin: 0 0 26px;
    font-size: 14px;
    color: var(--jdih-muted, #66736A);
}

.jdih-login__form .form-group { margin-bottom: 16px; }

.jdih-login__form .form-control {
    height: 46px;
    border: 1px solid var(--jdih-border, #DCE3DB);
    border-radius: 8px;
    font-size: 15px;
    padding-left: 42px;
    padding-right: 44px;
    background: #FBFCFA;
}

.jdih-login__form .form-control:focus {
    border-color: var(--jdih-green-600, #286143);
    box-shadow: 0 0 0 .2rem rgba(40,97,67,.14);
    background: #fff;
}

.jdih-login__field {
    position: relative;
}

.jdih-login__field > .bi {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--jdih-muted, #455249);
    pointer-events: none;
    z-index: 2;
}

.jdih-login__toggle {
    position: absolute;
    right: 8px;
    top: 50%;
    transform: translateY(-50%);
    border: 0;
    background: none;
    color: var(--jdih-muted, #455249);
    padding: 6px 8px;
    cursor: pointer;
    z-index: 2;
    line-height: 1;
}

.jdih-login__submit {
    width: 100%;
    height: 46px;
    margin-top: 8px;
    border: 0;
    border-radius: 8px;
    background: var(--jdih-green-700, #174B2B);
    color: #fff;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    transition: background .15s ease;
}

.jdih-login__submit:hover { background: var(--jdih-green-600, #286143); }

.jdih-login__error {
    margin-bottom: 16px;
    padding: 10px 14px;
    border: 1px solid #F4CFC9;
    border-radius: 8px;
    background: #FBEAE8;
    color: var(--jdih-error, #B42318);
    font-size: 13.5px;
}

@media (max-width: 900px) {
    .jdih-login { grid-template-columns: 1fr; }
    .jdih-login__visual { min-height: 220px; padding: 32px 24px; }
    .jdih-login__visual h2 { font-size: 24px; }
    .jdih-login__brand { left: 24px; top: 24px; }
    .jdih-login__form-wrap { padding: 32px 24px; }
    .jdih-login__visual p { display: none; }
}
CSS;
$this->registerCss($css);
?>

<section class="jdih-login">

    <div class="jdih-login__visual">
        <img src="<?= Html::encode($campus) ?>" alt="Gedung Rektorat UPN Veteran Jawa Timur"
             class="jdih-login__visual-img" width="1600" height="683">
        <div class="jdih-login__kawung" aria-hidden="true"></div>

        <div class="jdih-login__brand">
            <span class="jdih-login__brand-emblem" aria-hidden="true">
                <?= Html::img('@web/images/upnvjt-logo-yellow.png', [
                    'alt' => '',
                ]) ?>
            </span>
            <span>JDIH UPNVJT</span>
        </div>

        <div class="jdih-login__visual-content">
            <span class="jdih-login__eyebrow">Administrator</span>
            <h2>Portal Pengelolaan<br>JDIH UPN Veteran Jawa Timur</h2>
            <p>Masuk untuk mengelola produk hukum, berita, dan konfigurasi portal.</p>
        </div>
    </div>

    <div class="jdih-login__form-wrap">
        <div class="jdih-login__form">
            <h1>Masuk</h1>
            <p class="jdih-login__sub">Gunakan akun administrator JDIH Anda.</p>

            <?php $form = ActiveForm::begin([
                'id' => 'login-form',
                'options' => ['class' => 'jdih-login__fields'],
                'fieldConfig' => [
                    'options' => ['class' => 'form-group'],
                    'inputOptions' => ['class' => 'form-control'],
                ],
            ]); ?>

            <?php if ($model->hasErrors()): ?>
                <div class="jdih-login__error" role="alert">
                    <?= implode('<br>', array_map([Html::class, 'encode'], $model->getFirstErrors())) ?>
                </div>
            <?php endif; ?>

            <?= $form->field($model, 'username', [
                'template' => '<div class="jdih-login__field"><i class="bi bi-person" aria-hidden="true"></i>{input}</div>',
                'inputOptions' => [
                    'autofocus' => true,
                    'placeholder' => 'Username',
                    'class' => 'form-control',
                    'aria-label' => 'Username',
                ],
            ])->label(false) ?>

            <?= $form->field($model, 'password', [
                'template' => '<div class="jdih-login__field"><i class="bi bi-lock" aria-hidden="true"></i>{input}<button type="button" class="jdih-login__toggle" id="login-toggle" aria-label="Tampilkan sandi"><i class="bi bi-eye"></i></button></div>',
            ])->passwordInput([
                'placeholder' => 'Password',
                'class' => 'form-control',
                'aria-label' => 'Password',
                'autocomplete' => 'current-password',
            ])->label(false) ?>

            <?= Html::submitButton('Masuk', ['class' => 'jdih-login__submit', 'name' => 'login-button']) ?>

            <?php ActiveForm::end(); ?>
        </div>
    </div>

</section>

<?php
$js = <<<JS
document.getElementById('login-toggle')?.addEventListener('click', function () {
    var input = document.getElementById('memberform-password');
    if (!input) return;
    var show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    this.innerHTML = show ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
});
JS;
$this->registerJs($js);
?>
