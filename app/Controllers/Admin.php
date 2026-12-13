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
        $users = $model->select('id, name, username, email, role, status, photo_format, created_at')->orderBy('name')->orderBy('id')->paginate(15);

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

    public function editUser(int $id): ResponseInterface
    {
        return $this->userForm($this->findManagedUser(new UserModel(), $id));
    }

    public function updateUser(int $id): ResponseInterface
    {
        $values = ['name' => $this->input('name'), 'email' => mb_strtolower($this->input('email'))];
        $errors = $this->validationErrors($values, [
            'name' => ['label' => 'Full name', 'rules' => 'required|max_length[100]'],
            'email' => ['label' => 'Email address', 'rules' => 'required|valid_email|max_length[254]'],
        ]);
        if ($errors !== []) {
            return $this->userForm($values + $this->findManagedUser(new UserModel(), $id), $errors, 422);
        }

        return $this->changeUser($id, 'User saved.', static function (
            UserModel $users, ActivityModel $activity, array $user, int $actorId
        ) use ($id, $values): bool {
            $changes = array_diff_assoc($values, $user);
            if ($changes === []) {
                return true;
            }

            $fields = implode(' and ', array_keys($changes));
            $emailChanged = isset($changes['email']);
            if ($emailChanged) {
                $changes += UserModel::authenticationResetFields((int) $user['session_version']);
            }
            if (!$users->update($id, $changes)) {
                return false;
            }

            $activity->record(
                $actorId, $emailChanged ? ActivityModel::EMAIL_CHANGED : 'account_updated', 'account', $id,
                "Updated {$fields} for @{$user['username']}",
            );

            return true;
        });
    }

    public function confirmDeleteUser(int $id): ResponseInterface
    {
        $users = new UserModel();
        $user = $this->findManagedUser($users, $id);

        return $this->page('admin/user_delete', [
            'title' => 'Delete user',
            'section' => 'users',
            'user' => $user,
            'ownsProjects' => $users->ownsProjects($id),
        ]);
    }

    public function deleteUser(int $id): ResponseInterface
    {
        return $this->changeUser($id, 'User deleted.', static function (
            UserModel $users, ActivityModel $activity, array $user, int $actorId
        ) use ($id): bool|string {
            if ($users->ownsProjects($id)) {
                return 'This user owns projects and cannot be deleted.';
            }
            if (!$users->delete($id)) {
                return false;
            }

            $activity->record($actorId, 'account_deleted', 'account', $id, "Deleted user @{$user['username']}");

            return true;
        });
    }

    public function role(int $id): ResponseInterface
    {
        $actor = (int) $this->account()['id'];
        $role = $this->input('role');
        if ($id === $actor || !isset(UserModel::ROLES[$role])) {
            return redirect()->to(site_url('admin/users'), 303)->with('error', 'Choose a valid role for another user.');
        }

        return $this->changeUser($id, 'Role saved.', static function (
            UserModel $users, ActivityModel $activity, array $user, int $actorId
        ) use ($id, $role): bool {
            if ($user['role'] === $role) {
                return true;
            }
            if (!$users->update($id, ['role' => $role])) {
                return false;
            }
            $activity->record($actorId, 'role_changed', 'account', $id, "Changed {$user['name']}’s role to " . UserModel::ROLES[$role]);

            return true;
        });
    }

    public function status(int $id): ResponseInterface
    {
        $value = $this->input('status', false);
        if (!in_array($value, ['0', '1'], true)) {
            return redirect()->to(site_url('admin/users'), 303)->with('error', 'Choose a valid account status.');
        }

        $status = (int) $value;
        $action = $status === UserModel::ACTIVE ? 'Activated' : 'Deactivated';

        return $this->changeUser($id, 'User ' . strtolower($action) . '.', static function (
            UserModel $users, ActivityModel $activity, array $user, int $actorId
        ) use ($id, $status, $action): bool {
            if ((int) $user['status'] === $status) {
                return true;
            }

            $changes = ['status' => $status] + UserModel::authenticationResetFields((int) $user['session_version']);
            if (!$users->update($id, $changes)) {
                return false;
            }

            $activity->record($actorId, 'account_status_changed', 'account', $id, "{$action} user @{$user['username']}");

            return true;
        });
    }

    private function changeUser(int $id, string $message, callable $change): ResponseInterface
    {
        $actor = $this->account();
        $actorId = (int) $actor['id'];
        if ($actorId === $id) {
            throw PageNotFoundException::forPageNotFound();
        }

        $result = Transaction::run(static function (BaseConnection $database) use ($actor, $actorId, $id, $change): bool|string|null {
            $users = new UserModel($database);
            $accounts = $users->lockForManagement($actorId, $id);
            $current = $accounts[$actorId] ?? null;
            if (
                ($current['role'] ?? null) !== 'admin' || (int) $current['status'] !== UserModel::ACTIVE
                || (int) $current['session_version'] !== (int) $actor['session_version']
            ) {
                return null;
            }

            $user = $accounts[$id] ?? throw PageNotFoundException::forPageNotFound();
            return $change($users, new ActivityModel($database), $user, $actorId);
        });

        if ($result === null) {
            return $this->response->setStatusCode(403)->setBody('Sign in with an administrator account to manage users.');
        }
        if (is_string($result)) {
            return redirect()->to(site_url('admin/users'), 303)->with('error', $result);
        }

        return $this->nextPage('admin/users', $message);
    }

    private function findManagedUser(UserModel $users, int $id): array
    {
        if ($id === (int) $this->account()['id']) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $users->managementRecord($id) ?? throw PageNotFoundException::forPageNotFound();
    }

    private function userForm(array $user, array $errors = [], int $status = 200): ResponseInterface
    {
        return $this->page('admin/user_form', compact('user', 'errors') + [
            'title' => 'Edit user',
            'section' => 'users',
        ], $status);
    }
}
