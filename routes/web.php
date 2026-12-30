<?php
declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\MailController;
use App\Controllers\AdminController;
use App\Controllers\MailboxController;
use App\Controllers\InstallController;
use App\Controllers\SettingsController;

return [
    'GET'  => [
        'login'            => [AuthController::class, 'showLogin'],
        'logout'           => [AuthController::class, 'logout'],
        'install'          => [InstallController::class, 'index'],
        'dashboard'        => [DashboardController::class, 'index'],
        'inbox'            => [MailController::class, 'inbox'],
        'sent'             => [MailController::class, 'sent'],
        'drafts'           => [MailController::class, 'drafts'],
        'starred'          => [MailController::class, 'starred'],
        'archive'          => [MailController::class, 'archive'],
        'spam'             => [MailController::class, 'spam'],
        'trash'            => [MailController::class, 'trash'],
        'message'          => [MailController::class, 'show'],
        'compose'          => [MailController::class, 'compose'],
        'attachment'       => [MailController::class, 'attachment'],
        'sync'             => [MailController::class, 'sync'],
        'admin/users'      => [AdminController::class, 'users'],
        'admin/users/create' => [AdminController::class, 'createUserForm'],
        'admin/users/edit' => [AdminController::class, 'editUserForm'],
        'admin/mailboxes'  => [MailboxController::class, 'index'],
        'admin/mailboxes/create' => [MailboxController::class, 'createForm'],
        'admin/mailboxes/edit'   => [MailboxController::class, 'editForm'],
        'admin/logs'       => [AdminController::class, 'logs'],
        'settings'         => [SettingsController::class, 'index'],
        'password/forgot'  => [AuthController::class, 'forgotForm'],
        'password/reset'   => [AuthController::class, 'resetForm'],
    ],
    'POST' => [
        'login'            => [AuthController::class, 'login'],
        'install'          => [InstallController::class, 'install'],
        'compose/send'     => [MailController::class, 'send'],
        'compose/save'     => [MailController::class, 'saveDraft'],
        'message/star'     => [MailController::class, 'toggleStar'],
        'message/read'     => [MailController::class, 'toggleRead'],
        'message/delete'   => [MailController::class, 'delete'],
        'message/archive'  => [MailController::class, 'archiveAction'],
        'message/spam'     => [MailController::class, 'spamAction'],
        'message/move'     => [MailController::class, 'move'],
        'message/bulk'     => [MailController::class, 'bulk'],
        'admin/users/create' => [AdminController::class, 'createUser'],
        'admin/users/edit' => [AdminController::class, 'updateUser'],
        'admin/users/delete' => [AdminController::class, 'deleteUser'],
        'admin/mailboxes/create' => [MailboxController::class, 'create'],
        'admin/mailboxes/edit'   => [MailboxController::class, 'update'],
        'admin/mailboxes/delete' => [MailboxController::class, 'delete'],
        'admin/mailboxes/test-smtp' => [MailboxController::class, 'testSmtp'],
        'admin/mailboxes/test-imap' => [MailboxController::class, 'testImap'],
        'settings'         => [SettingsController::class, 'update'],
        'settings/signature' => [SettingsController::class, 'updateSignature'],
        'password/forgot'  => [AuthController::class, 'forgot'],
        'password/reset'   => [AuthController::class, 'reset'],
    ],
];
