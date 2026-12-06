<?php if ($this->user->getId() > 0): ?>
<?php
$kandoConfig = array(
    'shortcut' => \Kanboard\Plugin\KanDo\Plugin::shortcut($this->app->config('kando_shortcut', 'mod+k')),
    'slash' => $this->app->config('kando_slash', '1') !== '0',
    'commands' => $this->url->to('KanDoController', 'commands', array('plugin' => 'KanDo')),
    'search' => $this->url->to('KanDoController', 'search', array('plugin' => 'KanDo')),
    'login' => $this->url->to('AuthController', 'login'),
    'strings' => array(
        'signin' => t('Sign in again'),
        'label' => t('Command modal'),
        'placeholder' => class_exists('Kanboard\\Plugin\\SortaFolders\\Plugin') ? t('Search tasks, projects, spaces, and commands') : t('Search tasks, projects, and commands'),
        'button' => t('Search and run commands.'),
        'results' => t('%s results', '@@N@@'),
        'one' => t('1 result'),
        'none' => t('No results'),
        'loading' => t('Searching'),
        'tasks' => t('Tasks'),
        'projects' => t('Projects'),
        'commands' => t('Commands'),
        'error' => t('Search is not available right now.'),
        'close' => t('Close'),
    ),
);
?>
<script type="application/json" id="kando-config"><?= json_encode($kandoConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php $kandoFocus = \Kanboard\Plugin\KanDo\Plugin::color($this->app->config('kando_focus', '')); ?>
<?php if ($kandoFocus !== ''): ?>
<style>html body:not(#kando) { --kando-focus: <?= $kandoFocus ?>; }</style>
<?php endif ?>
<?php endif ?>
