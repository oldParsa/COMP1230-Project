<?php

namespace App\Controllers;

use App\Models\MembershipModel;
use App\View;

class MembershipController
{
    private const MESSAGES = [
        MembershipModel::FULL     => 'This study group is full.',
        MembershipModel::ALREADY  => 'You are already a member of this study group.',
        MembershipModel::NOT_IN   => 'You are not a member of this study group.',
        MembershipModel::IS_OWNER => 'The owner cannot join or leave their own study group.',
    ];

    public function __construct(private MembershipModel $memberships)
    {
    }

    public function show(int $id): void
    {
        $group = $this->memberships->findGroup($id);
        if ($group === null) {
            notFound();
        }

        $me      = currentUserId();
        $members = $this->memberships->members($id);

        $isMember = false;
        foreach ($members as $member) {
            if ($member['user_id'] === $me) {
                $isMember = true;
            }
        }

        View::render('groups/show', [
            'title'    => $group['title'],
            'group'    => $group,
            'members'  => $members,
            'me'       => $me,
            'isOwner'  => $me === $group['owner_id'],
            'isMember' => $isMember,
            'error'    => takeError(),
        ]);
    }

    public function join(int $id): void
    {
        $me = requireLogin();
        $result = $this->memberships->join($id, $me);
        $this->afterChange($id, $result);
    }

    public function leave(int $id): void
    {
        $me = requireLogin();
        $result = $this->memberships->leave($id, $me);
        $this->afterChange($id, $result);
    }

    public function myGroups(): void
    {
        $me = requireLogin();

        View::render('my-groups', [
            'title'  => 'My groups',
            'owned'  => $this->memberships->owned($me),
            'joined' => $this->memberships->joined($me),
        ]);
    }

    public function membersCsv(int $id): void
    {
        $me = requireLogin();

        $group = $this->memberships->findGroup($id);
        if ($group === null) {
            notFound();
        }
        if ($group['owner_id'] !== $me) {
            forbidden('You can only change your own study groups.');
        }

        $rows = [];
        foreach ($this->memberships->members($id) as $member) {
            $rows[] = [$member['display_name'], $member['joined_at']];
        }
        csvDownload('group-' . $id . '-members.csv', ['display_name', 'joined_at'], $rows);
    }

    private function afterChange(int $id, string $result): void
    {
        if ($result === MembershipModel::NOT_FOUND) {
            notFound();
        }
        if ($result !== MembershipModel::OK) {
            $_SESSION['error'] = self::MESSAGES[$result];
        }
        redirect('/groups/' . $id);
    }
}
