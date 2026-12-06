<?php

namespace Kanboard\Plugin\KanDo;

use Kanboard\Core\Plugin\Base;
use Kanboard\Core\Security\Role;
use Kanboard\Core\Translator;

/**
 * KanDo: a command modal for Kanboard. It changes no core file and overrides no template or service.
 */
class Plugin extends Base
{
    const NAME = 'KanDo';
    const SHORTCUT_KEY = 'kando_shortcut';
    const SLASH_KEY = 'kando_slash';
    const FOCUS_KEY = 'kando_focus';
    const FOCUS_DEFAULT = '#3366cc';
    const SHORTCUTS = array('mod+k', 'mod+shift+k', 'off');

    public function initialize()
    {
        // Both endpoints only read. The default role (app user, project viewer) applies, and a project_id in the
        // request goes through core's project check first.
        // Own settings page, admins only. Core's UrlHelper builds links from this route, so the
        // KanDo settings command links to /settings/kando.
        $this->applicationAccessMap->add('KanDoSettingsController', '*', Role::APP_ADMIN);
        $this->route->addRoute('settings/kando', 'KanDoSettingsController', 'show', 'KanDo');
        $this->hook->on('template:layout:css', array('template' => 'plugins/KanDo/Assets/kando.css'));
        $this->hook->on('template:layout:js', array('template' => 'plugins/KanDo/Assets/kando.js'));
        $this->template->hook->attach('template:layout:head', 'KanDo:layout/config');
        $this->template->hook->attach('template:config:sidebar', 'KanDo:hook/config_sidebar');
    }

    public function onStartup()
    {
        Translator::load($this->languageModel->getCurrentLanguage(), __DIR__.'/Locale');
    }

    /** The saved shortcut, or the default when the stored value is not one of the choices. */
    public static function shortcut($value)
    {
        return in_array($value, self::SHORTCUTS, true) ? $value : 'mod+k';
    }

    /** A #rrggbb color, or '' when the value is not one. Short #rgb is expanded. */
    public static function color($value)
    {
        $value = strtolower(trim((string) $value));
        if (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $value, $m)) {
            return '#'.$m[1].$m[1].$m[2].$m[2].$m[3].$m[3];
        }
        return preg_match('/^#[0-9a-f]{6}$/', $value) ? $value : '';
    }

    public function getPluginName()
    {
        return self::NAME;
    }

    public function getPluginDescription()
    {
        return t('A command modal: press Cmd-K or Ctrl-K to find tasks and projects and run commands.');
    }

    public function getPluginAuthor()
    {
        return 'Christefano Reyes';
    }

    public function getPluginVersion()
    {
        return '1.0.0';
    }

    public function getPluginHomepage()
    {
        return 'https://largerobot.com/';
    }

    public function getCompatibleVersion()
    {
        return '>=1.2.55';
    }
}
