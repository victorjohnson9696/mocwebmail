<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\EmailLog;
use App\Models\Mailbox;
use App\Models\MailboxPermission;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth;
use App\Services\Csrf;
use App\Services\View;

final class AdminController
{
    public function users(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        $users = User::all();
        $roles = Role::all();
        $permissions = [];
        foreach ($users as $u) {
            $permissions[(int)$u['id']] = MailboxPermission::forUser((int)$u['id']);
        }
        View::render('admin/users', [
            'title' => 'Users',
            'users' => $users,
            'roles' => $roles,
            'permissions' => $permissions,
            'flash' => $this->pullFlash(),
            'activeNav' => 'admin-users',
        ]);
    }

    public function createUserForm(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        $roles = Role::all();
        $mailboxes = Mailbox::all();
        View::render('admin/user_form', [
            'title' => 'Create user',
            'mode' => 'create',
            'user' => ['id'=>0,'name'=>'','email'=>'','role_id'=>0,'status'=>'active'],
            'roles' => $roles,
            'mailboxes' => $mailboxes,
            'userPermissions' => [],
            'flash' => $this->pullFlash(),
            'activeNav' => 'admin-users',
        ]);
    }

    public function createUser(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        Csrf::requireValid();
        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $roleId = (int)($_POST['role_id'] ?? 0);
        $status = ($_POST['status'] ?? 'active') === 'suspended' ? 'suspended' : 'active';

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || $roleId <= 0) {
            $this->flash('error', 'Provide a name, valid email, password (8+ chars), and role.');
            header('Location: index.php?route=admin/users/create'); return;
        }
        if (User::findByEmail($email)) {
            $this->flash('error', 'A user with that email already exists.');
            header('Location: index.php?route=admin/users/create'); return;
        }
        // Only Super Admin can create another Super Admin
        $role = $this->roleById($roleId);
        if ($role && $role['name'] === 'Super Admin' && !Auth::hasRole(['Super Admin'])) {
            $this->flash('error', 'Only a Super Admin can assign the Super Admin role.');
            header('Location: index.php?route=admin/users/create'); return;
        }

        $userId = User::create([
            'role_id' => $roleId,
            'name' => $name,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'status' => $status,
        ]);

        $this->savePermissions($userId, (array)($_POST['mailbox_read'] ?? []), (array)($_POST['mailbox_send'] ?? []));
        EmailLog::add((int)Auth::id(), null, null, 'user_created', 'success', 'Created user ' . $email);
        $this->flash('success', 'User created.');
        header('Location: index.php?route=admin/users');
    }

    public function editUserForm(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        $id = (int)($_GET['id'] ?? 0);
        $user = User::find($id);
        if (!$user) { $this->flash('error', 'User not found.'); header('Location: index.php?route=admin/users'); return; }

        $roles = Role::all();
        $mailboxes = Mailbox::all();
        $permissionsByMailbox = [];
        foreach (MailboxPermission::forUser($id) as $p) {
            $permissionsByMailbox[(int)$p['mailbox_id']] = $p;
        }
        View::render('admin/user_form', [
            'title' => 'Edit user',
            'mode' => 'edit',
            'user' => $user,
            'roles' => $roles,
            'mailboxes' => $mailboxes,
            'userPermissions' => $permissionsByMailbox,
            'flash' => $this->pullFlash(),
            'activeNav' => 'admin-users',
        ]);
    }

    public function updateUser(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        Csrf::requireValid();
        $id = (int)($_POST['id'] ?? 0);
        $user = User::find($id);
        if (!$user) { $this->flash('error', 'User not found.'); header('Location: index.php?route=admin/users'); return; }

        $name = trim((string)($_POST['name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $roleId = (int)($_POST['role_id'] ?? 0);
        $status = ($_POST['status'] ?? 'active') === 'suspended' ? 'suspended' : 'active';
        $password = (string)($_POST['password'] ?? '');

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $roleId <= 0) {
            $this->flash('error', 'Name, valid email, and role are required.');
            header('Location: index.php?route=admin/users/edit&id=' . $id); return;
        }
        $existingEmail = User::findByEmail($email);
        if ($existingEmail && (int)$existingEmail['id'] !== $id) {
            $this->flash('error', 'Another user already has that email.');
            header('Location: index.php?route=admin/users/edit&id=' . $id); return;
        }
        // Only super admin can modify Super Admins or assign Super Admin
        $targetRole = $this->roleById($roleId);
        if (($user['role_name'] === 'Super Admin' || ($targetRole && $targetRole['name'] === 'Super Admin')) && !Auth::hasRole(['Super Admin'])) {
            $this->flash('error', 'Only a Super Admin can modify or assign the Super Admin role.');
            header('Location: index.php?route=admin/users/edit&id=' . $id); return;
        }
        // Prevent self-suspension / self-demotion for last Super Admin (basic guard)
        if ($id === (int)Auth::id() && $status === 'suspended') {
            $this->flash('error', 'You cannot suspend your own account.');
            header('Location: index.php?route=admin/users/edit&id=' . $id); return;
        }

        User::update($id, [
            'role_id' => $roleId,
            'name' => $name,
            'email' => $email,
            'status' => $status,
        ]);
        if ($password !== '') {
            if (strlen($password) < 8) {
                $this->flash('error', 'Password must be at least 8 characters.');
                header('Location: index.php?route=admin/users/edit&id=' . $id); return;
            }
            User::updatePassword($id, password_hash($password, PASSWORD_DEFAULT));
        }

        $this->savePermissions($id, (array)($_POST['mailbox_read'] ?? []), (array)($_POST['mailbox_send'] ?? []));
        EmailLog::add((int)Auth::id(), null, null, 'user_updated', 'success', 'Updated user ' . $email);
        $this->flash('success', 'User updated.');
        header('Location: index.php?route=admin/users');
    }

    public function deleteUser(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        Csrf::requireValid();
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)Auth::id()) {
            $this->flash('error', 'You cannot delete your own account.');
            header('Location: index.php?route=admin/users'); return;
        }
        $user = User::find($id);
        if (!$user) {
            $this->flash('error', 'User not found.');
            header('Location: index.php?route=admin/users'); return;
        }
        if ($user['role_name'] === 'Super Admin' && !Auth::hasRole(['Super Admin'])) {
            $this->flash('error', 'Only a Super Admin can delete a Super Admin.');
            header('Location: index.php?route=admin/users'); return;
        }
        User::delete($id);
        EmailLog::add((int)Auth::id(), null, null, 'user_deleted', 'success', 'Deleted user ' . $user['email']);
        $this->flash('success', 'User deleted.');
        header('Location: index.php?route=admin/users');
    }

    public function logs(): void
    {
        Auth::requireRole(['Super Admin', 'Administrator']);
        $logs = EmailLog::recent(200);
        View::render('admin/logs', [
            'title' => 'Activity logs',
            'logs' => $logs,
            'activeNav' => 'admin-logs',
        ]);
    }

    private function savePermissions(int $userId, array $readIds, array $sendIds): void
    {
        $readIds = array_map('intval', $readIds);
        $sendIds = array_map('intval', $sendIds);
        $mailboxes = Mailbox::all();
        foreach ($mailboxes as $mb) {
            $mid = (int)$mb['id'];
            $read = in_array($mid, $readIds, true);
            $send = in_array($mid, $sendIds, true);
            if ($read || $send) {
                MailboxPermission::assign($userId, $mid, $read, $send, false);
            } else {
                // remove permission if exists
                \App\Services\Database::pdo()->prepare('DELETE FROM mailbox_permissions WHERE user_id=? AND mailbox_id=?')->execute([$userId, $mid]);
            }
        }
    }

    private function roleById(int $id): ?array
    {
        $stmt = \App\Services\Database::pdo()->prepare('SELECT * FROM roles WHERE id=? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function flash(string $type, string $message): void
    {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    }

    private function pullFlash(): ?array
    {
        $f = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $f;
    }
}
