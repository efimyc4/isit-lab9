const byId = (id) => document.getElementById(id);
const roles = { admin: 'Администратор', teacher: 'Преподаватель', student: 'Студент' };
const statuses = { present: 'Присутствовал', absent: 'Пропустил', late: 'Опоздал', excused: 'Уважительная причина' };
const lesson = byId('lesson');
const student = byId('student');
const save = byId('save');
let user = null;
let editing = null;
let listRequest = 0;
let rosterRequest = 0;

function finishSession(message = '') {
  localStorage.removeItem('token');
  user = null;
  editing = null;
  listRequest++;
  rosterRequest++;
  byId('main-screen').hidden = true;
  byId('login-screen').hidden = false;
  byId('login-error').textContent = message;
  byId('password').value = '';
  byId('marks').replaceChildren();
}

function date(value) {
  const [day, time] = value.split(' ');
  return day.split('-').reverse().join('.') + ' ' + time.slice(0, 5);
}

function listMessage(text, isError = false) {
  const element = byId('list-message');
  element.textContent = text;
  element.classList.toggle('error', isError);
}

function markMessage(error) {
  if (user && error.status !== 401) {
    byId('mark-error').textContent = Object.values(error.fields || {}).join('. ') || error.message;
  }
}

function option(text, value) {
  return new Option(text, value);
}

function actionsFor(row) {
  const cell = document.createElement('td');
  for (const [label, action] of [['Изменить', () => beginEdit(row)], ['Удалить', () => removeMark(row)]]) {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = label;
    if (label === 'Удалить') button.className = 'danger';
    button.addEventListener('click', action);
    cell.append(button);
  }
  return cell;
}

async function refreshRows() {
  const request = ++listRequest;
  const endpoint = user.role === 'student' ? '/api/me/attendance' : '/api/attendance';
  const query = new URLSearchParams({ q: byId('search').value.trim(), status: byId('status-filter').value });
  try {
    const rows = await api(endpoint + '?' + query);
    if (!user || request !== listRequest) return;
    const elements = rows.map((row) => {
      const tr = document.createElement('tr');
      for (const value of [row.discipline, date(row.starts_at), row.group_code, row.student, statuses[row.status], row.note ?? '—']) {
        const td = document.createElement('td');
        td.textContent = value;
        tr.append(td);
      }
      if (user.role !== 'student') tr.append(actionsFor(row));
      return tr;
    });
    byId('marks').replaceChildren(...elements);
    listMessage(rows.length ? 'Найдено отметок: ' + rows.length : 'По этим условиям отметок нет.');
  } catch (error) {
    if (user && request === listRequest) listMessage(error.message, true);
  }
}

async function loadRoster(selected = '') {
  const request = ++rosterRequest;
  const lessonId = lesson.value;
  student.replaceChildren(option('Выберите студента', ''));
  save.disabled = true;
  if (!lessonId) return;
  try {
    const rows = await api('/api/lessons/' + lessonId + '/attendance');
    if (!user || request !== rosterRequest) return;
    for (const row of rows) {
      student.add(option(row.student, row.student_id));
    }
    student.value = selected;
    save.disabled = rows.length === 0;
  } catch (error) {
    if (request === rosterRequest) markMessage(error);
  }
}

async function resetEditor() {
  editing = null;
  lesson.disabled = false;
  student.disabled = false;
  byId('mark-form').reset();
  byId('editor-title').textContent = 'Новая отметка';
  byId('cancel').hidden = true;
  byId('mark-error').textContent = '';
  await loadRoster();
}

async function beginEdit(row) {
  editing = row;
  lesson.value = row.lesson_id;
  lesson.disabled = true;
  student.disabled = true;
  byId('mark-status').value = row.status;
  byId('note').value = row.note ?? '';
  byId('mark-error').textContent = '';
  byId('editor-title').textContent = 'Изменение отметки';
  byId('cancel').hidden = false;
  byId('editor').scrollIntoView();
  await loadRoster(String(row.student_id));
}

async function removeMark(row) {
  try {
    await api('/api/lessons/' + row.lesson_id + '/attendance/' + row.student_id, { method: 'DELETE' });
    if (editing?.lesson_id === row.lesson_id && editing.student_id === row.student_id) await resetEditor();
    await refreshRows();
    if (user) listMessage('Отметка удалена.');
  } catch (error) {
    if (user) listMessage(error.message, true);
  }
}

async function showMain(account) {
  user = account;
  byId('login-screen').hidden = true;
  byId('main-screen').hidden = false;
  byId('session-user').textContent = user.name + ' · ' + roles[user.role];
  byId('filters').reset();
  byId('editor').hidden = user.role === 'student';
  byId('actions-heading').hidden = user.role === 'student';
  byId('list-title').textContent = user.role === 'student' ? 'Мои посещения' : 'Журнал посещаемости';
  const list = refreshRows();
  if (user.role !== 'student') {
    lesson.replaceChildren(option('Выберите занятие', ''));
    await resetEditor();
    try {
      const lessons = await api('/api/lessons');
      if (user !== account) return;
      for (const row of lessons) {
        lesson.add(option(row.discipline + ' · ' + row.group_code + ' · ' + date(row.starts_at), row.id));
      }
    } catch (error) {
      markMessage(error);
    }
  }
  await list;
}

byId('login-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  byId('login-error').textContent = '';
  const button = event.submitter;
  button.disabled = true;
  try {
    const session = await api('/api/auth/login', {
      method: 'POST', publicRequest: true,
      body: { email: byId('email').value.trim(), password: byId('password').value }
    });
    localStorage.setItem('token', session.token);
    byId('password').value = '';
    await showMain(session.user);
  } catch (error) {
    byId('login-error').textContent = error.message;
  } finally {
    button.disabled = false;
  }
});

byId('logout').addEventListener('click', async () => {
  try {
    await api('/api/auth/logout', { method: 'POST' });
    finishSession('Вы вышли из системы.');
  } catch (error) {
    if (error.status !== 401) finishSession('Вы вышли в браузере. Сервер не подтвердил отзыв токена.');
  }
});

byId('filters').addEventListener('submit', (event) => {
  event.preventDefault();
  refreshRows();
});
lesson.addEventListener('change', () => {
  byId('mark-error').textContent = '';
  loadRoster();
});
byId('cancel').addEventListener('click', resetEditor);
byId('mark-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  byId('mark-error').textContent = '';
  save.disabled = true;
  const previous = editing;
  const target = '/api/lessons/' + (previous?.lesson_id ?? lesson.value) + '/attendance';
  const body = { status: byId('mark-status').value, note: byId('note').value.trim() || null };
  try {
    if (previous) {
      await api(target + '/' + previous.student_id, { method: 'PATCH', body });
    } else {
      await api(target, { method: 'POST', body: { student_id: Number(student.value), ...body } });
    }
    byId('filters').reset();
    await resetEditor();
    await refreshRows();
    if (user) listMessage(previous ? 'Отметка изменена.' : 'Отметка добавлена.');
  } catch (error) {
    markMessage(error);
    if (user) save.disabled = false;
  }
});

if (localStorage.getItem('token')) {
  api('/api/auth/me').then(showMain).catch((error) => {
    if (error.status !== 401) byId('login-error').textContent = error.message;
  });
}
