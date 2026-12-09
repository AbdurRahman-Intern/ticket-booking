<?php

namespace App\Http\Controllers\Admin;

use App\Models\Announcement;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Model;

class AnnouncementController extends CrudController
{
    protected function model(): string
    {
        return Announcement::class;
    }

    protected function title(): string
    {
        return 'Announcements';
    }

    protected function path(): string
    {
        return '/admin/announcements';
    }

    protected function columns(): array
    {
        return [Ui::column('title', 'Title'), Ui::column('body', 'Message'), Ui::column('active', 'Visible', 'bool')];
    }

    protected function cells(Model $r): array
    {
        return ['title' => $r->title, 'body' => $r->body, 'active' => $r->is_active];
    }

    protected function fields(?Model $r): array
    {
        return [
            Ui::field('title', 'Title', 'text', ['required' => true, 'default' => $r?->title]),
            Ui::field('body', 'Message', 'textarea', ['required' => true, 'default' => $r?->body]),
            Ui::field('is_active', 'Visible to agencies', 'checkbox', ['default' => $r?->is_active ?? true]),
        ];
    }

    protected function rules(?Model $r): array
    {
        return ['title' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:2000'], 'is_active' => ['boolean']];
    }
}
