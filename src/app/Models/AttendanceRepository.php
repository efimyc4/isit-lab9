<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDOStatement;

final class AttendanceRepository
{
    private function run(string $sql, array $params = []): PDOStatement
    {
        $statement = Database::connection()->prepare($sql);
        $statement->execute($params);
        return $statement;
    }

    private const LESSONS = '
        SELECT l.id, l.group_id, l.teacher_id, l.starts_at, l.room, g.code AS group_code, d.title AS discipline
        FROM lessons l JOIN study_groups g ON g.id = l.group_id
        JOIN disciplines d ON d.id = l.discipline_id';

    public function lessons(?int $teacherId): array
    {
        $where = $teacherId === null ? '' : ' WHERE l.teacher_id = :teacher';
        $params = $teacherId === null ? [] : ['teacher' => $teacherId];
        return $this->run(self::LESSONS . $where . ' ORDER BY l.starts_at DESC, l.id DESC', $params)->fetchAll();
    }

    public function lesson(int $id): ?array
    {
        return $this->run(self::LESSONS . ' WHERE l.id = :id', ['id' => $id])->fetch() ?: null;
    }

    public function roster(int $lesson): array
    {
        return $this->run(
            'SELECT s.id AS student_id, s.full_name AS student, a.status, a.note
             FROM lessons l JOIN students s ON s.group_id = l.group_id
             LEFT JOIN attendance a ON a.lesson_id = l.id AND a.student_id = s.id
             WHERE l.id = :lesson ORDER BY s.full_name, s.id',
            ['lesson' => $lesson]
        )->fetchAll();
    }

    public function list(array $filters, string $sort): array
    {
        $where = [];
        $params = [];
        foreach (['student_id' => 'a.student_id', 'teacher_id' => 'l.teacher_id', 'group_id' => 'a.group_id',
                  'lesson_id' => 'a.lesson_id', 'status' => 'a.status'] as $name => $column) {
            if (isset($filters[$name])) {
                $where[] = "$column = :$name";
                $params[$name] = $filters[$name];
            }
        }
        if (($filters['q'] ?? '') !== '') {
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $where[] = '(s.full_name COLLATE "und-x-icu" ILIKE :student_query OR d.title COLLATE "und-x-icu" ILIKE :discipline_query)';
            $params['student_query'] = $like;
            $params['discipline_query'] = $like;
        }
        $direction = $sort === 'time' ? 'ASC' : 'DESC';
        $condition = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        return $this->run(
            'SELECT a.lesson_id, a.student_id, a.status, a.note, a.marked_at, l.starts_at, s.full_name AS student,
                    d.title AS discipline, g.code AS group_code
             FROM attendance a JOIN lessons l ON l.id = a.lesson_id
             JOIN students s ON s.id = a.student_id JOIN disciplines d ON d.id = l.discipline_id
             JOIN study_groups g ON g.id = a.group_id' . $condition .
            " ORDER BY a.marked_at $direction, a.lesson_id $direction, a.student_id $direction",
            $params
        )->fetchAll();
    }

    public function find(int $lesson, int $student): ?array
    {
        return $this->run(
            'SELECT lesson_id, student_id, status, note, marked_at FROM attendance
             WHERE lesson_id = :lesson AND student_id = :student',
            compact('lesson', 'student')
        )->fetch() ?: null;
    }

    public function add(int $lesson, int $student, int $group, string $status, ?string $note): array
    {
        return $this->run(
            'INSERT INTO attendance (lesson_id, student_id, group_id, status, note)
             VALUES (:lesson, :student, :group, :status, :note)
             RETURNING lesson_id, student_id, status, note, marked_at',
            compact('lesson', 'student', 'group', 'status', 'note')
        )->fetch();
    }

    public function update(int $lesson, int $student, array $changes): ?array
    {
        $sets = [];
        foreach (['status', 'note'] as $field) {
            if (array_key_exists($field, $changes)) {
                $sets[] = "$field = :$field";
            }
        }
        $sets[] = 'marked_at = LOCALTIMESTAMP';
        return $this->run(
            'UPDATE attendance SET ' . implode(', ', $sets) .
            ' WHERE lesson_id = :lesson AND student_id = :student RETURNING lesson_id, student_id, status, note, marked_at',
            $changes + compact('lesson', 'student')
        )->fetch() ?: null;
    }

    public function delete(int $lesson, int $student): bool
    {
        return $this->run('DELETE FROM attendance WHERE lesson_id = :lesson AND student_id = :student',
            compact('lesson', 'student'))->rowCount() > 0;
    }

    public function report(): array
    {
        return $this->run(
            'SELECT group_code, SUM(marked)::integer AS marked, SUM(attended)::integer AS attended,
                    SUM(absent)::integer AS absent, SUM(excused)::integer AS excused
             FROM attendance_report GROUP BY group_code ORDER BY group_code'
        )->fetchAll();
    }
}
