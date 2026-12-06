<?php

namespace Kanboard\Plugin\KanDo\Model;

use Kanboard\Core\Base;
use Kanboard\Core\Security\Role;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\TaskModel;

/**
 * Task and project lookups for the modal. Every query is limited to the projects the user can open, worked out
 * here from core's role tables, never from the request. Admins can open every project in core, so they get every
 * active project.
 */
class Finder extends Base
{
    const TASK_LIMIT = 8;
    const PROJECT_LIMIT = 5;
    const QUERY_MAX = 100;

    /** Active projects the user can open, as ids. */
    public function projectIds(array $user)
    {
        if (isset($user['role']) && $user['role'] === Role::APP_ADMIN) {
            return array_map('intval', $this->db->table(ProjectModel::TABLE)->eq('is_active', ProjectModel::ACTIVE)->findAllByColumn('id'));
        }

        return array_map('intval', $this->projectPermissionModel->getActiveProjectIds((int) $user['id']));
    }

    /** Active projects the user can open, as id => name, sorted by name. */
    public function projects(array $user)
    {
        $ids = $this->projectIds($user);

        if (empty($ids)) {
            return array();
        }

        return $this->db->hashtable(ProjectModel::TABLE)
            ->in('id', $ids)
            ->asc('name')
            ->getAll('id', 'name');
    }

    /**
     * Tasks and projects that match the query. An empty query returns the most recently changed open tasks.
     * "#12" or "12" also finds task 12, inside the user's projects only.
     */
    public function search(array $user, $query)
    {
        $query = trim(mb_substr((string) $query, 0, self::QUERY_MAX));
        $ids = $this->projectIds($user);
        $result = array('tasks' => array(), 'projects' => array());

        if (empty($ids)) {
            return $result;
        }

        // A fresh query each call: PicoDb queries cannot be reused once they have run.
        $base = function () use ($ids) {
            return $this->db->table(TaskModel::TABLE)
                ->columns(TaskModel::TABLE.'.id', TaskModel::TABLE.'.title', TaskModel::TABLE.'.project_id', TaskModel::TABLE.'.is_active', ProjectModel::TABLE.'.name AS project_name')
                ->join(ProjectModel::TABLE, 'id', 'project_id')
                ->in(TaskModel::TABLE.'.project_id', $ids);
        };
        $tasks = $base();
        $first = array();
        $number = '';
        // % and _ cannot be escaped (see escapeLike), so they are left out of the SQL pattern and every row is then
        // checked in PHP for the literal text. A query made only of them has nothing left to look for.
        $plain = $this->escapeLike($query);

        if ($query !== '' && $plain === '') {
            return $result;
        }

        if ($query === '') {
            $tasks->eq(TaskModel::TABLE.'.is_active', TaskModel::STATUS_OPEN);
        } else {
            $number = ltrim($query, '#');
            $like = '%'.$plain.'%';

            if (ctype_digit($number) && $number !== '') {
                $tasks->beginOr()
                    ->eq(TaskModel::TABLE.'.id', (int) $number)
                    ->ilike(TaskModel::TABLE.'.title', $like)
                    ->closeOr();
                // The task with this number, fetched on its own so the row cut below can never drop it.
                $first = $base()->eq(TaskModel::TABLE.'.id', (int) $number)->limit(1)->findAll();
            } else {
                $tasks->ilike(TaskModel::TABLE.'.title', $like);
            }

            // Tasks titled exactly like the query, also fetched on their own for the same reason.
            $first = array_merge($first, $base()
                ->ilike(TaskModel::TABLE.'.title', $plain)
                ->desc(TaskModel::TABLE.'.is_active')
                ->desc(TaskModel::TABLE.'.date_modification')
                ->limit(self::TASK_LIMIT)
                ->findAll());

            $result['projects'] = $this->db->table(ProjectModel::TABLE)
                ->columns('id', 'name')
                ->in('id', $ids)
                ->ilike('name', $like)
                ->asc('name')
                ->limit(self::PROJECT_LIMIT)
                ->findAll();
            $result['projects'] = array_values(array_filter($result['projects'], function (array $row) use ($query) {
                return mb_stripos($row['name'], $query) !== false;
            }));
        }

        // Open tasks first, then the most recently changed. A wider page is fetched so an exact or leading match
        // can move to the top before the list is cut.
        $rows = $tasks
            ->desc(TaskModel::TABLE.'.is_active')
            ->desc(TaskModel::TABLE.'.date_modification')
            ->limit(self::TASK_LIMIT * 6)
            ->findAll();

        if ($query !== '') {
            // The separate lookups lead, then the wide page, each task once and only if it holds the literal text.
            $seen = array();
            $merged = array();

            foreach (array_merge($first, $rows) as $row) {
                if (isset($seen[$row['id']])) {
                    continue;
                }

                $seen[$row['id']] = true;

                if ((string) $row['id'] === $number || mb_stripos($row['title'], $query) !== false) {
                    $merged[] = $row;
                }
            }

            $rows = $merged;
        }

        if ($query !== '') {
            $needle = mb_strtolower($query);
            $rank = function (array $row) use ($needle, $number) {
                $title = mb_strtolower($row['title']);
                if ((string) $row['id'] === $number) {
                    return 0;
                }
                return $title === $needle ? 1 : (strpos($title, $needle) === 0 ? 2 : 3);
            };
            $order = array_flip(array_keys($rows));
            uksort($rows, function ($a, $b) use ($rows, $rank, $order) {
                $ra = array((int) ! $rows[$a]['is_active'], $rank($rows[$a]), $order[$a]);
                $rb = array((int) ! $rows[$b]['is_active'], $rank($rows[$b]), $order[$b]);
                return $ra <=> $rb;
            });
        }

        $result['tasks'] = array_values(array_slice($rows, 0, self::TASK_LIMIT));

        return $result;
    }

    /**
     * PicoDb's ilike() has no ESCAPE clause, so % and _ cannot be escaped portably. They are dropped from the SQL
     * pattern, and search() then keeps only rows that hold the query as literal text. The results stay inside the
     * user's projects either way.
     */
    private function escapeLike($value)
    {
        return str_replace(array('%', '_'), '', $value);
    }
}
