<?php
// tests/api-tests.php — автоматические тесты API (комплексная проверка серверной части).
//
// Запуск (сервер должен быть запущен: php -S localhost:8000 -t public):
//     php tests/api-tests.php
//     php tests/api-tests.php http://localhost:8000     # другой адрес сервера
//
// Тест — это запрос и проверка ответа. Каждая проверка печатает PASS (прошла) или FAIL (не прошла) и пояснение.
// В начале база данных возвращается к исходному состоянию (bin/reset-db.php), поэтому тесты можно запускать сколько угодно раз.
// Код завершения 0 — все проверки прошли, 1 — есть ошибки (удобно для автоматического запуска).

declare(strict_types=1);

$base = rtrim($argv[1] ?? 'http://localhost:8000', '/');
$root = dirname(__DIR__);

// ---------------------------------------------------------------------
// Инструменты теста (ГОТОВО)
// ---------------------------------------------------------------------

// Отправляет запрос. Возвращает ['status' => 200, 'headers' => [...], 'json' => [...], 'body' => '...'].
function call(string $method, string $path, ?array $body = null, ?string $token = null, ?string $rawBody = null): array
{
    global $base;
    $headers = ['Accept: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    $content = $rawBody ?? ($body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE) : null);
    if ($content !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    $context = stream_context_create(['http' => [
        'method' => $method, 'header' => implode("\r\n", $headers), 'content' => $content ?? '',
        'ignore_errors' => true,                           // коды 4xx и 5xx — это тоже ответ, а не сбой
        'timeout' => 10,
    ]]);
    $text = @file_get_contents($base . $path, false, $context);
    if ($text === false) {
        fwrite(STDERR, "Не удалось подключиться к $base. Запущен ли сервер (php -S localhost:8000 -t public)?\n");
        exit(2);
    }
    $status = 0;
    $responseHeaders = [];
    foreach ($http_response_header as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) {
            $status = (int) $m[1];
        } elseif (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $responseHeaders[strtolower(trim($name))] = trim($value);
        }
    }
    return ['status' => $status, 'headers' => $responseHeaders, 'json' => json_decode($text, true), 'body' => $text];
}

// Входит в систему и возвращает токен.
function login(string $email, string $password = '123456'): string
{
    $r = call('POST', '/api/auth/login', ['email' => $email, 'password' => $password]);
    return $r['json']['token'] ?? '';
}

$passed = 0;
$failed = 0;

// Одна проверка: $ok — условие, $name — что проверяем, $details — что получили (печатается при ошибке).
function check(string $name, bool $ok, string $details = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  PASS  $name\n";
    } else {
        $failed++;
        echo "  FAIL  $name" . ($details !== '' ? "  ($details)" : '') . "\n";
    }
}

// Проверка кода ответа: expectStatus('POST /api/tasks без токена', 401, $response)
function expectStatus(string $name, int $expected, array $r): void
{
    check($name . ' → ' . $expected, $r['status'] === $expected, 'получен код ' . $r['status']);
}

function section(string $title): void
{
    echo "\n$title\n";
}

// Список записей из ответа. Если сервер ответил ошибкой (объект {"error": ...}), вернёт пустой массив,
// чтобы тест просто не прошёл, а не завершился аварийно.
function rows(array $r): array
{
    return is_array($r['json']) && array_is_list($r['json']) ? $r['json'] : [];
}

$devNull = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
$reset = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/bin/reset-db.php') . ' > ' . $devNull;
passthru($reset, $resetCode);
if ($resetCode !== 0) {
    exit($resetCode);
}
define('BASE_PATH', $root);
define('APP_PATH', BASE_PATH . '/app');
require APP_PATH . '/autoload.php';
require APP_PATH . '/helpers.php';

section('1. Вход и выход');
$input = ['email' => 'admin@example.com', 'password' => '123456'];
$r = call('POST', '/api/auth/login', $input);
expectStatus('вход администратора', 200, $r);
$admin = $r['json']['token'] ?? '';
check('токен состоит из 64 шестнадцатеричных символов', preg_match('/^[0-9a-f]{64}$/D', $admin) === 1);
check('сервер возвращает срок действия токена', strtotime($r['json']['expires_at'] ?? '') > time());
check('права администратора получены с сервера', ($r['json']['user']['role'] ?? '') === 'admin');
check('ответ входа не содержит хешей', !str_contains($r['body'], 'password_hash') && !str_contains($r['body'], 'token_hash'));
$wrong = call('POST', '/api/auth/login', ['email' => 'admin@example.com', 'password' => 'неверный']);
$unknown = call('POST', '/api/auth/login', ['email' => 'unknown@example.com', 'password' => '123456']);
expectStatus('неверный пароль', 401, $wrong);
expectStatus('неизвестный адрес', 401, $unknown);
check('для неверного пароля и неизвестного адреса ответ одинаков', $wrong['json'] === $unknown['json']);
$r = call('POST', '/api/auth/login', ['email' => '', 'password' => '']);
expectStatus('пустые поля', 422, $r);
check('422 содержит ошибки двух полей входа', isset($r['json']['errors']['email'], $r['json']['errors']['password']));
expectStatus('невалидный JSON', 400, call('POST', '/api/auth/login', rawBody: '{broken'));
expectStatus('GET на адрес входа', 405, call('GET', '/api/auth/login'));
expectStatus('регистр email не влияет', 200, call('POST', '/api/auth/login', ['email' => 'ADMIN@example.com', 'password' => '123456']));
$r = call('GET', '/api/auth/me', token: $admin);
expectStatus('получение текущего пользователя', 200, $r);
check('me вернул email и роль без хеша', ($r['json']['email'] ?? '') === $input['email'] && !str_contains($r['body'], 'password_hash'));
$r = call('GET', '/api/auth/me', token: 'bad');
expectStatus('поддельный токен', 401, $r);
check('401 объявляет схему Bearer', ($r['headers']['www-authenticate'] ?? '') === 'Bearer');
$session = login('admin@example.com');
$r = call('POST', '/api/auth/logout', token: $session);
expectStatus('выход', 204, $r);
check('ответ выхода пустой', $r['body'] === '');
expectStatus('повторное использование токена после выхода', 401, call('GET', '/api/auth/me', token: $session));
$db = App\Core\Database::connection();
$expired = login('admin@example.com');
$db->prepare("UPDATE auth_tokens SET expires_at = now() - interval '1 minute' WHERE token_hash = :hash")
   ->execute(['hash' => hash('sha256', $expired)]);
expectStatus('реально просроченный токен', 401, call('GET', '/api/auth/me', token: $expired));

section('2. Роли и список');
$teacher = login('teacher2@example.com');
$student = login('student1@example.com');
foreach (['/api/attendance', '/api/me/attendance', '/api/lessons/2/attendance'] as $path) {
    expectStatus("защита $path без токена", 401, call('GET', $path));
}
$r = call('GET', '/api/lessons', token: $admin);
expectStatus('администратор читает расписание', 200, $r);
check('администратор видит пять занятий', count(rows($r)) === 5);
$r = call('GET', '/api/lessons', token: $teacher);
expectStatus('преподаватель читает расписание', 200, $r);
check('преподаватель видит только своё занятие', array_column(rows($r), 'id') === [2]);
expectStatus('чужое занятие преподавателю закрыто', 403, call('GET', '/api/lessons/1', token: $teacher));
expectStatus('номер отсутствующего занятия', 404, call('GET', '/api/lessons/999', token: $admin));
expectStatus('некорректный номер занятия', 404, call('GET', '/api/lessons/xyz', token: $admin));
$r = rows(call('GET', '/api/lessons/2/attendance', token: $teacher));
check('список занятия включает обоих студентов группы', count($r) === 2);
check('студент без отметки имеет status = null', array_key_exists(2, array_column($r, 'status', 'student_id'))
    && array_column($r, 'status', 'student_id')[2] === null);
expectStatus('студенту закрыт общий журнал', 403, call('GET', '/api/attendance', token: $student));
expectStatus('учителю закрыт отчёт администратора', 403, call('GET', '/api/reports/attendance', token: $teacher));
check('администратор видит отчёт по трём группам', count(rows(call('GET', '/api/reports/attendance', token: $admin))) === 3);
$r = call('GET', '/api/me/attendance?student_id=2', token: $student);
expectStatus('личная история студента', 200, $r);
check('чужой student_id не меняет личную выборку', array_column(rows($r), 'student_id') === [1, 1]);
expectStatus('студент не может удалить чужую отметку прямым запросом', 403,
    call('DELETE', '/api/lessons/1/attendance/2', token: $student));
expectStatus('учитель не может удалить отметку другого преподавателя', 403,
    call('DELETE', '/api/lessons/1/attendance/2', token: $teacher));
$r = rows(call('GET', '/api/attendance?status=absent&group_id=1', token: $admin));
check('фильтры группы и статуса действуют одновременно', count($r) === 1 && $r[0]['status'] === 'absent' && $r[0]['group_code'] === 'ИТД-31');
$r = rows(call('GET', '/api/attendance?q=' . rawurlencode('БАЗЫ ДАННЫХ'), token: $admin));
check('поиск по дисциплине без учёта регистра', count($r) === 4 && count(array_unique(array_column($r, 'discipline'))) === 1);
$r = rows(call('GET', '/api/attendance?sort=time', token: $admin));
check('sort=time сортирует от старых к новым', count($r) === 6 && $r[0]['marked_at'] < $r[5]['marked_at']);
expectStatus('невалидная сортировка', 422, call('GET', '/api/attendance?sort=wrong', token: $admin));
expectStatus('невалидный статус фильтра', 422, call('GET', '/api/attendance?status=wrong', token: $admin));
expectStatus('невалидный номер группы', 422, call('GET', '/api/attendance?group_id=-1', token: $admin));

section('3. Создание, изменение и удаление');
$path = '/api/lessons/2/attendance';
$mark = ['student_id' => 2, 'status' => 'present', 'note' => '<b>Текст</b>'];
expectStatus('студент не может создать отметку', 403, call('POST', $path, $mark, $student));
$r = call('POST', $path, ['student_id' => 2, 'status' => 'unknown'], $teacher);
expectStatus('создание с ошибкой статуса', 422, $r);
check('422 указывает поле status', isset($r['json']['errors']['status']));
expectStatus('студент другой группы даёт 409', 409, call('POST', $path, ['student_id' => 3, 'status' => 'present'], $teacher));
$r = call('POST', $path, $mark, $teacher);
expectStatus('преподаватель добавляет отметку на своём занятии', 201, $r);
check('Location указывает на отметку', ($r['headers']['location'] ?? '') === "$path/2");
check('в ответе правильные студент, занятие и статус', ($r['json']['student_id'] ?? 0) === 2
    && ($r['json']['lesson_id'] ?? 0) === 2 && ($r['json']['status'] ?? '') === 'present');
check('разметка в комментарии хранится как строка', ($r['json']['note'] ?? '') === '<b>Текст</b>');
expectStatus('дубликат отметки даёт 409', 409, call('POST', $path, $mark, $teacher));
$r = call('GET', "$path/2", token: $teacher);
expectStatus('одна отметка по составному ключу', 200, $r);
$r = call('PATCH', "$path/2", ['status' => 'late'], $teacher);
expectStatus('PATCH меняет статус', 200, $r);
check('PATCH сохранил прежний комментарий', ($r['json']['status'] ?? '') === 'late' && ($r['json']['note'] ?? '') === '<b>Текст</b>');
$r = call('PUT', "$path/2", ['status' => 'excused', 'note' => null], $teacher);
expectStatus('PUT заменяет статус и комментарий', 200, $r);
check('PUT сохранил явный null', array_key_exists('note', $r['json'] ?? []) && $r['json']['note'] === null);
expectStatus('пустое изменение возвращает 422', 422, call('PATCH', "$path/2", [], $teacher));
expectStatus('удаление отметки', 204, call('DELETE', "$path/2", token: $teacher));
expectStatus('повторное удаление', 404, call('DELETE', "$path/2", token: $teacher));
expectStatus('после удаления отметка исчезла', 404, call('GET', "$path/2", token: $teacher));

section('4. Хеши, параметры и ответы');
$q = rawurlencode('zz-no-attendance-match');
$r = call('GET', "/api/attendance?q=$q", token: $admin);
expectStatus('посторонний текст в параметре поиска', 200, $r);
check('поиск вернул пустой список и сохранил данные', $r['json'] === []
    && count(rows(call('GET', '/api/attendance', token: $admin))) === 6);
$hash = $db->query("SELECT password_hash FROM users WHERE email = 'admin@example.com'")->fetchColumn();
check('пароль хранится только как bcrypt-хеш', is_string($hash) && $hash !== '123456' && password_verify('123456', $hash));
$tokenHash = $db->prepare('SELECT token_hash FROM auth_tokens WHERE token_hash = :hash');
$tokenHash->execute(['hash' => hash('sha256', $admin)]);
check('в базе токена нет в открытом виде', $tokenHash->fetchColumn() === hash('sha256', $admin));
expectStatus('API возвращает 404 для неизвестного адреса', 404, call('GET', '/api/unknown', token: $admin));

echo "\nИтого: $passed прошло, $failed не прошло\n";
passthru($reset, $resetCode);
exit($failed === 0 && $resetCode === 0 ? 0 : 1);
