<?php

namespace Kanboard\Plugin\KanDo\Controller;

use Kanboard\Controller\BaseController;
use Kanboard\Plugin\KanDo\Model\CommandBuilder;
use Kanboard\Plugin\KanDo\Model\Finder;

/**
 * JSON for the modal. Both actions only read and answer the signed-in user. When the request carries a
 * project_id, core's project middleware has refused it already unless the user can open that project.
 */
class KanDoController extends BaseController
{
    public function commands()
    {
        $user = $this->getUser();
        $builder = new CommandBuilder($this->container);
        $projectId = $this->request->getIntegerParam('project_id');
        $taskId = $this->request->getIntegerParam('task_id');

        // A task page names only the task. Core's middleware has checked the task's project for this request.
        if ($projectId === 0 && $taskId > 0) {
            $projectId = (int) $this->taskFinderModel->getProjectId($taskId);
        }

        $this->json(array('commands' => $builder->build($user, $projectId)));
    }

    public function search()
    {
        $finder = new Finder($this->container);
        $result = $finder->search($this->getUser(), $this->request->getStringParam('q'));
        $url = $this->helper->url;

        $tasks = array_map(function (array $t) use ($url) {
            return array(
                'id' => (int) $t['id'],
                'title' => $t['title'],
                'project_id' => (int) $t['project_id'],
                'project_name' => $t['project_name'],
                'open' => (int) $t['is_active'] === 1,
                'url' => $url->to('TaskViewController', 'show', array('task_id' => $t['id'])),
            );
        }, $result['tasks']);

        $projects = array_map(function (array $p) use ($url) {
            return array(
                'id' => (int) $p['id'],
                'name' => $p['name'],
                'url' => $url->to('BoardViewController', 'show', array('project_id' => $p['id'])),
            );
        }, $result['projects']);

        $this->json(array('tasks' => $tasks, 'projects' => $projects));
    }

    private function json(array $data)
    {
        $this->response->withHeader('Cache-Control', 'no-store');
        $this->response->json($data);
    }
}
