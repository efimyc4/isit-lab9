async function api(path, { method = 'GET', body, publicRequest = false } = {}) {
  const headers = { Accept: 'application/json' };
  const token = localStorage.getItem('token');
  if (token && !publicRequest) headers.Authorization = 'Bearer ' + token;
  if (body !== undefined) headers['Content-Type'] = 'application/json';

  let response;
  try {
    response = await fetch(API_BASE + path, { method, headers, body: body === undefined ? undefined : JSON.stringify(body) });
  } catch {
    throw new Error('Нет связи с сервером. Попробуйте обновить список.');
  }
  if (response.status === 204) return null;
  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    if (response.status === 401 && !publicRequest && token === localStorage.getItem('token')) {
      finishSession('Сессия истекла. Войдите снова.');
    }
    const error = new Error(data.error || 'Ошибка сервера (' + response.status + ')');
    error.status = response.status;
    error.fields = data.errors || {};
    throw error;
  }
  return data;
}
