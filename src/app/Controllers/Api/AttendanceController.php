<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Models\AttendanceRepository;

final class AttendanceController
{
    private const STATUSES = ['present', 'absent', 'late', 'excused'];

    public function __construct(private AttendanceRepository $repository = new AttendanceRepository())
    {
    }

    public function lessons(): void
    {
        $user = require_role('admin', 'teacher');
        json_response($this->repository->lessons($user['teacher_id']));
    }

    public function lesson(string $id): void
    {
        json_response($this->authorizedLesson($id));
    }

    public function roster(string $id): void
    {
        $lesson = $this->authorizedLesson($id);
        json_response($this->repository->roster($lesson['id']));
    }

    public function index(): void
    {
        $user = require_role('admin', 'teacher');
        [$filter, $sort] = $this->filters();
        foreach (['lesson_id', 'group_id'] as $name) {
            if (array_key_exists($name, $_GET)) {
                $n = filter_var($_GET[$name], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
                if ($n === false) {
                    json_error('Ошибка проверки данных', 422, [$name => 'Укажите положительный номер']);
                }
                $filter[$name] = $n;
            }
        }
        $filter['teacher_id'] = $user['teacher_id'];
        json_response($this->repository->list($filter, $sort));
    }

    public function mine(): void
    {
        $user = require_role('student');
        [$filter, $sort] = $this->filters();
        $filter['student_id'] = $user['student_id'];
        json_response($this->repository->list($filter, $sort));
    }

    public function show(string $id, string $student): void
    {
        $lesson = $this->authorizedLesson($id);
        $row = $this->repository->find($lesson['id'], $this->id($student));
        if ($row === null) {
            json_error('Отметка не найдена', 404);
        }
        json_response($row);
    }

    public function store(string $id): void
    {
        $lesson = $this->authorizedLesson($id);
        $data = json_input();
        $student = $data['student_id'] ?? null;
        if (!is_int($student) || $student < 1 || $student > 2147483647) {
            json_error('Ошибка проверки данных', 422, ['student_id' => 'Выберите студента']);
        }
        $changes = $this->changes($data, true);
        $row = $this->repository->add($lesson['id'], $student, $lesson['group_id'], $changes['status'], $changes['note'] ?? null);
        header("Location: /api/lessons/{$lesson['id']}/attendance/$student");
        json_response($row, 201);
    }

    public function update(string $id, string $student): void
    {
        $lesson = $this->authorizedLesson($id);
        $row = $this->repository->update($lesson['id'], $this->id($student),
            $this->changes(json_input(), $_SERVER['REQUEST_METHOD'] === 'PUT'));
        if ($row === null) {
            json_error('Отметка не найдена', 404);
        }
        json_response($row);
    }

    public function destroy(string $id, string $student): void
    {
        $lesson = $this->authorizedLesson($id);
        if (!$this->repository->delete($lesson['id'], $this->id($student))) {
            json_error('Отметка не найдена', 404);
        }
        no_content();
    }

    public function report(): void
    {
        require_role('admin');
        json_response($this->repository->report());
    }

    private function authorizedLesson(string $id): array
    {
        $user = require_role('admin', 'teacher');
        $lesson = $this->repository->lesson($this->id($id));
        if ($lesson === null) {
            json_error('Занятие не найдено', 404);
        }
        if ($user['role'] === 'teacher' && $lesson['teacher_id'] !== $user['teacher_id']) {
            json_error('Это занятие другого преподавателя', 403);
        }
        return $lesson;
    }

    private function id(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
        if ($id === false) {
            json_error('Запись не найдена', 404);
        }
        return $id;
    }

    private function filters(): array
    {
        $status = $_GET['status'] ?? '';
        $sort = $_GET['sort'] ?? '-time';
        $q = $_GET['q'] ?? '';
        if ($status !== '' && !in_array($status, self::STATUSES, true)) {
            json_error('Ошибка проверки данных', 422, ['status' => 'Выберите допустимый статус']);
        }
        if (!in_array($sort, ['time', '-time'], true)) {
            json_error('Ошибка проверки данных', 422, ['sort' => 'Допустимы time и -time']);
        }
        if (!is_string($q) || mb_strlen($q) > 120) {
            json_error('Ошибка проверки данных', 422, ['q' => 'Запрос должен быть строкой до 120 символов']);
        }
        return [array_filter(['status' => $status, 'q' => trim($q)], fn($value) => $value !== ''), $sort];
    }

    private function changes(array $data, bool $statusRequired): array
    {
        $errors = [];
        $changes = [];
        if ($statusRequired || array_key_exists('status', $data)) {
            if (!in_array($data['status'] ?? null, self::STATUSES, true)) {
                $errors['status'] = 'Выберите допустимый статус';
            } else {
                $changes['status'] = $data['status'];
            }
        }
        if (array_key_exists('note', $data)) {
            if ($data['note'] !== null && (!is_string($data['note']) || mb_strlen($data['note']) > 200)) {
                $errors['note'] = 'Комментарий должен быть строкой до 200 символов';
            } else {
                $note = trim($data['note'] ?? '');
                $changes['note'] = $note === '' ? null : $note;
            }
        }
        if ($errors || $changes === []) {
            json_error('Ошибка проверки данных', 422, $errors ?: ['status' => 'Передайте статус или комментарий']);
        }
        return $changes;
    }
}
