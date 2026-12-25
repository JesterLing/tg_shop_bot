const { test } = require('node:test');
const assert = require('node:assert/strict');
const path = require('node:path');
const babel = require('@babel/core');
const React = require('react');
const { act, create } = require('react-test-renderer');
const { Provider } = require('react-redux');
const { configureStore } = require('@reduxjs/toolkit');
const { MemoryRouter } = require('react-router-dom');

// Load the same JSX as webpack, without mounting styles or making network requests.
const loadJS = require.extensions['.js'];
const app = path.resolve(__dirname, '../react-app') + path.sep;
require.extensions['.less'] = () => {};
require.extensions['.js'] = require.extensions['.jsx'] = (module, file) => {
  if (!file.startsWith(app)) return loadJS(module, file);
  const { code } = babel.transformFileSync(file, {
    presets: [['@babel/preset-env', { targets: { node: 'current' } }], '@babel/preset-react']
  });
  module._compile(code, file);
};

process.env.PUBLIC_URL = 'https://shop.test';
const { serviceAPI, emojiMart } = require('../react-app/service/API');
const globalReducer = require('../react-app/store/reducers/globalSlice').default;
const { auth } = require('../react-app/store/reducers/globalSlice');
const { localStorageMiddleware } = require('../react-app/store/middlewares');
const Purchases = require('../react-app/pages/Purchases/Purchases').default;
const Statistics = require('../react-app/pages/Dashboard/Statistics').default;
const Mailing = require('../react-app/pages/Dashboard/Mailing').default;
const UploadImage = require('../react-app/components/Upload/UploadImage').default;
const UploadFiles = require('../react-app/components/Upload/UploadFiles').default;
global.document = { title: '', body: { classList: { add() {}, remove() {} } } };

const failure = (message) => ({ type: 'error', message });
const content = (node) => (typeof node === 'string' ? node : node.children.map(content).join(''));

async function mount(t, Component, respond, props = {}) {
  const calls = [];
  t.mock.method(global, 'fetch', async (request) => {
    const url = new URL(request.url);
    if (url.host === 'cdn.jsdelivr.net') return new Response('{}', { status: 503 });
    const route = request.method + ' ' + url.pathname + url.search;
    calls.push(route);
    const data = await respond(route, request);
    return new Response(JSON.stringify(data), { status: data.type === 'error' ? 400 : 200 });
  });
  const globalState = { user: {}, uploadProgress: 0 };
  const store = configureStore({
    reducer: {
      global: () => globalState,
      serviceAPI: serviceAPI.reducer,
      emojiMart: emojiMart.reducer
    },
    middleware: (defaults) => defaults().concat(serviceAPI.middleware, emojiMart.middleware)
  });
  let view;
  t.after(() => {
    act(() => view.unmount());
    store.dispatch(serviceAPI.util.resetApiState());
    store.dispatch(emojiMart.util.resetApiState());
  });
  const settle = async (action) => {
    await act(async () => {
      if (action) await action();
    });
    // Invalidation refetches also update the store but have no component-owned promise.
    const pending = () =>
      [store.getState().serviceAPI, store.getState().emojiMart].some((api) =>
        [...Object.values(api.queries), ...Object.values(api.mutations)].some(
          (q) => q.status === 'pending'
        )
      );
    while (pending()) {
      await act(async () => {
        await new Promise((resolve) => {
          const unsubscribe = store.subscribe(() => {
            if (!pending()) {
              unsubscribe();
              resolve();
            }
          });
        });
      });
    }
  };
  const h = React.createElement;
  await settle(() => {
    view = create(h(Provider, { store }, h(MemoryRouter, null, h(Component, props))), {
      createNodeMock: () => ({})
    });
  });
  const buttons = (name) =>
    view.root.findAllByType('button').filter((b) => content(b).trim() === name);
  const button = (name) => buttons(name)[0];
  return {
    calls,
    settle,
    buttons,
    button,
    text: () => content(view.root),
    click: (name) => settle(() => button(name).props.onClick()),
    find: (props) => view.root.findAllByProps(props).find((node) => typeof node.type === 'string'),
    change: (id, value) =>
      settle(() => view.root.findByProps({ id }).props.onChange({ target: { value } }))
  };
}

const order = (status, id = 15) => ({ id, status, sum: 125, user: { user_id: 5 }, date: 1 });
const expand = (ui) =>
  ui.settle(() => ui.find({ title: 'Показати подробиці' }).props.onClick({ stopPropagation() {} }));

test('only paid, delivered and refund_failed details offer a refund', async (t) => {
  const statuses = ['pending', 'paid', 'delivered', 'expired', 'refunded', 'refund_failed'];
  const ui = await mount(t, Purchases, (route) =>
    route === 'GET /purchases' ? statuses.map((s, i) => order(s, i + 1)) : []
  );
  for (const [i, count] of [0, 1, 2, 2, 2, 3].entries()) {
    await expand(ui);
    assert.equal(ui.buttons('Повернути кошти').length, count, statuses[i]);
  }
});

test('refund requires confirmation, locks the modal while busy and refreshes purchases', async (t) => {
  let finish;
  const ui = await mount(t, Purchases, (route, request) => {
    if (route === 'GET /purchases') return [order(finish ? 'refunded' : 'paid')];
    if (route === 'POST /purchases/15/refund') {
      assert.equal(request.headers.get('Content-Type'), 'application/json');
      return new Promise((resolve) => {
        finish = resolve;
      });
    }
    return [];
  });
  await expand(ui);
  await ui.click('Повернути кошти');
  assert.match(ui.text(), /125 ⭐ за замовлення №15/);
  await ui.click('Скасувати');
  assert.deepEqual(ui.calls, ['GET /purchases', 'GET /purchases/15']);
  await ui.click('Повернути кошти');
  await act(async () => {
    ui.button('Підтвердити повернення').props.onClick();
  });
  assert.equal(ui.button('Підтвердити повернення').props.disabled, true);
  assert.equal(ui.button('Скасувати').props.disabled, true);
  await ui.settle(() => finish({ type: 'success' }));
  assert.deepEqual(ui.calls.slice(2), ['POST /purchases/15/refund', 'GET /purchases']);
  assert.match(ui.text(), /Повернено/);
  assert.equal(ui.buttons('Повернути кошти').length, 0);
});

test('a rejected refund displays the server error and refreshes the order', async (t) => {
  let status = 'delivered';
  const ui = await mount(t, Purchases, (route) => {
    if (route === 'GET /purchases') return [order(status)];
    if (route === 'POST /purchases/15/refund') {
      status = 'refund_failed';
      return failure('Платіж відхилено');
    }
    return [];
  });
  await expand(ui);
  await ui.click('Повернути кошти');
  await ui.click('Підтвердити повернення');
  assert.equal(content(ui.find({ className: 'alert-text' })), 'Платіж відхилено');
  assert.match(ui.text(), /Помилка повернення/);
  await ui.click('Закрити');
  assert.doesNotMatch(ui.text(), /Платіж відхилено/);
});

test('statistics use inclusive UTC dates, render all metrics and reject reversed ranges', async (t) => {
  const DateClass = Date;
  global.Date = class extends DateClass {
    constructor(...args) {
      super(...(args.length ? args : ['2026-01-01T23:30:00Z']));
    }
  };
  t.after(() => {
    global.Date = DateClass;
  });
  const ui = await mount(t, Statistics, (route) => {
    if (route.includes('from=2025-02-01')) return failure('Період завеликий');
    return {
      revenue: 123,
      sales: 12,
      refunds: 2,
      refunded_sum: 18,
      top: [{ product: 'Ключ', quantity: 4, revenue: 80 }],
      days: [{ date: '2026-01-01', sales: 12, revenue: 123 }]
    };
  });
  assert.match(ui.text(), /123 ⭐Виручка12Продажі2Повернення18 ⭐Повернено/);
  assert.match(ui.text(), /Ключ480 ⭐/);
  assert.match(ui.text(), /2026-01-0112123 ⭐/);
  await ui.change('7', '7');
  await ui.change('30', '30');
  await ui.change('custom', 'custom');
  await ui.change('stats-from', '2025-02-01');
  await ui.change('stats-to', '2025-01-31');
  assert.match(ui.text(), /Кінцева дата/);
  assert.deepEqual(ui.calls, [
    'GET /stats?from=2026-01-01&to=2026-01-01',
    'GET /stats?from=2025-12-26&to=2026-01-01',
    'GET /stats?from=2025-12-03&to=2026-01-01'
  ]);
  await ui.change('stats-to', '2025-02-28');
  assert.equal(ui.calls.at(-1), 'GET /stats?from=2025-02-01&to=2025-02-28');
  assert.match(ui.text(), /Період завеликий/);
  assert.doesNotMatch(ui.text(), /Ключ/);
});

const mailing = (status) => ({
  id: 7,
  text: '<b>Новини</b>',
  status,
  created_at: 10,
  total: 50,
  sent: 35,
  failed: 4,
  blocked: 3
});

test('mailing creation, polling and cancellation use the queue and stop on terminal status', async (t) => {
  const timers = new Map();
  t.mock.method(global, 'setInterval', (fn, delay) => {
    timers.set(fn, delay);
    return fn;
  });
  t.mock.method(global, 'clearInterval', (fn) => timers.delete(fn));
  let status, body;
  const ui = await mount(t, Mailing, async (route, request) => {
    if (route === 'GET /mailings') return status ? [mailing(status)] : [];
    if (route === 'POST /mailings') {
      body = await request.json();
      status = 'queued';
      return { type: 'success', id: 7 };
    }
    if (route === 'POST /mailings/7/cancel') {
      assert.deepEqual(await request.json(), {});
      status = 'cancelled';
      return { type: 'success' };
    }
  });
  assert.equal(timers.size, 0);
  assert.match(ui.text(), /Розсилок поки немає/);
  await ui.change('mailing', '  ');
  assert.equal(ui.button('Надіслати').props.disabled, true);
  await ui.change('mailing', mailing().text);
  await ui.click('Надіслати');
  assert.deepEqual(body, { message: mailing().text });
  assert.equal(ui.find({ id: 'mailing' }).props.value, '');
  assert.match(ui.text(), /<b>Новини<\/b>У черзі/);
  assert.deepEqual([...timers.values()], [3000]);
  status = 'running';
  await ui.settle([...timers.keys()][0]);
  assert.match(ui.text(), /НадсилаєтьсяНадіслано 35 із 50Помилок 4Заблокували бота 3/);
  assert.deepEqual([...timers.values()], [3000]);
  await ui.click('Скасувати');
  assert.match(ui.text(), /Скасовано/);
  assert.equal(ui.buttons('Скасувати').length, 0);
  assert.equal(timers.size, 0);
  assert.deepEqual(ui.calls, [
    'GET /mailings',
    'POST /mailings',
    'GET /mailings',
    'GET /mailings',
    'POST /mailings/7/cancel',
    'GET /mailings'
  ]);
});

test('a mailing stopped by Telegram shows the reason', async (t) => {
  const ui = await mount(t, Mailing, () => [{ ...mailing('cancelled'), error: 'Перевірте розмітку' }]);
  assert.match(ui.text(), /СкасованоПеревірте розмітку/);
});

// Mirrors the server: a refresh token works once and only while the cookie is expired.
function session(t, tokens) {
  const calls = [];
  const saved = {};
  const server = { expired: true, token: tokens[0], calls, saved };
  global.localStorage = {
    getItem: (key) => saved[key] ?? null,
    setItem: (key, value) => {
      saved[key] = value;
    }
  };
  global.window = { location: { href: '' } };
  t.after(() => {
    delete global.localStorage;
    delete global.window;
  });
  t.mock.method(global, 'fetch', async (request) => {
    const { pathname } = new URL(request.url);
    if (pathname === '/refresh') {
      const { refresh } = await request.json();
      calls.push(refresh);
      if (!server.expired || refresh !== server.token) return new Response('{}', { status: 401 });
      server.expired = false;
      server.token = tokens[tokens.indexOf(server.token) + 1];
      return new Response(JSON.stringify({ type: 'success', refresh_token: server.token }));
    }
    return server.expired ? new Response('{}', { status: 401 }) : new Response('[]');
  });
  const store = configureStore({
    reducer: { global: globalReducer, serviceAPI: serviceAPI.reducer },
    middleware: (defaults) => defaults().concat(serviceAPI.middleware, localStorageMiddleware.middleware)
  });
  store.dispatch(auth({ refresh_token: tokens[0], user: {} }));
  t.after(() => store.dispatch(serviceAPI.util.resetApiState()));
  const load = (name) =>
    store.dispatch(serviceAPI.endpoints[name].initiate(undefined, { forceRefetch: true }));
  return { server, store, load };
}

test('each renewal uses the rotated refresh token and parallel requests share it', async (t) => {
  const { server, store, load } = session(t, ['a', 'b', 'c']);
  const first = await Promise.all([load('getPurchases'), load('getUsers'), load('getMailings')]);
  assert.ok(first.every((r) => r.isSuccess));
  assert.deepEqual(server.calls, ['a']);
  assert.equal(JSON.parse(server.saved.state).refreshToken, 'b');
  server.expired = true;
  assert.ok((await load('getPurchases')).isSuccess);
  assert.deepEqual(server.calls, ['a', 'b']);
  assert.equal(store.getState().global.refreshToken, 'c');
});

test('a tab adopts the token rotated by another tab, even when that session expired', async (t) => {
  const { server, store, load } = session(t, ['a', 'b', 'c']);
  server.token = 'b';
  server.saved.state = JSON.stringify({ refreshToken: 'b' });
  assert.ok((await load('getPurchases')).isSuccess);
  assert.deepEqual(server.calls, ['b']);
  assert.equal(store.getState().global.isAuth, true);
});

test('a rejected refresh token signs the administrator out', async (t) => {
  const { server, store, load } = session(t, ['a', 'b']);
  server.token = 'b';
  assert.ok((await load('getPurchases')).isError);
  assert.deepEqual(server.calls, ['a']);
  assert.equal(store.getState().global.isAuth, false);
  assert.equal(window.location.href, '/');
});

test('mailing errors are visible and preserve unsent text', async (t) => {
  let first = true;
  const ui = await mount(t, Mailing, (route) => {
    if (route === 'POST /mailings') return failure('Неприпустимий текст');
    if (route === 'POST /mailings/7/cancel') return failure('Уже завершено');
    if (first) {
      first = false;
      return failure('Черга недоступна');
    }
    return [mailing('running'), { ...mailing('done'), id: 6 }];
  });
  assert.match(ui.text(), /Черга недоступна/);
  await ui.change('mailing', 'Текст');
  await ui.click('Надіслати');
  assert.match(ui.text(), /Неприпустимий текст/);
  assert.equal(ui.find({ id: 'mailing' }).props.value, 'Текст');
  assert.equal(ui.buttons('Скасувати').length, 1);
  await ui.click('Скасувати');
  assert.match(ui.text(), /Уже завершено/);
});

test('polling preserves the mailing page and stops when the last active job finishes', async (t) => {
  let tick;
  t.mock.method(global, 'setInterval', (fn) => {
    tick = fn;
    return fn;
  });
  t.mock.method(global, 'clearInterval', (fn) => {
    if (tick === fn) tick = null;
  });
  const rows = Array.from({ length: 11 }, (_, i) => ({
    ...mailing(i === 10 ? 'running' : 'done'),
    id: 11 - i,
    text: 'Лист №' + (11 - i)
  }));
  const ui = await mount(t, Mailing, () => rows);
  await ui.settle(() => ui.find({ className: 'next pg-block' }).props.onClick());
  assert.match(ui.text(), /Лист №1Надсилається/);
  rows[10].status = 'done';
  await ui.settle(tick);
  assert.match(ui.text(), /Лист №1Завершено/);
  assert.equal(tick, null);
  await ui.settle(() => ui.find({ title: 'Змінити сортування' }).props.onClick({ persist() {} }));
  assert.match(ui.text(), /Лист №2Завершено/);
});

test('creation refreshes the queue even when a previous poll is still pending', async (t) => {
  let tick,
    finishPoll,
    created = false;
  t.mock.method(global, 'setInterval', (fn) => {
    tick = fn;
  });
  const ui = await mount(t, Mailing, (route) => {
    if (route === 'POST /mailings') {
      created = true;
      return { type: 'success', id: 8 };
    }
    if (created) return [{ ...mailing('queued'), id: 8, text: 'Новий лист' }];
    if (tick)
      return new Promise((resolve) => {
        finishPoll = resolve;
      });
    return [mailing('running')];
  });
  await ui.change('mailing', 'Новий лист');
  await act(async () => {
    tick();
  });
  await act(async () => {
    await ui.button('Надіслати').props.onClick();
  });
  await ui.settle(() => finishPoll([mailing('done')]));
  assert.match(ui.text(), /Новий листУ черзі/);
});

function mockUploads(t) {
  const uploads = [];
  global.XMLHttpRequest = class {
    upload = {};
    open(method, url) {
      this.route = method + ' ' + url;
    }
    send(data) {
      uploads.push({ route: this.route, data });
      this.status = uploads.length === 1 ? 200 : 400;
      this.response =
        this.status === 200 ? { type: 'success', update: [{ id: 42 }] } : failure('Файл відхилено');
      this.onload();
    }
  };
  t.after(() => {
    delete global.XMLHttpRequest;
  });
  return uploads;
}

test('only the product photo has kind=image and rejected photos show an error', async (t) => {
  const uploads = mockUploads(t);
  let image;
  const ui = await mount(t, UploadImage, null, {
    setImage: (value) => {
      image = value;
    }
  });
  const select = (name) =>
    ui.settle(() => ui.find({ type: 'file' }).props.onChange({ target: { files: [{ name }] } }));
  await select('photo.txt');
  assert.equal(uploads.length, 0);
  assert.match(ui.text(), /Виберіть файл зображення/);
  await select('photo.jpg');
  assert.equal(uploads[0].route, 'POST /files/upload');
  assert.equal(uploads[0].data.get('kind'), 'image');
  assert.equal(uploads[0].data.getAll('files[]').length, 1);
  assert.deepEqual(image, { id: 42 });
  await select('photo.png');
  assert.match(ui.text(), /Файл відхилено/);
});

test('private product files omit the image marker', async (t) => {
  const uploads = mockUploads(t);
  const ui = await mount(t, UploadFiles, null, { files: [], setFiles() {} });
  await ui.settle(() =>
    ui.find({ type: 'file' }).props.onChange({
      target: { files: [{ name: 'private.jpg' }] }
    })
  );
  assert.equal(uploads[0].data.has('kind'), false);
  assert.equal(uploads[0].data.getAll('files[]').length, 1);
});
