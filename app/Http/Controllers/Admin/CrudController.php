<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Support\Ui;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shared list / create / edit logic for simple admin records. A subclass only
 * describes its model, columns, form fields and validation rules.
 */
abstract class CrudController extends Controller
{
    /** @return class-string<Model> */
    abstract protected function model(): string;

    abstract protected function title(): string;

    abstract protected function path(): string;

    abstract protected function columns(): array;

    abstract protected function cells(Model $record): array;

    abstract protected function fields(?Model $record): array;

    abstract protected function rules(?Model $record): array;

    /** Convert validated input into database columns. */
    protected function prepare(array $data, Request $request, ?Model $record): array
    {
        return $data;
    }

    protected function rowActions(Model $record): array
    {
        return [];
    }

    protected function description(): ?string
    {
        return null;
    }

    public function index(): Response
    {
        return Inertia::render('shared/list', [
            'title' => $this->title(),
            'description' => $this->description(),
            'actions' => [Ui::action('Add new', $this->path(), 'post', 'default', fields: $this->fields(null))],
            'columns' => $this->columns(),
            'rows' => Ui::paginate($this->model()::query()->latest('id'), fn (Model $record) => [
                'id' => $record->getKey(),
                'cells' => $this->cells($record),
                'actions' => [
                    Ui::action('Edit', "{$this->path()}/{$record->getKey()}", 'post', 'outline', fields: $this->fields($record)),
                    ...$this->rowActions($record),
                ],
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        return $this->save($request, $this->model()::findOrFail($id));
    }

    private function save(Request $request, ?Model $record): RedirectResponse
    {
        $rules = $this->rules($record); // may normalise input before validation
        $data = $this->prepare($request->validate($rules), $request, $record);
        $record ? $record->update($data) : $record = $this->model()::create($data);
        // Record which fields changed, never their (possibly secret) values.
        AuditLogger::log(strtolower(class_basename($record)).'.saved', (string) $record->getKey(), ['fields' => array_keys($data)]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved.']);

        return back();
    }
}
