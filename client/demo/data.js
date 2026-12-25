// Invented data only. Every change lives until the page is reloaded.
const now = () => Math.floor(Date.now() / 1000);
const DAY = 86400;
const start = now();
const ok = [200, { type: 'success' }];
const fail = (status, message) => [status, { type: 'error', message }];

const picture = (color, sign) =>
  'data:image/svg+xml,' +
  encodeURIComponent(
    `<svg xmlns="http://www.w3.org/2000/svg" width="320" height="240"><rect width="320" height="240" fill="${color}"/><text x="160" y="150" font-size="90" text-anchor="middle">${sign}</text></svg>`
  );
const photo = (id, color, sign) => ({ id, name: `photo-${id}.svg`, size: 300, path: picture(color, sign) });

export const user = { user_id: 1, username: 'demo_admin', first_name: 'Демо', last_name: null, photo: null };

const buyers = [
  [1, 'Демо', 'Адміністратор', 'demo_admin'],
  [2, 'Олена', 'Приклад', null],
  [3, 'Andrii', 'Sample', null],
  [4, 'Ірина', 'Тестова', null],
  [5, 'Max', 'Example', null],
  [6, 'Софія', null, null]
].map(([id, first_name, last_name, username]) => ({
  id, first_name, last_name, username, language_code: 'uk', is_premium: null, is_admin: Number(id === 1)
}));
let admins = [{ user_id: 1, path: null, created_at: start - 60 * DAY }];

let categories = [
  [1, 'Ігри', null], [2, 'Ключі активації', 1], [3, 'Подарункові коди', 1],
  [4, 'Програми', null], [5, 'Навчання', null], [6, 'Архів', null]
].map(([id, name, parent_id], order) => ({ id, name, parent_id, order, hide: Number(id === 6) }));

const lines = (prefix, count) =>
  Array.from({ length: count }, (_, i) => `DEMO-${prefix}-${String(i + 1).padStart(4, '0')}`);
let goods = [
  { id: 1, category: 2, name: 'Ключ «Космічна пригода»', description: 'Ключ активації для ПК', price: 250, discount: 3, dis_percent: 10, content_type: 'TEXT_LINES', quantity: 12, content: lines('SPACE', 12).join('\n'), image: photo(1, '#4677c8', '🚀') },
  { id: 2, category: 2, name: 'Ключ «Острів драконів»', description: 'Пригодницька гра для всієї родини', price: 180, discount: null, dis_percent: null, content_type: 'TEXT_LINES', quantity: 2, content: lines('DRAGON', 2).join('\n'), image: photo(2, '#7bb662', '🐉') },
  { id: 3, category: 3, name: 'Подарунковий код на 100 монет', description: null, price: 90, discount: 0, dis_percent: 5, content_type: 'TEXT_LINES', quantity: 25, content: lines('COINS', 25).join('\n'), image: photo(3, '#e8b04a', '🎁') },
  { id: 4, category: 4, name: 'Фоторедактор, ліцензія на рік', description: 'Одна ліцензія на один пристрій', price: 500, discount: null, dis_percent: null, content_type: 'TEXT_SEPARATED', divider: '---', quantity: 4, content: lines('PHOTO', 4).join('---'), image: photo(4, '#b06ab3', '🎨') },
  { id: 5, category: 5, name: 'Гайд «Перший Telegram-бот»', description: 'PDF, 40 сторінок', price: 60, discount: null, dis_percent: null, content_type: 'TEXT', quantity: 100, content: 'https://example.com/demo-guide', image: null },
  { id: 6, category: 5, name: 'Набір шаблонів для навчання', description: 'Архів із файлами', price: 120, discount: 2, dis_percent: 15, content_type: 'FILE', quantity: 1, content: [{ id: 90, name: 'templates.zip', size: 2097152, path: null }], image: null },
  { id: 7, category: 6, name: 'Стара версія програми', description: 'Знято з продажу', price: 40, discount: null, dis_percent: null, content_type: 'TEXT', quantity: 0, content: 'DEMO-OLD', image: null, hide: 1 }
].map((item) => ({ divider: null, hide: 0, version: 1, ...item }));
const categoryName = (id) => categories.find((item) => item.id === Number(id))?.name;

// The server rounds the discount for one unit in the same way.
const unitPrice = ({ price, quantity, discount, dis_percent }) =>
  Math.max(1, price - (dis_percent != null && quantity >= discount ? Math.round((price * dis_percent) / 100) : 0));

const orders = Array.from({ length: 34 }, (_, i) => {
  const product = goods[[0, 2, 1, 0, 2, 3, 4, 0, 1, 2, 5][i % 11]];
  const quantity = i % 9 === 4 ? 3 : 1;
  const status = { 33: 'pending', 31: 'expired', 27: 'refunded', 22: 'refund_failed', 12: 'refunded' }[i] || 'delivered';
  const date = status === 'pending' ? start - 300 : start - Math.round((33 - i) * 0.85 * DAY) - 1800;
  const { price, discount, dis_percent } = product;
  return {
    id: i + 1,
    user: buyers[1 + ((i * 3) % 5)],
    status,
    date,
    paid: !['pending', 'expired'].includes(status),
    item: {
      id: i + 1, order_id: i + 1, product_id: product.id, category: categoryName(product.category), product: product.name,
      quantity, price, discount, dis_percent, content_type: 'TEXT',
      content: ['pending', 'expired'].includes(status) ? null : lines(`ORDER${i + 1}`, quantity).join('\n')
    },
    sum: unitPrice({ price, quantity, discount, dis_percent }) * quantity
  };
});

let settings = {
  bot_username: 'example_shop_bot', type: 1, service: 0, first_start: 0, low_stock_threshold: 3, api_key_set: true,
  greetings: 'Вітаємо в магазині! Виберіть товар у каталозі.', success_order: 'Дякуємо за покупку!',
  terms: 'Демонстраційні умови продажу. Щоб повернути кошти, напишіть у підтримку.'
};

const recipients = buyers.length;
let mailings = [
  { id: 2, text: '<b>Знижка 10 %</b> на ключі до кінця тижня!', status: 'done', total: recipients, sent: recipients - 1, failed: 0, blocked: 1, created_at: start - 3 * DAY, started_at: start - 3 * DAY, finished_at: start - 3 * DAY + 4, error: null },
  { id: 1, text: '<b>Нові товари вже в каталозі', status: 'cancelled', total: recipients, sent: 0, failed: 1, blocked: 0, created_at: start - 9 * DAY, started_at: start - 9 * DAY, finished_at: start - 9 * DAY + 1, error: 'Telegram відхилив повідомлення. Перевірте текст і HTML-розмітку.' }
];
// Imitate the background worker: one message every two seconds.
const progress = () => {
  mailings = mailings.map((item) => {
    if (!['queued', 'running'].includes(item.status)) return item;
    const sent = Math.min(item.total, Math.floor((now() - item.created_at) / 2));
    if (sent < 1) return item;
    const done = sent === item.total;
    return { ...item, sent, status: done ? 'done' : 'running', started_at: item.created_at + 2, finished_at: done ? now() : null };
  });
  return mailings;
};

const tree = (parent = null) =>
  categories
    .filter((item) => item.parent_id === parent)
    .sort((a, b) => a.order - b.order)
    .map(({ id, name, hide }) => {
      const children = tree(id);
      return { id, name, hide, ...(children.length && { children }) };
    });
const reorder = (items, parent_id = null) =>
  items.forEach(({ id, children }, order) => {
    Object.assign(categories.find((item) => item.id === id), { order, parent_id });
    reorder(children || [], id);
  });
const withChildren = (id) => [id, ...categories.filter((item) => item.parent_id === id).flatMap((item) => withChildren(item.id))];

const stats = (from, to) => {
  const day = (order) => new Date(order.date * 1000).toISOString().slice(0, 10);
  const paid = orders.filter((order) => order.paid && day(order) >= from && day(order) <= to);
  const sold = paid.filter((order) => order.status !== 'refunded');
  const refunded = paid.filter((order) => order.status === 'refunded');
  const total = (list) => list.reduce((sum, order) => sum + order.sum, 0);
  const products = [...new Set(sold.map((order) => order.item.product))].map((product) => {
    const list = sold.filter((order) => order.item.product === product);
    return { product, quantity: list.reduce((sum, order) => sum + order.item.quantity, 0), revenue: total(list) };
  });
  return {
    revenue: total(sold), sales: sold.length, refunds: refunded.length, refunded_sum: total(refunded),
    top: products.sort((a, b) => b.quantity - a.quantity || b.revenue - a.revenue).slice(0, 10),
    days: [...new Set(paid.map(day))].sort().map((date) => {
      const list = sold.filter((order) => day(order) === date);
      return { date, sales: list.length, revenue: total(list) };
    })
  };
};

const listedPurchase = ({ id, user: buyer, status, date, sum, paid }) => ({
  id, sum, status, date, number: null, delivery: null, address: null,
  user: { user_id: buyer.id, username: buyer.username, first_name: buyer.first_name, last_name: buyer.last_name },
  payment: paid ? { id, service: 'Telegram Stars', status: status === 'refunded' ? 4 : 2 } : { id: null, service: null, status: null }
});
const nextId = (list) => Math.max(0, ...list.map((item) => item.id)) + 1;

const routes = {
  'GET /dashboard': () => [200, {
    info: {
      bot: 'Example Shop', nick: settings.bot_username, status: settings.service ? 'service' : 'ok',
      type: 'Цифрові товари', created: start - 60 * DAY, lastLogIn: start
    },
    stats: { users: buyers.length, purchases: orders.length, goods: goods.length, apis: 1284 }
  }],
  'GET /stats': (_, __, query) => [200, stats(query.get('from'), query.get('to'))],
  'POST /auth': () => [200, { type: 'success', refresh_token: 'demo', user }],
  'POST /refresh': () => [200, { type: 'success', refresh_token: 'demo' }],

  'GET /categories': () => [200, tree()],
  'POST /categories': ({ name, hide }) => {
    categories.push({ id: nextId(categories), name, hide: Number(hide), parent_id: null, order: categories.length });
    return ok;
  },
  'PUT /categories/edit': ({ id, name, hide }) => {
    Object.assign(categories.find((item) => item.id === id), { name, hide: Number(hide) });
    return ok;
  },
  'PUT /categories/order': (items) => {
    reorder(items);
    return ok;
  },
  'DELETE /categories': ({ id }) => {
    const ids = withChildren(id);
    if (goods.some((item) => ids.includes(Number(item.category)))) {
      return fail(409, 'Спершу перенесіть або видаліть товари з цієї категорії та її підкатегорій.');
    }
    categories = categories.filter((item) => !ids.includes(item.id));
    return ok;
  },

  'GET /goods': () => [200, goods.map(({ name, category, image, content, ...item }) => ({
    ...item, pname: name, cname: categoryName(category), image: image?.path ?? null
  }))],
  'GET /goods/:id': (_, id) => {
    const product = goods.find((item) => item.id === id);
    return product ? [200, product] : fail(404, 'Товар не знайдено.');
  },
  'POST /goods': (product) => {
    goods.push({ ...product, id: nextId(goods), hide: Number(product.hide), version: 1 });
    return ok;
  },
  'PUT /goods': (product) => {
    goods = goods.map((item) =>
      item.id === Number(product.id)
        ? { ...item, ...product, id: item.id, hide: Number(product.hide), version: item.version + 1 }
        : item
    );
    return ok;
  },
  'DELETE /goods': (ids) => {
    goods = goods.filter((item) => !ids.map(Number).includes(item.id));
    return ok;
  },

  'GET /purchases': () => [200, [...orders].reverse().map(listedPurchase)],
  'GET /purchases/:id': (_, id) => {
    const order = orders.find((item) => item.id === id);
    return [200, [{ ...order.item, status: order.status }]];
  },
  'GET /purchases/payment/:id': (_, id) => {
    const order = orders.find((item) => item.id === id);
    return [200, {
      id, user_id: order.user.id, order_id: id, amount: order.sum, service: 1,
      status: order.status === 'refunded' ? 4 : 2, telegram_payment_charge_id: `demo-payment-${id}`, additionally: {}
    }];
  },
  'POST /purchases/:id/refund': (_, id) => {
    orders.find((item) => item.id === id).status = 'refunded';
    return ok;
  },

  'GET /mailings': () => [200, progress()],
  'POST /mailings': ({ message }) => {
    const id = nextId(mailings);
    mailings = [
      { id, text: message, status: 'queued', total: recipients, sent: 0, failed: 0, blocked: 0, created_at: now(), started_at: null, finished_at: null, error: null },
      ...mailings
    ];
    return [200, { type: 'success', id }];
  },
  'POST /mailings/:id/cancel': (_, id) => {
    const mailing = progress().find((item) => item.id === id);
    if (!['queued', 'running'].includes(mailing.status)) return fail(409, 'Розсилку не знайдено або вже завершено.');
    mailings = mailings.map((item) => (item.id === id ? { ...item, status: 'cancelled', finished_at: now() } : item));
    return ok;
  },

  'GET /users': () => [200, buyers],
  'GET /settings': () => [200, settings],
  'POST /settings': ({ api_key, ...changes }) => {
    settings = { ...settings, ...changes, service: Number(changes.service ?? settings.service) };
    return [200, { type: 'success', update: [] }];
  },
  'GET /settings/admins': () => [200, admins],
  'POST /settings/admins': ({ user_id }) => {
    admins = [...admins, { user_id, path: null, created_at: now() }];
    return ok;
  },
  'DELETE /settings/admins': ({ user_id }) => {
    admins = admins.filter((item) => item.user_id !== user_id);
    return ok;
  }
};

export const handle = (method, { pathname, searchParams }, body) => {
  const path = pathname.replace(/\/\d+(?=\/|$)/, '/:id');
  const id = Number(pathname.match(/\/(\d+)(?=\/|$)/)?.[1]);
  const route = routes[`${method} ${path}`];
  const result = route ? route(body, id, searchParams) : fail(404, 'Цієї дії в демо немає.');
  // Hand out a copy: the panel freezes what it receives.
  return JSON.parse(JSON.stringify(result));
};
