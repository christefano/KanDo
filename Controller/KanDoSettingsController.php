<?php

namespace Kanboard\Plugin\KanDo\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Plugin\KanDo\Plugin;

/**
 * The KanDo settings page at /settings/kando. Admins only (see Plugin.php).
 */
class KanDoSettingsController extends BaseController
{
    public function show()
    {
        $this->response->html($this->helper->layout->config('KanDo:settings/show', array(
            'values' => array(
                'kando_shortcut' => Plugin::shortcut($this->configModel->get('kando_shortcut', 'mod+k')),
                'kando_slash' => $this->configModel->get('kando_slash', '1') === '0' ? '0' : '1',
                'kando_focus' => Plugin::color($this->configModel->get('kando_focus', '')) ?: Plugin::FOCUS_DEFAULT,
            ),
            'title' => t('Settings').' &gt; KanDo',
        )));
    }

    public function save()
    {
        $this->checkCSRFForm();
        $values = $this->request->getValues();

        $focus = Plugin::color(isset($values['kando_focus']) ? $values['kando_focus'] : '');

        $saved = $this->configModel->save(array(
            'kando_focus' => $focus,
            'kando_shortcut' => Plugin::shortcut(isset($values['kando_shortcut']) ? $values['kando_shortcut'] : ''),
            'kando_slash' => isset($values['kando_slash']) && $values['kando_slash'] === '0' ? '0' : '1',
        ));

        if ($saved) {
            $this->flash->success(t('Settings saved successfully.'));
        } else {
            $this->flash->failure(t('Unable to save your settings.'));
        }

        $this->response->redirect($this->helper->url->to('KanDoSettingsController', 'show', array('plugin' => 'KanDo')));
    }
}
