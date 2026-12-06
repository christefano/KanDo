<li <?= $this->app->checkMenuSelection('KanDoSettingsController', '', 'KanDo') ?>>
    <?= $this->url->link('KanDo', 'KanDoSettingsController', 'show', array('plugin' => 'KanDo')) ?>
</li>
