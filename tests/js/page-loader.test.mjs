import test from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const source = await readFile(new URL('../../resources/views/components/page-loader.blade.php', import.meta.url), 'utf8');
const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];

function setup(readyState = 'complete') {
  const domListeners = new Map();
  const windowListeners = new Map();
  const timers = new Map();
  const microtasks = [];
  const classes = new Set();
  const attributes = new Map([['aria-hidden', 'true']]);
  const status = { textContent: 'Loading Arsh' };
  const overlay = {
    classList: { add: value => classes.add(value), remove: value => classes.delete(value) },
    setAttribute: (key, value) => attributes.set(key, value),
    querySelector: () => status
  };
  const listen = target => (event, callback) => {
    if (!target.has(event)) target.set(event, []);
    target.get(event).push(callback);
  };
  const document = { readyState, querySelector: () => overlay, addEventListener: listen(domListeners) };
  const window = { location: new URL('https://arshperfumes.vercel.app/shop'), addEventListener: listen(windowListeners) };
  let timerId = 0;
  vm.runInNewContext(script, {
    document, window, URL,
    setTimeout: (callback, delay) => { timers.set(++timerId, { callback, delay }); return timerId; },
    clearTimeout: id => timers.delete(id),
    queueMicrotask: callback => microtasks.push(callback)
  });
  return {
    classes, attributes, status, timers,
    dispatch: (name, event = {}) => (domListeners.get(name) || []).forEach(callback => callback(event)),
    windowEvent: (name, event = {}) => (windowListeners.get(name) || []).forEach(callback => callback(event)),
    flush: () => { while (microtasks.length) microtasks.shift()(); }
  };
}

function click(env, href, options = {}) {
  const { target: linkTarget, attributes: linkAttributes, ...eventOptions } = options;
  const attrs = new Set(linkAttributes || []);
  const link = {
    href: new URL(href, 'https://arshperfumes.vercel.app/shop').href,
    target: linkTarget || '',
    hasAttribute: name => attrs.has(name),
    getAttribute: () => href
  };
  const event = { button: 0, defaultPrevented: false, target: { closest: () => link }, ...eventOptions };
  env.dispatch('click', event);
  return event;
}

test('loader shows while parsing and clears as soon as the DOM is ready', () => {
  const env = setup('loading');
  assert.ok(env.classes.has('is-visible'));
  assert.equal(env.attributes.get('aria-hidden'), 'false');
  env.dispatch('DOMContentLoaded');
  assert.equal(env.classes.has('is-visible'), false);
  assert.equal(env.attributes.get('aria-hidden'), 'true');
  assert.equal(env.timers.size, 0);
});

test('already-ready pages do not impose a loading delay', () => {
  const env = setup();
  assert.equal(env.classes.has('is-visible'), false);
  assert.equal(env.timers.size, 0);
});

test('internal navigation shows the overlay and back navigation clears it', () => {
  const env = setup();
  click(env, '/collections');
  env.flush();
  assert.ok(env.classes.has('is-visible'));
  assert.equal(env.status.textContent, 'Loading your next page');
  env.windowEvent('pageshow', { persisted: true });
  assert.equal(env.classes.has('is-visible'), false);
});

test('anchors, external links, downloads and new tabs keep the page clear', () => {
  const ignored = [
    ['#main'], ['/shop#filters'], ['https://example.com'], ['mailto:hello@example.com'],
    ['/shop', { target: '_blank' }], ['/admin/products/export'], ['/admin/orders/1/invoice'],
    ['/admin/reports?export=csv'], ['/file.csv', { attributes: ['download'] }],
    ['/collections', { ctrlKey: true }], ['/collections', { attributes: ['data-no-loader'] }]
  ];
  for (const [href, options] of ignored) {
    const env = setup();
    click(env, href, options);
    env.flush();
    assert.equal(env.classes.has('is-visible'), false, href);
  }
});

test('cancelled click handlers do not leave a loading overlay', () => {
  const env = setup();
  const event = click(env, '/collections');
  event.defaultPrevented = true;
  env.flush();
  assert.equal(env.classes.has('is-visible'), false);
});

test('internal submissions show feedback and cancelled or external submissions do not', () => {
  for (const mode of ['normal', 'cancelled', 'external', 'new-tab']) {
    const env = setup();
    const event = {
      target: {
        action: mode === 'external' ? 'https://example.com' : 'https://arshperfumes.vercel.app/admin/products',
        method: 'post', target: mode === 'new-tab' ? '_blank' : '', hasAttribute: () => false
      },
      defaultPrevented: false
    };
    env.dispatch('submit', event);
    if (mode === 'cancelled') event.defaultPrevented = true;
    env.flush();
    assert.equal(env.classes.has('is-visible'), mode === 'normal', mode);
  }
});

test('timeout and Escape provide independent ways to clear a stalled loader', () => {
  const env = setup('loading');
  const timer = [...env.timers.values()][0];
  assert.equal(timer.delay, 8000);
  timer.callback();
  assert.equal(env.classes.has('is-visible'), false);
  click(env, '/collections');
  env.flush();
  assert.ok(env.classes.has('is-visible'));
  env.dispatch('keydown', { key: 'Escape' });
  assert.equal(env.classes.has('is-visible'), false);
});
