<?php

namespace Kanboard\Plugin\KanDo\Model;

use Kanboard\Core\Base;

/**
 * Builds the server half of the command list: core pages the user's role can open, their projects, commands for the
 * current project, and commands from the kando:commands hook. Role checks use core's own access maps through the
 * user helper, so a page core would refuse never shows up.
 */
class CommandBuilder extends Base
{
    // \z, not $, because $ also matches before a trailing newline (the browser copy of this rule does not).
    const ID_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*(\.[a-z0-9]+(-[a-z0-9]+)*)+\z/';
    const RESERVED = array('kando.', 'core.');
    const ICON_PATTERN = '/^[a-z0-9-]{1,40}$/';
    const PROJECT_LIMIT = 200;
    const HOOK_LIMIT = 500;

    public function build(array $user, $projectId)
    {
        $projectId = (int) $projectId;
        $commands = array();
        $add = function ($id, $title, $group, $icon, $url, array $keywords = array()) use (&$commands) {
            $commands[$id] = array('id' => $id, 'title' => $title, 'group' => $group, 'icon' => $icon, 'url' => $url, 'keywords' => $keywords);
        };
        $first = array();
        $addFirst = function ($id, $title, $group, $icon, $url, array $keywords = array()) use (&$first) {
            $first[$id] = array('id' => $id, 'title' => $title, 'group' => $group, 'icon' => $icon, 'url' => $url, 'keywords' => $keywords);
        };
        $url = $this->helper->url;
        $access = $this->helper->user;
        $pages = t('Pages');

        $add('core.dashboard', t('Dashboard'), $pages, 'home', $url->to('DashboardController', 'show'), array('home', 'overview'));
        $add('core.my-tasks', t('My tasks'), $pages, 'tasks', $url->to('DashboardController', 'tasks', array('user_id' => $user['id'])), array('assigned'));
        $add('core.my-subtasks', t('My subtasks'), $pages, 'check-square-o', $url->to('DashboardController', 'subtasks', array('user_id' => $user['id'])));
        $add('core.my-projects', t('My projects'), $pages, 'folder', $url->to('DashboardController', 'projects', array('user_id' => $user['id'])));
        $add('core.search', t('Search'), $pages, 'search', $url->to('SearchController', 'index'), array('find', 'filter'));
        $add('core.activity', t('My activity stream'), $pages, 'dashboard', $url->to('ActivityController', 'user'), array('events', 'history'));
        $add('core.notifications', t('Notifications'), $pages, 'bell', $url->to('WebNotificationController', 'show', array('user_id' => $user['id'])), array('unread', 'alerts'));
        $add('core.profile', t('My profile'), $pages, 'user', $url->to('UserViewController', 'show', array('user_id' => $user['id'])), array('account', 'password'));

        if ($access->hasAccess('ProjectCreationController', 'create')) {
            $add('core.new-project', t('New project'), $pages, 'plus', $url->to('ProjectCreationController', 'create'), array('create', 'add'));
        }

        $admin = t('Administration');
        $adminPages = array(
            array('core.settings', t('Settings'), 'cog', 'ConfigController', 'index', array('config', 'preferences')),
            array('core.users', t('Users management'), 'user', 'UserListController', 'show', array('people', 'accounts')),
            array('core.groups', t('Groups management'), 'users', 'GroupListController', 'index', array('teams')),
            array('core.plugins', t('Plugins'), 'plug', 'PluginController', 'show', array('extensions')),
            // The rest of core's settings sidebar (the first entry, About, is core.settings above).
            array('core.settings-application', t('Application settings'), 'cog', 'ConfigController', 'application', array('settings', 'config', 'timezone', 'language', 'theme')),
            array('core.settings-email', t('Email settings'), 'envelope-o', 'ConfigController', 'email', array('settings', 'smtp', 'mail', 'sender')),
            array('core.settings-project', t('Project settings'), 'folder-o', 'ConfigController', 'project', array('settings', 'defaults', 'new project')),
            array('core.settings-board', t('Board settings'), 'th', 'ConfigController', 'board', array('settings', 'columns', 'swimlanes', 'refresh')),
            array('core.settings-tags', t('Tags management'), 'tags', 'TagController', 'index', array('settings', 'labels')),
            array('core.settings-links', t('Link labels'), 'link', 'LinkController', 'show', array('settings', 'relations', 'blocks')),
            array('core.settings-currencies', t('Currency rates'), 'usd', 'CurrencyController', 'show', array('settings', 'money', 'exchange')),
            array('core.settings-integrations', t('Integrations'), 'plug', 'ConfigController', 'integrations', array('settings', 'github', 'gitlab', 'bitbucket')),
            array('core.settings-webhooks', t('Webhooks'), 'share-alt', 'ConfigController', 'webhook', array('settings', 'callbacks', 'token')),
            array('core.settings-api', t('API'), 'code', 'ConfigController', 'api', array('settings', 'token', 'jsonrpc')),
            array('kando.settings', t('KanDo settings'), 'keyboard-o', 'KanDoSettingsController', 'show', array('shortcut', 'modal'), 'KanDo'),
        );

        // Settings pages of the sibling plugins. Each shows only when that plugin is loaded and core's own access map
        // lets this user open the page.
        $pluginPages = array(
            array('plugin.sortafolders-settings', 'SortaFolders', 'FolderAdminController', 'index', 'folder-open', array('folders', 'notes')),
            array('plugin.commenttater-settings', 'CommentTater', 'CommentTaterSettingsController', 'index', 'comments-o', array('comments', 'tasks')),
            array('plugin.draftpunk-settings', 'DraftPunk', 'DraftPunkAdminController', 'index', 'file-text-o', array('pages', 'drafts', 'docs')),
            array('plugin.wiki-settings', 'Wiki', 'ConfigController', 'show', 'book', array('wiki', 'pages')),
            array('plugin.skinjob-settings', 'SkinJob', 'SettingsController', 'show', 'paint-brush', array('skin', 'theme', 'look')),
        );

        foreach ($pluginPages as $p) {
            if (class_exists('Kanboard\\Plugin\\'.$p[1].'\\Plugin')) {
                $adminPages[] = array($p[0], t('%s settings', $p[1]), $p[4], $p[2], $p[3], array_merge(array('settings', 'plugin'), $p[5]), $p[1]);
            }
        }

        foreach ($adminPages as $page) {
            if ($access->hasAccess($page[3], $page[4])) {
                $add($page[0], $page[1], $admin, $page[2], $url->to($page[3], $page[4], isset($page[6]) ? array('plugin' => $page[6]) : array()), $page[5]);
            }
        }

        $finder = new Finder($this->container);
        $projects = $finder->projects($user);
        $group = t('Projects');

        foreach (array_slice($projects, 0, self::PROJECT_LIMIT, true) as $id => $name) {
            $add('core.open-project-'.$id, $name, $group, 'columns', $url->to('BoardViewController', 'show', array('project_id' => $id)), array('board', 'project'));
        }

        // Commands for the project of the current page. Core has already checked the project for this request, but
        // the builder checks again so it is safe to call from anywhere.
        if ($projectId > 0 && isset($projects[$projectId])) {
            $here = $projects[$projectId];
            $context = t('This project');
            $params = array('project_id' => $projectId);
            $projectCommands = array(
                array('core.board', t('Board'), 'th', 'BoardViewController', 'show', array('columns', 'kanban')),
                array('core.list', t('List'), 'list', 'TaskListController', 'show', array('table')),
                array('core.new-task', t('New task'), 'plus', 'TaskCreationController', 'show', array('create', 'add')),
                array('core.overview', t('Project overview'), 'eye', 'ProjectOverviewController', 'show', array('summary', 'description')),
                array('core.project-activity', t('Project activity'), 'dashboard', 'ActivityController', 'project', array('events', 'history')),
                array('core.custom-filters', t('Custom filters'), 'filter', 'CustomFilterController', 'index', array('saved', 'search')),
                array('core.analytics', t('Analytics'), 'pie-chart', 'AnalyticController', 'taskDistribution', array('reports', 'charts', 'statistics')),
                array('core.project-settings', t('Project settings'), 'cog', 'ProjectEditController', 'show', array('edit', 'configure')),
            );

            foreach ($projectCommands as $c) {
                if ($access->hasProjectAccess($c[3], $c[4], $projectId)) {
                    $addFirst($c[0], $c[1], $context, $c[2], $url->to($c[3], $c[4], $params), array_merge($c[5], array($here)));
                }
            }
        }

        // The current project's commands lead the list.
        $commands = $first + $commands;
        // Each listener runs on its own: one that throws is logged and skipped, so the core commands and the other
        // plugins' commands still reach the modal.
        $extra = array();

        foreach ($this->hook->getListeners('kando:commands') as $listener) {
            try {
                $result = call_user_func($listener, $user, $projectId);

                if (is_array($result)) {
                    $extra = array_merge($extra, array_values($result));
                }
            } catch (\Throwable $e) {
                $this->logger->error('KanDo: a kando:commands listener failed: '.$e->getMessage());
            }
        }

        $hooked = 0;

        foreach ($extra as $command) {
            $clean = $this->clean($command);

            if ($clean === null || isset($commands[$clean['id']])) {
                $this->logger->debug('KanDo dropped a hooked command: '.(is_array($command) && isset($command['id']) && is_string($command['id']) ? json_encode($command['id']) : 'no usable id').($clean === null ? ' (breaks the contract)' : ' (id already taken)'));
                continue;
            }

            if ($hooked >= self::HOOK_LIMIT) {
                $this->logger->debug('KanDo hooked command limit reached ('.self::HOOK_LIMIT.'), the rest are dropped');
                break;
            }

            $commands[$clean['id']] = $clean;
            $hooked++;
        }

        return array_values($commands);
    }

    /** A hooked command in contract shape, or null when it breaks the contract. */
    public function clean($command)
    {
        if (! is_array($command)) {
            return null;
        }

        $id = isset($command['id']) && is_string($command['id']) ? $command['id'] : '';
        $title = isset($command['title']) && is_scalar($command['title']) ? trim((string) $command['title']) : '';
        $url = isset($command['url']) && is_string($command['url']) ? $command['url'] : '';

        if (! preg_match(self::ID_PATTERN, $id) || $title === '' || ! self::safeUrl($url)) {
            return null;
        }

        foreach (self::RESERVED as $prefix) {
            if (strpos($id, $prefix) === 0) {
                return null;
            }
        }

        $icon = isset($command['icon']) && is_string($command['icon']) && preg_match(self::ICON_PATTERN, $command['icon']) ? $command['icon'] : '';
        $keywords = array();

        if (isset($command['keywords']) && is_array($command['keywords'])) {
            foreach ($command['keywords'] as $word) {
                if (is_scalar($word) && trim((string) $word) !== '') {
                    $keywords[] = trim((string) $word);
                }
            }
        }

        return array(
            'id' => $id,
            'title' => $title,
            'group' => isset($command['group']) && is_scalar($command['group']) && trim((string) $command['group']) !== '' ? trim((string) $command['group']) : t('Commands'),
            'icon' => $icon,
            'url' => $url,
            'keywords' => $keywords,
        );
    }

    /**
     * A same-site link: starts with ? or a single /. A browser drops tabs and line breaks and reads a backslash as a
     * slash, so "/\t/host" would leave the site. Control characters and backslashes are refused anywhere in the link.
     */
    public static function safeUrl($url)
    {
        if (! is_string($url) || $url === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $url)) {
            return false;
        }

        return $url[0] === '?' || ($url[0] === '/' && (strlen($url) === 1 || $url[1] !== '/'));
    }
}
