<?php
namespace App\Controllers;

use App\Models\GroupModel;
use App\View;

class GroupController
{
    private GroupModel $groups;

    public function __construct()
    {
        $this->groups = new GroupModel(db());
    }

    public function index(): void
    {
        View::render('groups/list', [
            'title'  => 'Study Groups',
            'groups' => $this->groups->all(),
            'me'     => currentUserId(),
        ]);
    }

    public function addForm(): void
    {
        requireLogin();
        $this->showAddForm($this->emptyValues(), []);
    }

    public function add(): void
    {
        $userId = requireLogin();

        $values = $this->readForm();
        $errors = $this->groups->errors($values);
        if ($errors !== []) {
            $this->showAddForm($values, $errors);
            return;
        }

        $this->groups->create($values, $userId);
        redirect('/');
    }

    public function editForm(int $id): void
    {
        $group = $this->ownedGroup($id);

        $values = [
            'course_code' => $group['course_code'],
            'title'       => $group['title'],
            'description' => $group['description'],
            'meets_at'    => GroupModel::toFormTime($group['meets_at']),
            'location'    => $group['location'],
            'capacity'    => (string) $group['capacity'],
        ];
        $this->showEditForm($id, $values, []);
    }

    public function edit(int $id): void
    {
        $this->ownedGroup($id);

        $values = $this->readForm();
        $errors = $this->groups->errors($values);
        if ($errors !== []) {
            $this->showEditForm($id, $values, $errors);
            return;
        }

        $this->groups->update($id, $values);
        redirect('/');
    }

    public function delete(int $id): void
    {
        $this->ownedGroup($id);

        $this->groups->delete($id);
        redirect('/');
    }


    private function ownedGroup(int $id): array
    {
        $userId = requireLogin();

        $group = $this->groups->find($id);
        if ($group === null) {
            notFound();
        }
        if ($group['owner_id'] !== $userId) {
            forbidden();
        }
        return $group;
    }

    private function readForm(): array
    {
        $field = fn(string $name): string => is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';

        return [
            'course_code' => strtoupper($field('course_code')),
            'title'       => $field('title'),
            'description' => $field('description'),
            'meets_at'    => $field('meets_at'),
            'location'    => $field('location'),
            'capacity'    => $field('capacity'),
        ];
    }

    private function emptyValues(): array
    {
        return [
            'course_code' => '', 'title' => '', 'description' => '',
            'meets_at' => '', 'location' => '', 'capacity' => '',
        ];
    }

    private function showAddForm(array $values, array $errors): void
    {
        View::render('groups/add', [
            'title'       => 'Add a study group',
            'values'      => $values,
            'errors'      => $errors,
            'action'      => url('/groups/add'),
            'submitLabel' => 'Create group',
        ]);
    }

    private function showEditForm(int $id, array $values, array $errors): void
    {
        View::render('groups/edit', [
            'title'       => 'Edit study group',
            'values'      => $values,
            'errors'      => $errors,
            'action'      => url('/groups/' . $id . '/edit'),
            'submitLabel' => 'Save changes',
        ]);
    }
}