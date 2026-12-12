<?php
namespace App\Models;

use PDO;
use Throwable;

class GroupModel
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT g.id, g.owner_id, g.course_code, g.title, g.meets_at, g.location, g.capacity,
                    u.display_name AS owner,
                    g.capacity - COUNT(m.user_id) AS places_left
             FROM study_groups g
             JOIN users u ON u.id = g.owner_id
             LEFT JOIN memberships m ON m.group_id = g.id
             GROUP BY g.id, u.display_name
             ORDER BY g.meets_at ASC, g.id ASC'
        );
        $stmt->execute();

        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['id']          = (int) $row['id'];
            $row['owner_id']    = (int) $row['owner_id'];
            $row['capacity']    = (int) $row['capacity'];
            $row['places_left'] = (int) $row['places_left'];
        }
        return $rows;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, owner_id, course_code, title, description, meets_at, location, capacity
             FROM study_groups
             WHERE id = ?'
        );
        $stmt->execute([$id]);

        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }
        $row['id']       = (int) $row['id'];
        $row['owner_id'] = (int) $row['owner_id'];
        $row['capacity'] = (int) $row['capacity'];
        return $row;
    }

    public function errors(array $group): array
    {
        $errors = [];

        $code = $group['course_code'];
        if ($code === '') {
            $errors['course_code'] = 'Course code cannot be empty.';
        } elseif (mb_strlen($code) !== 8 || !ctype_alpha(substr($code, 0, 4)) || !ctype_digit(substr($code, 4))) {
            $errors['course_code'] = 'Course code must be 4 letters followed by 4 digits, like COMP1230.';
        }

        $title = $group['title'];
        if ($title === '') {
            $errors['title'] = 'Title cannot be empty.';
        } elseif (mb_strlen($title) < 3 || mb_strlen($title) > 80) {
            $errors['title'] = 'Title must be 3 to 80 characters.';
        }

        $description = $group['description'];
        if ($description === '') {
            $errors['description'] = 'Description cannot be empty.';
        } elseif (mb_strlen($description) > 1000) {
            $errors['description'] = 'Description must be 1000 characters or fewer.';
        }

        $meetsAt = $group['meets_at'];
        if ($meetsAt === '') {
            $errors['meets_at'] = 'Meeting time cannot be empty.';
        } elseif (!self::isRealDateTime($meetsAt)) {
            $errors['meets_at'] = 'Meeting time must be a real date and time.';
        }

        $location = $group['location'];
        if ($location === '') {
            $errors['location'] = 'Location cannot be empty.';
        } elseif (mb_strlen($location) > 80) {
            $errors['location'] = 'Location must be 80 characters or fewer.';
        }

        $capacity = $group['capacity'];
        if ($capacity === '') {
            $errors['capacity'] = 'Capacity cannot be empty.';
        } elseif (!ctype_digit($capacity) || (int) $capacity < 2 || (int) $capacity > 10) {
            $errors['capacity'] = 'Capacity must be a whole number from 2 to 10.';
        }

        return $errors;
    }

    public function create(array $group, int $ownerId): int
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO study_groups (owner_id, course_code, title, description, meets_at, location, capacity)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $ownerId,
                $group['course_code'],
                $group['title'],
                $group['description'],
                self::toDatabaseTime($group['meets_at']),
                $group['location'],
                (int) $group['capacity'],
            ]);
            $id = (int) $this->pdo->lastInsertId();

            $stmt = $this->pdo->prepare('INSERT INTO memberships (user_id, group_id) VALUES (?, ?)');
            $stmt->execute([$ownerId, $id]);

            $this->pdo->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function update(int $id, array $group): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE study_groups
             SET course_code = ?, title = ?, description = ?, meets_at = ?, location = ?, capacity = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $group['course_code'],
            $group['title'],
            $group['description'],
            self::toDatabaseTime($group['meets_at']),
            $group['location'],
            (int) $group['capacity'],
            $id,
        ]);
    }

    public function delete(int $id): void
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM memberships WHERE group_id = ?')->execute([$id]);
            $this->pdo->prepare('DELETE FROM study_groups WHERE id = ?')->execute([$id]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function toDatabaseTime(string $formValue): string
    {
        return str_replace('T', ' ', $formValue) . ':00';
    }

    public static function toFormTime(string $databaseValue): string
    {
        return str_replace(' ', 'T', substr($databaseValue, 0, 16));
    }

    private static function isRealDateTime(string $value): bool
    {
        if (strlen($value) !== 16
            || !preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/', $value, $m)) {
            return false;
        }
        return checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            && (int) $m[4] <= 23
            && (int) $m[5] <= 59;
    }
}