import { handle, user } from './data';

const state = JSON.parse(localStorage.getItem('state')) || {};
localStorage.setItem(
  'state',
  JSON.stringify({
    themeDark: Boolean(state.themeDark),
    menuFull: Boolean(state.menuFull),
    uploadProgress: 0,
    isAuth: true,
    refreshToken: 'demo',
    user
  })
);

const realFetch = window.fetch.bind(window);
window.fetch = async (input, init) => {
  const request = new Request(input, init);
  const url = new URL(request.url);
  if (url.origin !== window.location.origin) return realFetch(input, init);
  const text = await request.text();
  const [status, body] = handle(request.method, url, text ? JSON.parse(text) : undefined);
  await new Promise((resolve) => setTimeout(resolve, 150));
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' }
  });
};

const readFile = (file) =>
  new Promise((resolve) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.readAsDataURL(file);
  });

let fileId = 100;
// The panel uses XMLHttpRequest only to upload files. They stay in this browser tab.
window.XMLHttpRequest = class {
  upload = {};
  status = 0;
  open() {}
  async send(form) {
    const image = form.get('kind') === 'image';
    const update = await Promise.all(
      form.getAll('files[]').map(async (file) => ({
        id: ++fileId,
        name: file.name,
        size: file.size,
        path: image ? await readFile(file) : null
      }))
    );
    this.upload.onprogress?.({ loaded: 1, total: 1 });
    this.status = 200;
    this.response = { type: 'success', update };
    this.onload();
  }
};
