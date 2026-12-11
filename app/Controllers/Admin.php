<?php

namespace App\Controllers;

use App\Libraries\ProfilePhoto;
use App\Libraries\Transaction;
use App\Models\ActivityModel;
use App\Models\UserModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

class Admin extends BaseController
{
    public function activity(): ResponseInterface
    {
        $query = $this->query('q');
        $model = new ActivityModel();
        $model->withActor();
        if ($query !== '') {
            $model->groupStart()->like('ptms_activity.description', $query)
                ->orLike('ptms_users.name', $query)->groupEnd();
        }
        $entries = $model->orderBy('ptms_activity.id', 'DESC')->paginate(20);

        return $this->page('admin/activity', compact('entries', 'query') + [
            'title' => 'Activity log',
            'section' => 'activity',
            'pager' => $model->pager->only(['q']),
        ]);
    }

    public function users(): ResponseInterface
    {
        $query = $this->query('q');
        $model = new UserModel();
        if ($query !== '') {
            $model->groupStart()->like('name', $query)->orLike('email', $query)->groupEnd();
        }
        $users = $model->select('id, name, email, role, photo_format')->orderBy('name')->orderBy('id')->paginate(15);

        return $this->page('admin/users', compact('users', 'query') + [
            'title' => 'Manage users',
            'section' => 'users',
            'pager' => $model->pager->only(['q']),
        ]);
    }

    public function userPhoto(int $id): ResponseInterface
    {
        return ProfilePhoto::response($this->response, (new UserModel())->profilePhoto($id));
    }

    public function role(int $id): ResponseInterface
    {
        $actor = (int) $this->account()['id'];
        $role = $this->input('role');
        if ($id === $actor || !isset(UserModel::ROLES[$role])) {
            return redirect()->to(site_url('admin/users'), 303)->with('error', 'Choose a valid role for another user.');
        }

        $allowed = Transaction::run(static function (BaseConnection $database) use ($id, $actor, $role): ?bool {
            $table = $database->protectIdentifiers('ptms_users', true);
            $administrators = $database->query("SELECT id FROM {$table} WHERE role = ? ORDER BY id FOR UPDATE", ['admin'])
                ->getResultArray();
            if (!in_array($actor, array_map('intval', array_column($administrators, 'id')), true)) {
                return null;
            }

            $model = new UserModel();
            $user = $model->find($id) ?? throw PageNotFoundException::forPageNotFound();
            if ($user['role'] === $role) {
                return true;
            }
            if (!$model->update($id, ['role' => $role])) {
                return false;
            }
            (new ActivityModel())->record($actor, 'role_changed', 'account', $id, "Changed {$user['name']}’s role to " . UserModel::ROLES[$role]);

            return true;
        });

        return $allowed === null
            ? $this->response->setStatusCode(403)->setBody('Your account is no longer an administrator.')
            : $this->nextPage('admin/users', 'Role saved.');
    }
}
