BEGIN;

INSERT INTO study_groups (code, admission_year) VALUES
    ('ИТД-31', 2024), ('ПИ-31', 2024), ('ИС-21', 2025);

INSERT INTO students (group_id, student_number, full_name) VALUES
    (1, 'У-1001', 'Андрей Соколов'),
    (1, 'У-1002', 'Ирина Белова'),
    (2, 'У-1003', 'Мария Орлова'),
    (2, 'У-1004', 'Павел Волков'),
    (3, 'У-1005', 'Олег Миронов');

INSERT INTO student_profiles (student_id, email, phone) VALUES
    (1, 'student1@example.com', NULL),
    (2, 'student2@example.com', '+70000000002'),
    (3, NULL, NULL);

INSERT INTO teachers (full_name, email) VALUES
    ('Ольга Морозова', 'teacher1@example.com'),
    ('Дмитрий Новиков', 'teacher2@example.com'),
    ('Елена Лебедева', 'teacher3@example.com');

INSERT INTO disciplines (code, title) VALUES
    ('DB', 'Базы данных'), ('WEB', 'Веб-разработка'), ('MATH', 'Высшая математика');

INSERT INTO lessons (group_id, discipline_id, teacher_id, starts_at, room) VALUES
    (1, 1, 1, '2026-09-07 09:00', '301'),
    (1, 2, 2, '2026-09-07 11:00', '305'),
    (2, 1, 1, '2026-09-08 09:00', '301'),
    (2, 3, 3, '2026-09-08 11:00', '202'),
    (3, 3, NULL, '2026-09-09 09:00', NULL);

INSERT INTO attendance (lesson_id, student_id, group_id, status, marked_at, note) VALUES
    (1, 1, 1, 'present', '2026-09-07 09:10', NULL),
    (1, 2, 1, 'late',    '2026-09-07 09:10', 'Опоздание на 5 минут'),
    (2, 1, 1, 'absent',  '2026-09-07 11:10', NULL),
    (3, 3, 2, 'present', '2026-09-08 09:10', NULL),
    (3, 4, 2, 'excused', '2026-09-08 09:10', 'Есть справка'),
    (4, 4, 2, 'present', '2026-09-08 11:10', NULL);

-- Учебный пароль у всех 123456, в базе лежит bcrypt-хеш.
INSERT INTO users (name, email, role, password_hash, teacher_id, student_id) VALUES
    ('Администратор', 'admin@example.com', 'admin', '$2y$10$MR6Rb8Xjvy/Y6fBO.7olyOTGEZ7LY1A7IwRn.ongWgKO.gLtV/Vsa', NULL, NULL),
    ('Ольга Морозова', 'teacher1@example.com', 'teacher', '$2y$10$MR6Rb8Xjvy/Y6fBO.7olyOTGEZ7LY1A7IwRn.ongWgKO.gLtV/Vsa', 1, NULL),
    ('Дмитрий Новиков', 'teacher2@example.com', 'teacher', '$2y$10$MR6Rb8Xjvy/Y6fBO.7olyOTGEZ7LY1A7IwRn.ongWgKO.gLtV/Vsa', 2, NULL),
    ('Андрей Соколов', 'student1@example.com', 'student', '$2y$10$MR6Rb8Xjvy/Y6fBO.7olyOTGEZ7LY1A7IwRn.ongWgKO.gLtV/Vsa', NULL, 1),
    ('Ирина Белова', 'student2@example.com', 'student', '$2y$10$MR6Rb8Xjvy/Y6fBO.7olyOTGEZ7LY1A7IwRn.ongWgKO.gLtV/Vsa', NULL, 2);

COMMIT;
