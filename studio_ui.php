<?php
/** 工作台和作品页共用的轻量控件。 */
function ui_icon($key, $size = 18)
{
    static $paths = array(
        'undo' => '<path d="M9 5 3 11l6 6M3 11h11a6 6 0 0 1 6 6v2"/>',
        'redo' => '<path d="m15 5 6 6-6 6m6-6H10a6 6 0 0 0-6 6v2"/>',
        'compare' => '<rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path d="M12 3v18M6 10h2m-2 4h2m8-4h2m-2 4h2"/>',
        'id-card' => '<rect x="2" y="4" width="20" height="16" rx="3"/><path d="M13.5 10H19m-5.5 4h4M5 16a3 3 0 0 1 6 0"/><circle cx="8" cy="10" r="2"/>',
        'tune' => '<path d="M5 4v5m0 4v7m7-16v10m0 4v2m7-16v2m0 4v10"/><circle cx="5" cy="11" r="2"/><circle cx="12" cy="16" r="2"/><circle cx="19" cy="8" r="2"/>',
        'stars' => '<path d="m5 15 4-9 6 6 4-7M6 17l9 2"/><circle cx="4" cy="17" r="2"/><circle cx="9" cy="5" r="2"/><circle cx="15" cy="12" r="2"/><circle cx="20" cy="4" r="1.6"/><circle cx="17" cy="19" r="1.7"/>',
        'qr' => '<rect x="3" y="3" width="6" height="6" rx="1"/><rect x="15" y="3" width="6" height="6" rx="1"/><rect x="3" y="15" width="6" height="6" rx="1"/><path d="M15 15h2v2m4-2v6h-3m-3 0h.1"/>',
        'magic' => '<path d="m5 19 10-10m-1-1 2-2 2 2-2 2zM5 4v6M2 7h6m10 6v7m-3.5-3.5h7"/>',
        'photo' => '<path d="M4 6h4l2-3h4l2 3h4a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2Z"/><circle cx="12" cy="13" r="4"/>',
        'refresh' => '<path d="M3 11a9 9 0 0 1 15-6l2.5 2.5M21 3v5h-5M21 13a9 9 0 0 1-15 6l-2.5-2.5M3 21v-5h5"/>',
        'expand' => '<path d="M8 3H3v5m13-5h5v5M3 16v5h5m13-5v5h-5"/>',
        'layout' => '<rect x="3" y="4" width="18" height="16" rx="3"/><path d="M3 10h18M10 10v10"/>',
        'done' => '<path d="m5 12 4 4L19 6"/>',
        'user' => '<circle cx="12" cy="7" r="4"/><path d="M4.5 21v-2a7.5 6 0 0 1 15 0v2"/>',
        'flip' => '<path d="M3.5 8 7 4m-3.5 4L7 12M4 8h12a4 4 0 0 1 4 4m.5 4L17 20m3.5-4L17 12m3 4H8a4 4 0 0 1-4-4"/>',
        'arrow' => '<path d="M4 12h16m-6-6 6 6-6 6"/>',
        'crown' => '<path d="m3 6 5 4 4-6 4 6 5-4-2 11H5L3 6Zm3 14h12"/>',
        'close' => '<path d="m6 6 12 12M6 18 18 6"/>',
        'lock' => '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/>',
        'save' => '<path d="M4 4h12l4 4v12H4zM8 4v6h7V4M8 20v-6h8v6"/>',
        'star' => '<path d="m12 3 2.8 5.8 6.4.9-4.6 4.5 1.1 6.3-5.7-3-5.7 3 1.1-6.3L2.8 9.7l6.4-.9Z"/>',
        'print' => '<path d="M6 9V3h12v6M6 17H3V9h18v8h-3M6 14h12v7H6zM17 11.5h1"/>',
        'play' => '<path d="m6 4 14 8-14 8Z"/>',
        'layers' => '<path d="m3 7 9-5 9 5-9 5-9-5Zm0 5 9 5 9-5M3 17l9 5 9-5"/>',
        'download' => '<path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/>',
        'prev' => '<path d="m15 5-7 7 7 7"/>',
        'next' => '<path d="m9 5 7 7-7 7"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="6.8"/><path d="m16 16 5 5"/>',
        'menu' => '<path d="M3 5h18M3 12h18M3 19h18"/>',
        'pause' => '<path d="M8 5v14m8-14v14" stroke-width="3.4"/>',
        'stop' => '<rect x="6" y="6" width="12" height="12" rx="1" fill="currentColor"/>',
        'crop' => '<path d="M6 3v15h15M3 6h15v15"/>',
    );
    return '<svg class="ui-icon" aria-hidden="true" width="' . (int) $size . '" height="' . (int) $size .
        '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' .
        $paths[$key] . '</svg>';
}

function preview_token()
{
    if (empty($_SESSION['preview_token'])) {
        $_SESSION['preview_token'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['preview_token'];
}

function preview_faces($id)
{
    ?>
    <div class="flip-stage">
      <div class="flip preview-pair" id="<?php echo e($id); ?>" role="button" tabindex="0" aria-label="翻转名片" aria-pressed="false">
        <div class="face front"><img alt="名片正面预览"></div>
        <div class="face back" aria-hidden="true"><img alt="名片背面预览"></div>
      </div>
    </div>
    <?php
}

function preview_switch()
{
    ?>
    <div class="side-toggle" role="group" aria-label="切换名片正反面">
      <button type="button" data-side="front" aria-pressed="true">正面</button>
      <button type="button" data-side="back" aria-pressed="false">背面</button>
    </div>
    <?php
}

/** 两处共用款式选择器，预览窗内的选项独立于提交表单。 */
function design_choices($selected, $field = 'design')
{
    ?>
    <div class="designs">
      <?php foreach (CARD_DESIGNS as $key => $label): ?>
        <label class="design-tile">
          <input type="radio" class="visually-hidden" name="<?php echo e($field); ?>" value="<?php echo e($key); ?>"<?php echo $key === $selected ? ' checked' : ''; ?>>
          <span class="design-choice">
            <img src="assets/design-<?php echo e($key); ?>.jpg" alt="" width="228" height="100">
            <span><?php echo e($label); ?><?php echo ui_icon('done', 16); ?></span>
          </span>
        </label>
      <?php endforeach; ?>
    </div>
    <?php
}

function preview_dialog($id, $title)
{
    ?>
    <dialog class="preview-dialog" id="<?php echo e($id); ?>" aria-label="<?php echo e($title); ?>">
      <div class="dialog-interior">
        <div class="dialog-title">
          <h2><?php echo e($title); ?></h2>
          <button type="button" class="icon-button" data-close aria-label="关闭预览" autofocus><?php echo ui_icon('close', 21); ?></button>
        </div>
        <?php preview_faces($id . 'Card'); ?>
        <div class="dialog-bottom"><?php preview_switch(); ?></div>
        <p class="preview-error" role="status" hidden></p>
      </div>
    </dialog>
    <?php
}
