<?php

namespace common\widgets;

use yii\base\Widget;
use yii\helpers\Html;

/**
 * Renders an accessible loading skeleton for content that arrives from a real
 * asynchronous request (fetch/XHR). Server-rendered content that is already
 * available must never be hidden behind this widget.
 *
 * Usage in a view:
 *
 *   <?= LoadingSkeleton::widget([
 *       'variant' => 'table',      // cards | chart | table | lines | ai
 *       'rows' => 6,
 *       'label' => 'Memuat daftar dokumen',
 *       'id' => 'catalog-skeleton',
 *   ]) ?>
 *
 * The optional data attributes let a page controller (jdih-async.js) toggle the
 * skeleton states: pending, success, empty, error, timeout, cancelled.
 */
class LoadingSkeleton extends Widget
{
    /** @var string cards|chart|table|lines|ai */
    public $variant = 'lines';

    /** @var int repeating rows (table rows, card placeholders, line groups) */
    public $rows = 3;

    /** @var string short text announced to screen readers, not rendered visually */
    public $label = 'Memuat konten';

    /** @var string|null element id */
    public $id;

    /** @var string|null URL that fills this region (enables the async states) */
    public $source;

    /** @var array extra HTML attributes */
    public $options = [];

    private const VARIANTS = ['cards', 'chart', 'table', 'lines', 'ai'];

    public function init()
    {
        parent::init();
        if (!in_array($this->variant, self::VARIANTS, true)) {
            $this->variant = 'lines';
        }
        $this->rows = max(1, min(12, (int) $this->rows));
    }

    public function run()
    {
        $options = $this->options;
        $options['class'] = trim(($options['class'] ?? '') . ' jdih-skeleton-host');
        if ($this->id !== null) {
            $options['id'] = $this->id;
        }
        // aria-busy is toggled by the controller; start idle on the server.
        $options['aria-busy'] = 'false';
        if ($this->source !== null) {
            $options['data-skeleton-source'] = $this->source;
        }

        $body = $this->renderBody();

        return Html::tag(
            'div',
            $body,
            $options
        );
    }

    private function renderBody(): string
    {
        $rows = '';
        switch ($this->variant) {
            case 'cards':
                for ($i = 0; $i < $this->rows; $i++) {
                    $rows .= Html::tag('div', '<span class="jdih-skeleton jdih-skeleton--media"></span>'
                        . '<span class="jdih-skeleton jdih-skeleton--line"></span>'
                        . '<span class="jdih-skeleton jdih-skeleton--line jdih-skeleton--short"></span>', ['class' => 'jdih-skeleton-card']);
                }
                break;
            case 'chart':
                $rows = '<span class="jdih-skeleton jdih-skeleton--chart"></span>';
                break;
            case 'table':
                $head = '<div class="jdih-skeleton-table__head"><span class="jdih-skeleton jdih-skeleton--line"></span><span class="jdih-skeleton jdih-skeleton--line jdih-skeleton--short"></span></div>';
                for ($i = 0; $i < $this->rows; $i++) {
                    $rows .= '<div class="jdih-skeleton-table__row"><span class="jdih-skeleton jdih-skeleton--line"></span><span class="jdih-skeleton jdih-skeleton--line jdih-skeleton--short"></span></div>';
                }
                $rows = $head . $rows;
                break;
            case 'ai':
                $rows = '<div class="jdih-skeleton-ai__avatar"></div><div class="jdih-skeleton-ai__body">'
                    . str_repeat('<span class="jdih-skeleton jdih-skeleton--line"></span>', max(2, $this->rows))
                    . '</div>';
                break;
            case 'lines':
            default:
                for ($i = 0; $i < $this->rows; $i++) {
                    $rows .= '<span class="jdih-skeleton jdih-skeleton--line' . ($i % 3 === 2 ? ' jdih-skeleton--short' : '') . '"></span>';
                }
                break;
        }

        return Html::tag('div', $rows, [
            'class' => 'jdih-skeleton jdih-skeleton--' . $this->variant,
            'aria-hidden' => 'true',
        ])
            . Html::tag('span', Html::encode($this->label), ['class' => 'visually-hidden jdih-skeleton__status', 'role' => 'status']);
    }
}
