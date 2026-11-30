<?php

namespace App\Support;

/** أسماء مفهومة للصلاحيات والأدوار في لوحة الإدارة (الاسم التقني يبقى كما هو) */
class PermissionLabels
{
    /** @return array<string, string> */
    public static function permissions(): array
    {
        return [
            'books.manage' => __('Upload books and use their tools (files, PDF processing, AI processing, covers)'),
            'books.view' => __('View books'),
            'books.create' => __('Create books'),
            'books.edit' => __('Edit books'),
            'books.delete' => __('Delete books'),
            'files.view' => __('View files'),
            'files.upload' => __('Upload files'),
            'files.edit' => __('Edit files'),
            'files.delete' => __('Delete files'),
            'files.manage' => __('Manage files'),
            'ai.process' => __('Run AI processing'),
            'ai.history' => __('View processing history'),
            'ai.results' => __('View processing results'),
            'users.view' => __('View users'),
            'users.create' => __('Create users'),
            'users.edit' => __('Edit users'),
            'users.delete' => __('Delete users'),
            'roles.view' => __('View roles'),
            'roles.create' => __('Create roles'),
            'roles.edit' => __('Edit roles'),
            'roles.delete' => __('Delete roles'),
            'prompts.view' => __('View AI prompts'),
            'prompts.create' => __('Create AI prompts'),
            'prompts.edit' => __('Edit AI prompts'),
            'prompts.delete' => __('Delete AI prompts'),
            'admin.access' => __('Access the administration'),
        ];
    }

    public static function permission(string $name): string
    {
        return self::permissions()[$name] ?? $name;
    }

    public static function role(string $name): string
    {
        return [
            'super_admin' => __('Super admin'),
            'admin' => __('Admin'),
            'moderator' => __('Moderator'),
            'user' => __('User'),
        ][$name] ?? $name;
    }

    /** أدوار أساسية لا تُحذف ولا يُغيَّر اسمها (يعتمد عليها الكود) */
    public const CORE_ROLES = ['super_admin', 'admin', 'moderator', 'user'];
}
