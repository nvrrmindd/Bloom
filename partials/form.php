<?php
// Поле формы с подписью и местом для сообщения об ошибке (сервер и js/validation.js).
function field($id, $label, $value, $errors, $attrs = '', $type = 'text')
{
    $error = $errors[$id] ?? '';
    ?>
      <div class="field<?= $error ? ' invalid' : '' ?>">
        <label for="<?= h($id) ?>"><?= h($label) ?></label>
        <input type="<?= h($type) ?>" id="<?= h($id) ?>" name="<?= h($id) ?>" value="<?= h($value) ?>" aria-describedby="<?= h($id) ?>-error"<?= $error ? ' aria-invalid="true"' : '' ?> <?= $attrs ?>>
        <span class="error" id="<?= h($id) ?>-error"><?= h($error) ?></span>
      </div>
    <?php
}

// общий блок ошибки над формой
function form_error($message)
{
    if ($message) {
        echo '<p class="form-alert" role="alert">' . h($message) . '</p>';
    }
}
