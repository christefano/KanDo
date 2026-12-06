<div class="page-header">
    <h2>KanDo</h2>
</div>
<form method="post" action="<?= $this->url->href('KanDoSettingsController', 'save', array('plugin' => 'KanDo')) ?>" autocomplete="off" class="kando-settings">
    <?= $this->form->csrf() ?>
    <?= $this->form->label(t('Shortcut'), 'kando_shortcut') ?>
    <?= $this->form->select('kando_shortcut', array(
        'mod+k' => t('Cmd-K or Ctrl-K'),
        'mod+shift+k' => t('Cmd-Shift-K or Ctrl-Shift-K'),
        'off' => t('Off (click the KanDo header button instead)'),
    ), $values) ?>
    <?= $this->form->label(t('Open with /'), 'kando_slash') ?>
    <?= $this->form->select('kando_slash', array('1' => t('Yes'), '0' => t('No')), $values) ?>
    <p class="form-help"><?= t('The / key only opens the modal when you are not typing in a field.') ?></p>
    <?= $this->form->label(t('Focus color'), 'kando_focus') ?>
    <input type="color" name="kando_focus" id="form-kando_focus" value="<?= $this->text->e($values['kando_focus']) ?>">
    <p class="form-help"><?= t('The border around the focused field or row in KanDo and TimeLord. Default: %s.', '#3366cc') ?></p>
    <div class="form-actions">
        <button type="submit" class="btn btn-blue"><?= t('Save') ?></button>
    </div>
</form>
