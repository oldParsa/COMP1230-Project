<?php

namespace App\Models;

use PDO;

class MembershipModel
{
    public const OK        = 'ok';
    public const NOT_FOUND = 'not found';
    public const IS_OWNER  = 'owner';
    public const ALREADY   = 'already a member';
    public const NOT_IN    = 'not a member';
    public const FULL      = 'full';

    public function __construct(private PDO $pdo)
    {
    }

    public function findGroup(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT g.id, g.owner_id, g.course_code, g.title, g.description, g.meets_at,
                    g.location, g.capacity, u.display_name AS owner,
                    g.capacity - COUNT(m.user_id) AS places_left
             FROM study_groups g
             JOIN users u ON u.id = g.owner_id
             LEFT JOIN memberships m ON m.group_id = g.id
             WHERE g.id = ?
             GROUP BY g.id, u.display_name'
        );
        $stmt->execute([$id]);
        $group = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($group === false) {
            return null;
        }
        return $this->numbers($group);
    }

    public function members(int $groupId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.user_id, u.display_name, m.joined_at
             FROM memberships m
             JOIN users u ON u.id = m.user_id
             WHERE m.group_id = ?
             ORDER BY m.joined_at, m.user_id'
        );
        $stmt->execute([$groupId]);

        $members = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['user_id'] = (int) $row['user_id'];
            $members[] = $row;
        }
        return $members;
    }

    public function isMember(int $groupId, int $userId): bool
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM memberships WHERE group_id = ? AND user_id = ?');
        $stmt->execute([$groupId, $userId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function join(int $groupId, int $userId): string
    {
        $stmt = $this->pdo->prepare('SELECT owner_id, capacity FROM study_groups WHERE id = ?');
        $stmt->execute([$groupId]);
        $group = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($group === false) {
            return self::NOT_FOUND;
        }
        if ((int) $group['owner_id'] === $userId) {
            return self::IS_OWNER;
        }
        if ($this->isMember($groupId, $userId)) {
            return self::ALREADY;
        }

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM memberships WHERE group_id = ?');
        $stmt->execute([$groupId]);
        if ((int) $stmt->fetchColumn() >= (int) $group['capacity']) {
            return self::FULL;
        }

        $stmt = $this->pdo->prepare('INSERT INTO memberships (user_id, group_id) VALUES (?, ?)');
        $stmt->execute([$userId, $groupId]);
        return self::OK;
    }

    public function leave(int $groupId, int $userId): string
    {
        $stmt = $this->pdo->prepare('SELECT owner_id FROM study_groups WHERE id = ?');
        $stmt->execute([$groupId]);
        $ownerId = $stmt->fetchColumn();

        if ($ownerId === false) {
            return self::NOT_FOUND;
        }
        if ((int) $ownerId === $userId) {
            return self::IS_OWNER;
        }

        $stmt = $this->pdo->prepare('DELETE FROM memberships WHERE user_id = ? AND group_id = ?');
        $stmt->execute([$userId, $groupId]);

        if ($stmt->rowCount() === 0) {
            return self::NOT_IN;
        }
        return self::OK;
    }

    public function owned(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT g.id, g.owner_id, g.course_code, g.title, g.meets_at, g.location, g.capacity,
                    u.display_name AS owner,
                    g.capacity - COUNT(m.user_id) AS places_left
             FROM study_groups g
             JOIN users u ON u.id = g.owner_id
             LEFT JOIN memberships m ON m.group_id = g.id
             WHERE g.owner_id = ?
             GROUP BY g.id, u.display_name
             ORDER BY g.meets_at, g.id'
        );
        $stmt->execute([$userId]);
        return $this->allNumbers($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function joined(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT g.id, g.owner_id, g.course_code, g.title, g.meets_at, g.location, g.capacity,
                    u.display_name AS owner,
                    g.capacity - COUNT(m.user_id) AS places_left
             FROM study_groups g
             JOIN users u ON u.id = g.owner_id
             LEFT JOIN memberships m ON m.group_id = g.id
             WHERE g.owner_id <> ?
               AND g.id IN (SELECT group_id FROM memberships WHERE user_id = ?)
             GROUP BY g.id, u.display_name
             ORDER BY g.meets_at, g.id'
        );
        $stmt->execute([$userId, $userId]);
        return $this->allNumbers($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function upcoming(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT g.id, g.course_code, g.title, g.meets_at, g.location, g.capacity,
                    g.capacity - COUNT(m.user_id) AS places_left,
                    u.display_name AS owner
             FROM study_groups g
             JOIN users u ON u.id = g.owner_id
             LEFT JOIN memberships m ON m.group_id = g.id
             WHERE g.meets_at > NOW()
             GROUP BY g.id, u.display_name
             ORDER BY g.meets_at, g.id'
        );
        $stmt->execute();

        $groups = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $groups[] = [
                'id'          => (int) $row['id'],
                'course_code' => $row['course_code'],
                'title'       => $row['title'],
                'meets_at'    => $row['meets_at'],
                'location'    => $row['location'],
                'capacity'    => (int) $row['capacity'],
                'places_left' => (int) $row['places_left'],
                'owner'       => $row['owner'],
            ];
        }
        return $groups;
    }

    private function numbers(array $group): array
    {
        $group['id']          = (int) $group['id'];
        $group['owner_id']    = (int) $group['owner_id'];
        $group['capacity']    = (int) $group['capacity'];
        $group['places_left'] = (int) $group['places_left'];
        return $group;
    }

    private function allNumbers(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[] = $this->numbers($row);
        }
        return $groups;
    }
}
